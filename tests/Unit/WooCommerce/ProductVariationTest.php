<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;

class ProductVariationTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        Carbon::setTestNow(Carbon::createFromTimestamp(1765000000));

        $db = $this->db();
        $db->table('posts')->insert([
            ['ID' => 11, 'post_title' => 'Variable', 'post_type' => 'product', 'post_status' => 'publish', 'post_parent' => 0, 'menu_order' => 0],
            ['ID' => 21, 'post_title' => 'Red', 'post_type' => 'product_variation', 'post_status' => 'publish', 'post_parent' => 11, 'menu_order' => 1],
            ['ID' => 22, 'post_title' => 'Any', 'post_type' => 'product_variation', 'post_status' => 'publish', 'post_parent' => 11, 'menu_order' => 2],
            ['ID' => 30, 'post_title' => 'A post', 'post_type' => 'post', 'post_status' => 'publish', 'post_parent' => 0, 'menu_order' => 0],
        ]);

        $meta = [
            21 => [
                '_regular_price' => '50.00', '_sale_price' => '45.00', '_price' => '45.00', '_sku' => 'PB-VARIABLE-RED',
                '_stock' => '3', '_stock_status' => 'instock', '_weight' => '1.2', '_virtual' => 'yes',
                'attribute_pa_color' => 'red', 'attribute_size' => 'Large', '_tax_status' => 'taxable',
            ],
            22 => [
                '_regular_price' => '50.00', '_sale_price' => '45.00',
                '_sale_price_dates_from' => '946684800', '_sale_price_dates_to' => '946771200',
                'attribute_pa_color' => '', '_stock_status' => 'outofstock',
            ],
        ];

        foreach ($meta as $id => $rows) {
            foreach ($rows as $key => $value) {
                $db->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function find(int $id): ProductVariation
    {
        $variation = ProductVariation::find($id);
        $this->assertInstanceOf(ProductVariation::class, $variation);

        return $variation;
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_only_variations_are_queried(): void
    {
        $this->assertSame([21, 22], ProductVariation::query()->orderBy('ID')->pluck('ID')->map(static fn ($id): int => (int) $id)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_pricing_accessors_read_the_variation_meta(): void
    {
        $variation = $this->find(21);

        $this->assertSame('45.00', $variation->price);
        $this->assertSame('50.00', $variation->regular_price);
        $this->assertSame('45.00', $variation->sale_price);
        $this->assertTrue($variation->on_sale);
        $this->assertSame('PB-VARIABLE-RED', $variation->sku);
        $this->assertSame('3', $variation->stock);
        $this->assertTrue($variation->in_stock);
        $this->assertSame('instock', $variation->stock_status);
        $this->assertSame('1.2', $variation->weight);
        $this->assertTrue($variation->is_virtual);
        $this->assertFalse($variation->is_downloadable);
        $this->assertTrue($variation->is_taxable);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_follows_the_variations_own_schedule(): void
    {
        $variation = $this->find(22);

        $this->assertFalse($variation->on_sale);
        $this->assertFalse($variation->in_stock);
        $this->assertSame('outofstock', $variation->stock_status);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_type_is_variation(): void
    {
        $variation = $this->find(21);

        $this->assertSame('variation', $variation->type);
        $this->assertSame('product_variation', $variation->post_type);

        $variation->type = 'product_variation';
        $this->assertSame('product_variation', $variation->getAttributes()['post_type']);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_product_is_the_parent_product(): void
    {
        $product = $this->find(21)->product;

        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame(11, (int) $product->ID);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_product_is_null_when_the_parent_is_not_a_product(): void
    {
        $this->db()->table('posts')->where('ID', 21)->update(['post_parent' => 30]);

        $this->assertNull($this->find(21)->product);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variation_attributes_strip_the_prefix(): void
    {
        $this->assertSame(['pa_color' => 'red', 'size' => 'Large'], $this->find(21)->variation_attributes);
        // An empty value means "any".
        $this->assertSame(['pa_color' => ''], $this->find(22)->variation_attributes);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variation_attributes_read_all_meta_after_a_partial_load(): void
    {
        $variation = ProductVariation::query()->withMeta(['_price'])->find(21);
        $this->assertInstanceOf(ProductVariation::class, $variation);

        $this->assertSame(['pa_color' => 'red', 'size' => 'Large'], $variation->variation_attributes);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_variation_without_meta_reads_safely(): void
    {
        $this->db()->table('postmeta')->where('post_id', 21)->delete();
        $variation = $this->find(21);

        $this->assertNull($variation->price);
        $this->assertNull($variation->stock_status);
        $this->assertFalse($variation->on_sale);
        $this->assertFalse($variation->in_stock);
        $this->assertSame([], $variation->variation_attributes);
    }
}
