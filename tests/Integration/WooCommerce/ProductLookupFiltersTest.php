<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\WooCommerce;

use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;
use Stallyons\PressBridge\Tests\Integration\ProfileFixturesTest;
use Stallyons\PressBridge\WooCommerce\Model\Builder\ProductBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Product;

/**
 * The product filters on the WooCommerce fixtures: the lookup-table path
 * and the meta path give the same products for prices and stock, and for
 * sales on products without a sale schedule. Scheduled sales are checked
 * on each path: the table holds what WooCommerce saved, the meta path
 * applies the dates now.
 *
 * @group TC-108
 */
#[Group('TC-108')]
class ProductLookupFiltersTest extends IntegrationTestCase
{
    /** SKUs whose sale has a schedule in the seed. */
    private const SCHEDULED = ['PB-SALE-PAST', 'PB-SALE-FUTURE', 'PB-SALE-OPEN'];

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        return ProfileFixturesTest::wooLabels();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ProductBuilder::forgetLookupTables();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_the_fixture_has_the_lookup_table_and_the_filters_use_it(string $label): void
    {
        $this->connectTo($label);

        $sql = Product::query()->priceBetween(10, 20)->toSql();
        $this->assertStringContainsString('wc_product_meta_lookup', $sql, "{$label}: lookup path");

        $sql = Product::query()->withoutLookupTable()->priceBetween(10, 20)->toSql();
        $this->assertStringNotContainsString('wc_product_meta_lookup', $sql, "{$label}: meta path");
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_price_and_stock_filters_match_on_both_paths(string $label): void
    {
        $ids = $this->connectTo($label);

        $filters = [
            'priceBetween(10, 26)' => static fn (ProductBuilder $query): ProductBuilder => $query->priceBetween(10, 26),
            'priceBetween(26, 30)' => static fn (ProductBuilder $query): ProductBuilder => $query->priceBetween(26, 30),
            'priceBetween("12.00", "12.00")' => static fn (ProductBuilder $query): ProductBuilder => $query->priceBetween('12.00', '12.00'),
            'priceBetween(100, 200)' => static fn (ProductBuilder $query): ProductBuilder => $query->priceBetween(100, 200),
            'inStock()' => static fn (ProductBuilder $query): ProductBuilder => $query->inStock(),
            'stockStatus(outofstock)' => static fn (ProductBuilder $query): ProductBuilder => $query->stockStatus(['outofstock']),
            'stockStatus(instock, outofstock)' => static fn (ProductBuilder $query): ProductBuilder => $query->stockStatus(['instock', 'outofstock']),
            'stockStatus(onbackorder)' => static fn (ProductBuilder $query): ProductBuilder => $query->stockStatus('onbackorder'),
        ];

        foreach ($filters as $name => $filter) {
            $lookup = $this->idsOf($filter(Product::query()));
            $meta = $this->idsOf($filter(Product::query()->withoutLookupTable()));

            $this->assertSame($meta, $lookup, "{$label}: {$name}");
        }

        $variable = $ids['PB-VARIABLE'];
        $this->assertContains($variable, $this->idsOf(Product::query()->priceBetween(26, 30)), "{$label}: 25-27 overlaps 26-30 (lookup)");
        $this->assertContains($variable, $this->idsOf(Product::query()->withoutLookupTable()->priceBetween(26, 30)), "{$label}: 25-27 overlaps 26-30 (meta)");
        $this->assertSame(
            $this->sorted([$ids['PB-EXTERNAL'], $ids['PB-SALE-OPEN'], $variable]),
            $this->idsOf(Product::query()->priceBetween(26, 30)),
            "{$label}: priceBetween(26, 30)"
        );
        $this->assertSame([$ids['PB-OOS']], $this->idsOf(Product::query()->stockStatus('outofstock')), "{$label}: out of stock");
        $this->assertNotContains($ids['PB-OOS'], $this->idsOf(Product::query()->inStock()), "{$label}: in stock");
        $this->assertSame([], $this->idsOf(Product::query()->stockStatus([])), "{$label}: empty status list");
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_on_sale_matches_on_both_paths_without_a_schedule(string $label): void
    {
        $ids = $this->connectTo($label);
        $scheduled = array_map(static fn (string $sku): int => $ids[$sku], self::SCHEDULED);

        $lookup = array_values(array_diff($this->idsOf(Product::query()->onSale()), $scheduled));
        $meta = array_values(array_diff($this->idsOf(Product::query()->withoutLookupTable()->onSale()), $scheduled));

        $this->assertSame($meta, $lookup, "{$label}: onSale()");
        $this->assertSame($this->sorted([$ids['PB-SIMPLE'], $ids['PB-VARIABLE-SALE']]), $lookup, "{$label}: what WooCommerce reported on sale");
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_scheduled_sales_on_each_path(string $label): void
    {
        $ids = $this->connectTo($label);
        $past = $ids['PB-SALE-PAST'];
        $future = $ids['PB-SALE-FUTURE'];
        $open = $ids['PB-SALE-OPEN'];

        // The lookup table: what WooCommerce saved, whatever the time is.
        Carbon::setTestNow(Carbon::createFromTimestamp(4070908800 + 3600));
        $lookup = $this->idsOf(Product::query()->onSale());
        $this->assertContains($open, $lookup, "{$label}: lookup, open-ended sale");
        $this->assertNotContains($past, $lookup, "{$label}: lookup, past sale");
        $this->assertNotContains($future, $lookup, "{$label}: lookup, future sale saved before it started");

        // The meta path applies the schedule at the current time.
        Carbon::setTestNow();
        $meta = $this->idsOf(Product::query()->withoutLookupTable()->onSale());
        $this->assertContains($open, $meta, "{$label}: meta, open-ended sale");
        $this->assertNotContains($past, $meta, "{$label}: meta, past sale");
        $this->assertNotContains($future, $meta, "{$label}: meta, future sale");

        Carbon::setTestNow(Carbon::createFromTimestamp(4070908800 + 3600));
        $meta = $this->idsOf(Product::query()->withoutLookupTable()->onSale());
        $this->assertContains($future, $meta, "{$label}: meta, future sale once it starts");
        $this->assertContains($open, $meta, "{$label}: meta, open-ended sale before its end");
        $this->assertNotContains($past, $meta, "{$label}: meta, past sale");

        Carbon::setTestNow(Carbon::createFromTimestamp(4102358400 + 1));
        $meta = $this->idsOf(Product::query()->withoutLookupTable()->onSale());
        $this->assertNotContains($open, $meta, "{$label}: meta, open-ended sale after its end");
        $this->assertNotContains($future, $meta, "{$label}: meta, future sale after its end");
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_filters_combine_with_other_scopes(string $label): void
    {
        $ids = $this->connectTo($label);

        foreach ([false, true] as $meta) {
            $query = $meta ? Product::query()->withoutLookupTable() : Product::query();
            $found = $this->idsOf($query->published()->productType('variable')->priceBetween(40, 60)->onSale()->inStock());

            $this->assertSame([$ids['PB-VARIABLE-SALE']], $found, "{$label}: ".($meta ? 'meta' : 'lookup'));
        }
    }

    /**
     * Connects to the fixture and returns the product IDs by SKU.
     *
     * @return array<string, int>
     */
    private function connectTo(string $label): array
    {
        $fixture = $this->fixture($label);
        ProductBuilder::forgetLookupTables();
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $woo = $fixture->manifest()['woocommerce'];
        $this->assertIsArray($woo);
        $this->assertIsArray($woo['products']);

        $ids = [];
        foreach ($woo['products'] as $sku => $product) {
            $this->assertIsArray($product);
            $ids[(string) $sku] = (int) $product['id'];
        }

        return $ids;
    }

    /**
     * @param  ProductBuilder<Product>  $query
     * @return list<int>
     */
    private function idsOf(ProductBuilder $query): array
    {
        return $this->sorted(array_map('intval', $query->pluck('ID')->all()));
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return array_values($ids);
    }
}
