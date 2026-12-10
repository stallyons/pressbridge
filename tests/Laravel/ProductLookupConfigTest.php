<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\WooCommerce\Model\Builder\ProductBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Product;

/**
 * The setting pressbridge.woocommerce.lookup_table picks the product
 * filters' source.
 *
 * @group TC-108
 */
#[Group('TC-108')]
class ProductLookupConfigTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        ProductBuilder::forgetLookupTables();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec('CREATE TABLE wp_wc_product_meta_lookup (product_id INTEGER PRIMARY KEY, min_price NUMERIC NULL, max_price NUMERIC NULL, onsale INTEGER NULL DEFAULT 0, stock_status TEXT NULL)');
    }

    protected function tearDown(): void
    {
        ProductBuilder::forgetLookupTables();
        Database::reset();
        parent::tearDown();
    }

    public function test_the_default_reads_the_lookup_table(): void
    {
        $this->assertTrue(config('pressbridge.woocommerce.lookup_table'));
        $this->assertStringContainsString('wc_product_meta_lookup', Product::query()->inStock()->toSql());
    }

    public function test_false_reads_the_meta(): void
    {
        config(['pressbridge.woocommerce.lookup_table' => false]);

        $sql = Product::query()->priceBetween(1, 2)->inStock()->onSale()->toSql();

        $this->assertStringNotContainsString('wc_product_meta_lookup', $sql);
    }
}
