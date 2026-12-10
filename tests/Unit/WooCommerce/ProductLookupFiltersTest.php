<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Builder\ProductBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Product;

/**
 * The product filters on SQLite: the meta path when the lookup table is
 * missing, the lookup path when it exists, the table check cached per
 * connection and prefix, and argument checks.
 *
 * @group TC-108
 */
#[Group('TC-108')]
class ProductLookupFiltersTest extends TestCase
{
    /** A fixed "now" between the past and the future sale windows. */
    private const NOW = 1765000000;

    private const PAST_FROM = 946684800;

    private const PAST_TO = 946771200;

    private const FUTURE_FROM = 4070908800;

    private const FUTURE_TO = 4070995200;

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        ProductBuilder::forgetLookupTables();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        Carbon::setTestNow(Carbon::createFromTimestamp(self::NOW));
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ProductBuilder::forgetLookupTables();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    public function test_without_the_table_the_filters_read_meta(): void
    {
        $this->assertStringNotContainsString('wc_product_meta_lookup', Product::query()->priceBetween(1, 2)->toSql());

        $this->assertSame([10, 11, 15, 27], $this->ids(Product::query()->priceBetween(10, 26)));
        // The variable product's own prices are 25 and 27: 25-27 overlaps 26-30.
        $this->assertSame([11, 13, 18, 20], $this->ids(Product::query()->priceBetween(26, 30)));
        $this->assertSame([15], $this->ids(Product::query()->priceBetween('12', '12.00')));
        $this->assertSame([10, 11, 13, 14, 15], $this->ids(Product::query()->inStock()));
        $this->assertSame([16], $this->ids(Product::query()->stockStatus('outofstock')));
        $this->assertSame([16, 17], $this->ids(Product::query()->stockStatus(['outofstock', 'onbackorder'])));
        $this->assertSame([], $this->ids(Product::query()->stockStatus([])));
    }

    public function test_the_meta_sale_filter_follows_the_on_sale_attribute(): void
    {
        $expected = [10, 14, 18, 20, 28];

        $this->assertSame($expected, $this->ids(Product::query()->onSale()));
        $this->assertSame($expected, $this->onSaleByAttribute());

        // Once the future sale has started, and after every sale has ended.
        foreach ([self::FUTURE_FROM + 60, self::FUTURE_TO + 60] as $now) {
            Carbon::setTestNow(Carbon::createFromTimestamp($now));
            $this->assertSame($this->onSaleByAttribute(), $this->ids(Product::query()->onSale()), "at {$now}");
        }

        Carbon::setTestNow(Carbon::createFromTimestamp(self::FUTURE_FROM + 60));
        $this->assertContains(19, $this->ids(Product::query()->onSale()));
    }

    public function test_with_the_table_the_filters_read_it(): void
    {
        $this->createLookupTable();
        $rows = [
            // product_id, min_price, max_price, onsale, stock_status
            [10, '15.00', '15.00', 1, 'instock'],
            [11, '25.00', '27.00', 0, 'instock'],
            [13, '30.00', '30.00', 0, 'instock'],
            [14, '45.00', '50.00', 0, 'instock'],
            [15, '12.00', '12.00', 0, 'instock'],
            [16, '8.00', '8.00', 0, 'outofstock'],
            [24, '45.00', '45.00', 1, 'instock'],
            // The future sale, saved while it had not started.
            [19, '40.00', '40.00', 0, 'instock'],
        ];
        foreach ($rows as [$id, $min, $max, $onsale, $status]) {
            $this->db()->table('wc_product_meta_lookup')->insert([
                'product_id' => $id, 'min_price' => $min, 'max_price' => $max, 'onsale' => $onsale, 'stock_status' => $status,
            ]);
        }

        $this->assertStringContainsString('wc_product_meta_lookup', Product::query()->priceBetween(1, 2)->toSql());
        $this->assertSame([10, 11, 15], $this->ids(Product::query()->priceBetween(10, 26)));
        $this->assertSame([11, 13], $this->ids(Product::query()->priceBetween(26, 30)));
        $this->assertSame([16], $this->ids(Product::query()->stockStatus('outofstock')));
        // A variable product is on sale through a published variation's row.
        $this->assertSame([10, 14], $this->ids(Product::query()->onSale()));

        // The table is a snapshot; the meta path applies the schedule now.
        Carbon::setTestNow(Carbon::createFromTimestamp(self::FUTURE_FROM + 60));
        $this->assertNotContains(19, $this->ids(Product::query()->onSale()));
        $this->assertContains(19, $this->ids(Product::query()->withoutLookupTable()->onSale()));
    }

    public function test_without_lookup_table_forces_the_meta_path(): void
    {
        $this->createLookupTable();

        $sql = Product::query()->withoutLookupTable()->priceBetween(1, 2)->inStock()->onSale()->toSql();

        $this->assertStringNotContainsString('wc_product_meta_lookup', $sql);
    }

    public function test_the_table_check_is_cached_per_connection_and_prefix(): void
    {
        $this->assertStringNotContainsString('wc_product_meta_lookup', Product::query()->inStock()->toSql());

        $this->createLookupTable();
        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();
        $this->assertStringNotContainsString('wc_product_meta_lookup', Product::query()->inStock()->toSql(), 'cached answer');
        $this->assertSame([], $this->db()->getQueryLog(), 'no second check');

        // Another prefix on the same connection is checked on its own.
        $this->createLookupTable('wp_2_');
        $site = (new Product)->setTablePrefix('wp_2_');
        $this->assertStringContainsString('wc_product_meta_lookup', $site->newQuery()->inStock()->toSql());

        ProductBuilder::forgetLookupTables();
        $this->assertStringContainsString('wc_product_meta_lookup', Product::query()->inStock()->toSql(), 'after forgetting');
    }

    /**
     * @return array<string, array{int|float|string, int|float|string}>
     */
    public static function badBounds(): array
    {
        return [
            'reversed' => [30, 10],
            'reversed strings' => ['30', '10.5'],
            'not a number' => ['cheap', 10],
            'empty string' => ['', 10],
            'not a number max' => [10, '20 dollars'],
            'infinite' => [0, INF],
            'NAN' => [NAN, 10],
        ];
    }

    /**
     * @dataProvider badBounds
     */
    #[DataProvider('badBounds')]
    public function test_bad_price_bounds_throw(int|float|string $min, int|float|string $max): void
    {
        $this->expectException(InvalidArgumentException::class);

        Product::query()->priceBetween($min, $max);
    }

    public function test_an_empty_stock_status_in_a_list_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Product::query()->stockStatus(['instock', '']);
    }

    public function test_an_empty_stock_status_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Product::query()->stockStatus('');
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function createLookupTable(string $prefix = 'wp_'): void
    {
        $this->db()->getPdo()->exec("CREATE TABLE {$prefix}wc_product_meta_lookup (product_id INTEGER PRIMARY KEY, sku TEXT NULL, virtual INTEGER NULL DEFAULT 0, downloadable INTEGER NULL DEFAULT 0, min_price NUMERIC NULL, max_price NUMERIC NULL, onsale INTEGER NULL DEFAULT 0, stock_quantity REAL NULL, stock_status TEXT NULL DEFAULT 'instock', rating_count INTEGER NULL DEFAULT 0, average_rating NUMERIC NULL DEFAULT 0, total_sales INTEGER NULL DEFAULT 0)");
    }

    private function seed(): void
    {
        $db = $this->db();

        foreach ([1 => 'simple', 2 => 'variable'] as $id => $slug) {
            $db->table('terms')->insert(['term_id' => $id, 'name' => ucfirst($slug), 'slug' => $slug, 'term_group' => 0]);
            $db->table('term_taxonomy')->insert(['term_taxonomy_id' => $id + 100, 'term_id' => $id, 'taxonomy' => 'product_type', 'description' => '', 'parent' => 0, 'count' => 0]);
        }

        // Simple product on sale, no schedule.
        $this->product(10, 'simple', ['_price' => '15.00', '_regular_price' => '20.00', '_sale_price' => '15.00', '_stock_status' => 'instock']);
        // Variable product, 25-27, nothing on sale.
        $this->product(11, 'variable', ['_price' => ['25.00', '27.00'], '_stock_status' => 'instock']);
        $this->variation(21, 11, 'publish', ['_regular_price' => '25.00', '_sale_price' => '', '_price' => '25.00']);
        $this->variation(22, 11, 'publish', ['_regular_price' => '27.00', '_sale_price' => '', '_price' => '27.00']);
        // A private variation on sale does not count.
        $this->variation(23, 11, 'private', ['_regular_price' => '30.00', '_sale_price' => '20.00', '_price' => '20.00']);
        $this->product(13, 'simple', ['_price' => '30.00', '_regular_price' => '30.00', '_stock_status' => 'instock']);
        // Variable product with one published variation on sale.
        $this->product(14, 'variable', ['_price' => ['45.00', '50.00'], '_stock_status' => 'instock']);
        $this->variation(24, 14, 'publish', ['_regular_price' => '50.00', '_sale_price' => '45.00', '_price' => '45.00']);
        $this->variation(25, 14, 'publish', ['_regular_price' => '50.00', '_sale_price' => '', '_price' => '50.00']);
        $this->product(15, 'simple', ['_price' => '12.00', '_regular_price' => '12.00', '_stock_status' => 'instock']);
        $this->product(16, 'simple', ['_price' => '8.00', '_regular_price' => '8.00', '_stock_status' => 'outofstock']);
        // No price at all.
        $this->product(17, 'simple', ['_price' => '', '_stock_status' => 'onbackorder']);
        // Scheduled sales: past, future, open-ended.
        $this->product(18, 'simple', ['_price' => '30.00', '_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_from' => '', '_sale_price_dates_to' => '4102358400']);
        $this->product(19, 'simple', ['_price' => '40.00', '_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_from' => (string) self::FUTURE_FROM, '_sale_price_dates_to' => (string) self::FUTURE_TO]);
        $this->product(20, 'simple', ['_price' => '30.00', '_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_from' => (string) (self::NOW - 60)]);
        $this->product(26, 'simple', ['_price' => '40.00', '_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_from' => (string) self::PAST_FROM, '_sale_price_dates_to' => (string) self::PAST_TO]);
        // Sale price not below the regular price, and compared as numbers ("9" < "10").
        $this->product(27, 'simple', ['_price' => '10.00', '_regular_price' => '10.00', '_sale_price' => '10.00']);
        $this->product(28, 'simple', ['_price' => '9', '_regular_price' => '10', '_sale_price' => '9']);
        // A variable product that kept a regular price is judged by its own prices.
        $this->product(29, 'variable', ['_regular_price' => '50.00']);
        $this->variation(31, 29, 'publish', ['_regular_price' => '50.00', '_sale_price' => '45.00', '_price' => '45.00']);
    }

    /**
     * @param  array<string, string|list<string>>  $meta
     */
    private function product(int $id, string $type, array $meta): void
    {
        $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Product {$id}", 'post_type' => 'product', 'post_status' => 'publish']);
        $this->meta($id, $meta);
        $this->db()->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => ['simple' => 101, 'variable' => 102][$type], 'term_order' => 0]);
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function variation(int $id, int $parent, string $status, array $meta): void
    {
        $this->db()->table('posts')->insert([
            'ID' => $id, 'post_title' => "Variation {$id}", 'post_type' => 'product_variation',
            'post_status' => $status, 'post_parent' => $parent,
        ]);
        $this->meta($id, $meta);
    }

    /**
     * @param  array<string, string|list<string>>  $meta
     */
    private function meta(int $id, array $meta): void
    {
        foreach ($meta as $key => $values) {
            foreach ((array) $values as $value) {
                $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
            }
        }
    }

    /**
     * @param  ProductBuilder<Product>  $query
     * @return list<int>
     */
    private function ids(ProductBuilder $query): array
    {
        $ids = array_map('intval', $query->pluck('ID')->all());
        sort($ids);

        return array_values($ids);
    }

    /**
     * The products whose on_sale attribute is true now.
     *
     * @return list<int>
     */
    private function onSaleByAttribute(): array
    {
        $ids = [];

        foreach (Product::with(['meta', 'productTypes.term', 'variations.meta'])->get() as $product) {
            if ($product->on_sale) {
                $ids[] = (int) $product->getKey();
            }
        }
        sort($ids);

        return $ids;
    }
}
