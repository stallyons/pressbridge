<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\ProductAttribute;

class ProductAttributeTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        ProductTest::createAttributeTable($this->db()->getPdo());
        $this->db()->table('woocommerce_attribute_taxonomies')->insert([
            ['attribute_id' => 1, 'attribute_name' => 'color', 'attribute_label' => 'Color', 'attribute_type' => 'select', 'attribute_orderby' => 'menu_order', 'attribute_public' => 0],
            ['attribute_id' => 2, 'attribute_name' => 'size', 'attribute_label' => 'Size', 'attribute_type' => 'select', 'attribute_orderby' => 'name', 'attribute_public' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_aliases_read_the_attribute_columns(): void
    {
        $attribute = ProductAttribute::find(2);
        $this->assertInstanceOf(ProductAttribute::class, $attribute);

        $this->assertSame(2, (int) $attribute->id);
        $this->assertSame('size', $attribute->slug);
        $this->assertSame('Size', $attribute->name);
        $this->assertSame('select', $attribute->type);
        $this->assertSame('name', $attribute->order_by);
        $this->assertTrue($attribute->public);
        $this->assertTrue($attribute->attribute_public);
        $this->assertSame('pa_size', $attribute->taxonomy());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_standalone_attribute_has_no_terms_or_options(): void
    {
        $attribute = ProductAttribute::find(1);
        $this->assertInstanceOf(ProductAttribute::class, $attribute);

        $this->assertSame([], $attribute->terms->all());
        $this->assertSame([], $attribute->options);
        $this->assertFalse($attribute->public);
        $this->assertSame(['Color', 'Size'], ProductAttribute::query()->orderBy('attribute_id')->get()->map(static fn (ProductAttribute $a) => $a->name)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_the_table_takes_the_site_prefix(): void
    {
        $attribute = (new ProductAttribute)->setTablePrefix('wp_2_');

        $this->assertStringContainsString('wp_2_woocommerce_attribute_taxonomies', $attribute->newQuery()->toSql());
    }
}
