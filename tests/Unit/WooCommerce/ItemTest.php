<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Item;
use Stallyons\PressBridge\WooCommerce\Model\Meta\ItemMeta;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

class ItemTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo);
        OrderStorageTest::createOrderTables($pdo);
        self::createItemTables($pdo);
        self::seedStore($this->db());
    }

    protected function tearDown(): void
    {
        Eloquent::preventLazyLoading(false);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * The order item tables, as the 3.9.5 and 11.3.1 store dumps show them.
     */
    public static function createItemTables(PDO $pdo, string $prefix = 'wp_'): void
    {
        $pdo->exec("CREATE TABLE {$prefix}woocommerce_order_items (
            order_item_id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_item_name TEXT NOT NULL,
            order_item_type VARCHAR(200) NOT NULL DEFAULT '',
            order_id INTEGER NOT NULL
        )");
        $pdo->exec("CREATE TABLE {$prefix}woocommerce_order_itemmeta (
            meta_id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_item_id INTEGER NOT NULL,
            meta_key VARCHAR(255) NULL,
            meta_value TEXT NULL
        )");
    }

    /**
     * Products 43 (simple), 44 (variable, variations 45 and 46), 47 and 48,
     * the unsold product 50, and orders 59-62 with the items and item meta
     * of the store dumps (order 59: two line items, shipping, a fee and a
     * coupon). Item 9 of order 62 sold product 999, which no longer exists.
     */
    public static function seedStore(Connection $db, string $prefix = 'wp_'): void
    {
        $table = static fn (string $name): string => substr($prefix, 3).$name;

        foreach ([43 => 'product', 44 => 'product', 45 => 'product_variation', 46 => 'product_variation', 47 => 'product', 48 => 'product', 50 => 'product'] as $id => $type) {
            $db->table($table('posts'))->insert(['ID' => $id, 'post_type' => $type, 'post_title' => 'Product '.$id, 'post_status' => 'publish', 'post_parent' => $type === 'product_variation' ? 44 : 0]);
        }

        foreach ([59, 60, 61, 62] as $id) {
            $db->table($table('posts'))->insert(['ID' => $id, 'post_type' => 'shop_order', 'post_status' => 'wc-completed']);
            $db->table($table('wc_orders'))->insert(['id' => $id, 'type' => 'shop_order', 'status' => 'wc-completed']);
        }

        $items = [
            1 => ['PB Simple Shirt', 'line_item', 59, ['_product_id' => '43', '_variation_id' => '0', '_qty' => '2', '_tax_class' => '', '_line_subtotal' => '30', '_line_subtotal_tax' => '0', '_line_total' => '27', '_line_tax' => '0', '_line_tax_data' => 'a:2:{s:5:"total";a:0:{}s:8:"subtotal";a:0:{}}']],
            2 => ['PB Variable Shirt - Red', 'line_item', 59, ['_product_id' => '44', '_variation_id' => '45', '_qty' => '1', '_tax_class' => '', '_line_subtotal' => '25', '_line_subtotal_tax' => '0', '_line_total' => '22.5', '_line_tax' => '0', 'pa_color' => 'red']],
            3 => ['Flat rate', 'shipping', 59, ['method_id' => 'flat_rate', 'instance_id' => '', 'cost' => '5.00', 'total_tax' => '0']],
            4 => ['PB handling fee', 'fee', 59, ['_fee_amount' => '2.50', '_tax_class' => '', '_tax_status' => 'none', '_line_total' => '2.50', '_line_tax' => '0']],
            5 => ['pbsave10', 'coupon', 59, ['discount_amount' => '5.5', 'discount_amount_tax' => '0']],
            6 => ['PB Grouped Child One', 'line_item', 60, ['_product_id' => '47', '_variation_id' => '0', '_qty' => '1', '_line_total' => '10']],
            7 => ['PB Variable Shirt - Blue', 'line_item', 61, ['_product_id' => '44', '_variation_id' => '46', '_qty' => '1', '_line_total' => '27']],
            8 => ['PB Grouped Child Two', 'line_item', 62, ['_product_id' => '48', '_variation_id' => '0', '_qty' => '3', '_line_total' => '36']],
            9 => ['A deleted product', 'line_item', 62, ['_product_id' => '999', '_variation_id' => '998', '_qty' => '1', '_line_total' => '4']],
        ];

        foreach ($items as $id => [$name, $type, $order, $meta]) {
            $db->table($table('woocommerce_order_items'))->insert(['order_item_id' => $id, 'order_item_name' => $name, 'order_item_type' => $type, 'order_id' => $order]);

            foreach ($meta as $key => $value) {
                $db->table($table('woocommerce_order_itemmeta'))->insert(['order_item_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
            }
        }
    }

    private function setOption(string $name, string $value, string $prefix = 'wp_'): void
    {
        $this->db()->table(substr($prefix, 3).'options')->updateOrInsert(['option_name' => $name], ['option_value' => $value]);
        OrderStorage::flush();
    }

    /**
     * Some drivers (PDO SQLite before PHP 8.1, MySQL with emulated
     * prepares) return integer columns as strings; order_id is still an int.
     *
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_the_order_id_is_an_int_when_the_driver_returns_strings(): void
    {
        $this->db()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);

        $item = $this->item(1);

        $this->assertSame(59, $item->order_id);
        $this->assertSame(59, $item->toArray()['order_id']);
    }

    private function item(int $id): Item
    {
        $item = Item::find($id);
        $this->assertInstanceOf(Item::class, $item);

        return $item;
    }

    private function queries(callable $callback): int
    {
        $count = 0;
        $this->db()->listen(function () use (&$count): void {
            $count++;
        });
        $callback();

        return $count;
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_line_item_reads_its_fields(): void
    {
        $item = $this->item(1);

        $this->assertSame(1, $item->id);
        $this->assertSame('PB Simple Shirt', $item->name);
        $this->assertSame('line_item', $item->type);
        $this->assertSame(59, $item->order_id);
        $this->assertSame(43, $item->product_id);
        $this->assertNull($item->variation_id);
        $this->assertSame('2', $item->quantity);
        $this->assertSame('', $item->tax_class);
        $this->assertSame('30.00', $item->line_subtotal);
        $this->assertSame('0.00', $item->line_subtotal_tax);
        $this->assertSame('27.00', $item->line_total);
        $this->assertSame('0.00', $item->line_tax);
        $this->assertSame('27.00', $item->total);
        $this->assertNull($item->discount);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_variation_line_item_reads_its_variation_id(): void
    {
        $item = $this->item(2);

        $this->assertSame(44, $item->product_id);
        $this->assertSame(45, $item->variation_id);
        $this->assertSame('22.50', $item->total);
    }

    /**
     * @return array<string, array{int, string|null, string|null}>
     */
    public static function totals(): array
    {
        return [
            'line item' => [1, '27.00', null],
            'shipping' => [3, '5.00', null],
            'fee' => [4, '2.50', null],
            'coupon' => [5, null, '5.50'],
        ];
    }

    /**
     * @group TC-106
     *
     * @dataProvider totals
     */
    #[Group('TC-106')]
    #[DataProvider('totals')]
    public function test_the_total_and_discount_follow_the_item_type(int $id, ?string $total, ?string $discount): void
    {
        $item = $this->item($id);

        $this->assertSame($total, $item->total);
        $this->assertSame($discount, $item->discount);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_an_item_without_product_meta_has_null_product_fields(): void
    {
        $item = $this->item(3);

        $this->assertNull($item->product_id);
        $this->assertNull($item->variation_id);
        $this->assertNull($item->quantity);
        $this->assertNull($item->line_total);
        $this->assertNull($item->product);
        $this->assertNull($item->variation);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_money_uses_the_price_decimals_of_the_items_site(): void
    {
        $this->setOption('woocommerce_price_num_decimals', '0');

        $this->assertSame('27', $this->item(1)->total);
        $this->assertSame('6', $this->item(5)->discount);
        $this->assertSame('30', $this->item(1)->line_subtotal);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_multisite_prefix_reads_its_own_items_and_decimals(): void
    {
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        OrderStorageTest::createOrderTables($pdo, 'wp_2_');
        self::createItemTables($pdo, 'wp_2_');
        $this->db()->table('2_woocommerce_order_items')->insert(['order_item_id' => 1, 'order_item_name' => 'Site two item', 'order_item_type' => 'line_item', 'order_id' => 70]);
        $this->db()->table('2_woocommerce_order_itemmeta')->insert(['order_item_id' => 1, 'meta_key' => '_line_total', 'meta_value' => '1.2345']);
        $this->setOption('woocommerce_price_num_decimals', '3', 'wp_2_');

        $item = (new Item)->setTablePrefix('wp_2_')->newQuery()->find(1);

        $this->assertInstanceOf(Item::class, $item);
        $this->assertSame('Site two item', $item->name);
        $this->assertSame('1.235', $item->total);
        $this->assertSame('27.00', $this->item(1)->total);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_meta_loads_with_the_item_as_item_meta(): void
    {
        $item = $this->item(1);

        $this->assertTrue($item->relationLoaded('meta'));
        $this->assertInstanceOf(ItemMeta::class, $item->meta->first());
        $this->assertSame('43', $item->getMeta('_product_id'));
        $this->assertSame(['total' => [], 'subtotal' => []], $item->getMeta('_line_tax_data'));
        $this->assertSame('woocommerce_order_itemmeta', (new ItemMeta)->getTable());
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_to_array_appends_corcels_fields(): void
    {
        $array = $this->item(1)->toArray();

        $this->assertSame('2', $array['quantity']);
        $this->assertSame('', $array['tax_class']);
        $this->assertSame('30.00', $array['line_subtotal']);
        $this->assertSame('0.00', $array['line_subtotal_tax']);
        $this->assertSame('27.00', $array['line_total']);
        $this->assertSame('0.00', $array['line_tax']);
        $this->assertSame('PB Simple Shirt', $array['order_item_name']);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_product_and_variation_are_the_sold_models(): void
    {
        $item = $this->item(2);

        $this->assertInstanceOf(BelongsTo::class, $item->product());
        $this->assertInstanceOf(Product::class, $item->product);
        $this->assertSame(44, $item->product->getKey());
        $this->assertInstanceOf(ProductVariation::class, $item->variation);
        $this->assertSame(45, $item->variation->getKey());
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_deleted_product_is_null(): void
    {
        $item = $this->item(9);

        $this->assertSame(999, $item->product_id);
        $this->assertNull($item->product);
        $this->assertNull($item->variation);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_products_eager_load_in_one_query_each(): void
    {
        $items = null;
        $count = $this->queries(function () use (&$items): void {
            $items = Item::with(['product', 'variation'])->orderBy('order_item_id')->get();
        });

        // Items, their meta, products, variations.
        $this->assertSame(4, $count);
        $this->assertNotNull($items);
        $byId = $items->keyBy('order_item_id');
        $this->assertSame(43, $byId[1]->product?->getKey());
        $this->assertSame(45, $byId[2]->variation?->getKey());
        $this->assertNull($byId[3]->product);
        $this->assertNull($byId[9]->product);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_an_item_without_a_product_does_not_lazy_load(): void
    {
        Eloquent::preventLazyLoading();

        $item = $this->item(3);

        $this->assertNull($item->product);
        $this->assertNull($item->variation);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function stores(): array
    {
        return ['hpos' => ['hpos'], 'posts' => ['posts']];
    }

    /**
     * @group TC-106
     *
     * @dataProvider stores
     */
    #[Group('TC-106')]
    #[DataProvider('stores')]
    public function test_order_is_the_items_order_in_either_store(string $storage): void
    {
        $this->setOption('woocommerce_custom_orders_table_enabled', $storage === 'hpos' ? 'yes' : 'no');

        $order = $this->item(6)->order;

        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame(60, (int) $order->getKey());
        $this->assertSame($storage, $order->storage);
    }
}
