<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Customer;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Support\AddressSource;
use Stallyons\PressBridge\WooCommerce\Support\BillingAddress;
use Stallyons\PressBridge\WooCommerce\Support\ShippingAddress;

/**
 * A WooCommerce customer: a user with orders, an order count and the
 * addresses kept in their usermeta.
 *
 * @group TC-107
 */
#[Group('TC-107')]
class CustomerTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->createSite('wp_');
    }

    protected function tearDown(): void
    {
        Eloquent::preventLazyLoading(false);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function stores(): array
    {
        return [
            'hpos' => ['hpos'],
            'posts' => ['posts'],
        ];
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * A site's tables, with users 16 (three orders), 17 (one order) and 18
     * (none).
     */
    private function createSite(string $prefix): void
    {
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo, $prefix);
        OrderStorageTest::createOrderTables($pdo, $prefix);
        ItemTest::createItemTables($pdo, $prefix);

        $this->db()->table($this->table('users', $prefix))->insert([
            ['ID' => 16, 'user_login' => 'ann'],
            ['ID' => 17, 'user_login' => 'bob'],
            ['ID' => 18, 'user_login' => 'cat'],
        ]);
    }

    private function table(string $name, string $prefix = 'wp_'): string
    {
        // The connection adds "wp_".
        return substr($prefix, 3).$name;
    }

    private function useStore(string $storage, string $prefix = 'wp_'): void
    {
        $this->db()->table($this->table('options', $prefix))->updateOrInsert(
            ['option_name' => 'woocommerce_custom_orders_table_enabled'],
            ['option_value' => $storage === 'hpos' ? 'yes' : 'no']
        );
        OrderStorage::flush();
    }

    /**
     * An order (or another row of the order table) of a customer, where
     * the storage keeps it.
     */
    private function order(string $storage, int $id, int $customer, string $status = 'wc-completed', string $type = 'shop_order', string $prefix = 'wp_'): void
    {
        if ($storage === 'hpos') {
            $this->db()->table($this->table('wc_orders', $prefix))->insert(['id' => $id, 'type' => $type, 'status' => $status, 'customer_id' => $customer]);

            return;
        }

        $this->db()->table($this->table('posts', $prefix))->insert(['ID' => $id, 'post_type' => $type, 'post_status' => $status]);
        $this->db()->table($this->table('postmeta', $prefix))->insert(['post_id' => $id, 'meta_key' => '_customer_user', 'meta_value' => (string) $customer]);
    }

    /**
     * Orders 59-61 of customer 16 (61 processing), 62 of customer 17, the
     * guest order 63, and a refund of customer 16 that is not an order.
     */
    private function sampleOrders(string $storage, string $prefix = 'wp_'): void
    {
        $this->useStore($storage, $prefix);
        $this->order($storage, 59, 16, 'wc-completed', 'shop_order', $prefix);
        $this->order($storage, 60, 16, 'wc-completed', 'shop_order', $prefix);
        $this->order($storage, 61, 16, 'wc-processing', 'shop_order', $prefix);
        $this->order($storage, 62, 17, 'wc-completed', 'shop_order', $prefix);
        $this->order($storage, 63, 0, 'wc-completed', 'shop_order', $prefix);
        $this->order($storage, 64, 16, 'wc-completed', 'shop_order_refund', $prefix);
    }

    private function userMeta(int $user, string $key, string $value, string $prefix = 'wp_'): void
    {
        $this->db()->table($this->table('usermeta', $prefix))->insert(['user_id' => $user, 'meta_key' => $key, 'meta_value' => $value]);
    }

    private function customer(int $id): Customer
    {
        $customer = Customer::query()->find($id);
        $this->assertInstanceOf(Customer::class, $customer);

        return $customer;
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
     * @param  iterable<Eloquent>  $models
     * @return list<int>
     */
    private static function ids(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = (int) $model->getKey();
        }

        sort($ids);

        return $ids;
    }

    // The model

    public function test_a_customer_is_a_user_and_an_address_source(): void
    {
        $customer = $this->customer(16);

        $this->assertInstanceOf(User::class, $customer);
        $this->assertInstanceOf(AddressSource::class, $customer);
        $this->assertSame('ann', $customer->user_login);
    }

    // Orders

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_orders_are_the_customers_orders_on_both_stores(string $storage): void
    {
        $this->sampleOrders($storage);

        $customer = $this->customer(16);

        $this->assertInstanceOf($storage === 'hpos' ? HasMany::class : HasManyByMeta::class, $customer->orders());
        $this->assertSame([59, 60, 61], self::ids($customer->orders));
        $this->assertContainsOnlyInstancesOf(Order::class, $customer->orders);
        $this->assertSame($storage, $customer->orders[0]->storage);
        $this->assertSame([62], self::ids($this->customer(17)->orders));
        $this->assertSame([], self::ids($this->customer(18)->orders));
        $this->assertSame([61], self::ids($customer->orders()->processing()->get()));
    }

    /**
     * Each customer gets exactly their orders, one with no orders an empty
     * collection, and no matching column leaks out.
     *
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_orders_eager_load_across_several_customers(string $storage): void
    {
        $this->sampleOrders($storage);

        $customers = Customer::query()->with('orders')->orderBy('ID')->get();
        Eloquent::preventLazyLoading();

        $this->assertSame(0, $this->queries(function () use ($customers): void {
            $this->assertSame([[59, 60, 61], [62], []], $customers->map(fn (Customer $customer): array => self::ids($customer->orders))->all());
            $this->assertInstanceOf(Collection::class, $customers[2]->orders);
        }));

        foreach ($customers[0]->orders as $order) {
            $this->assertArrayNotHasKey(HasManyByMeta::KEY_ALIAS, $order->getAttributes());
            $this->assertArrayNotHasKey(HasManyByMeta::KEY_ALIAS, $order->getOriginal());
            $this->assertSame([], $order->getDirty());
        }
    }

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_eager_loaded_orders_serialize_without_the_matching_column(string $storage): void
    {
        $this->sampleOrders($storage);

        $customer = Customer::query()->with(['orders' => fn ($query) => $query->withDetails()])->findOrFail(16);
        $array = $customer->toArray();

        $this->assertCount(3, $array['orders']);

        foreach ($array['orders'] as $order) {
            $this->assertArrayNotHasKey(HasManyByMeta::KEY_ALIAS, $order);
        }
    }

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_has_and_doesnt_have_orders(string $storage): void
    {
        $this->sampleOrders($storage);
        // Only a refund: not an order.
        $this->db()->table('users')->insert(['ID' => 19, 'user_login' => 'dan']);
        $this->order($storage, 65, 19, 'wc-completed', 'shop_order_refund');

        $this->assertSame([16, 17], self::ids(Customer::has('orders')->get()));
        $this->assertSame([18, 19], self::ids(Customer::doesntHave('orders')->get()));
        $this->assertSame([16], self::ids(Customer::has('orders', '>=', 2)->get()));
    }

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_where_has_applies_the_callback_to_the_orders(string $storage): void
    {
        $this->sampleOrders($storage);

        $processing = static function (Builder $query): void {
            $query->status('processing');
        };

        $this->assertSame([16], self::ids(Customer::whereHas('orders', $processing)->get()));
        $this->assertSame([17, 18], self::ids(Customer::whereDoesntHave('orders', $processing)->get()));
    }

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_with_count_counts_the_orders(string $storage): void
    {
        $this->sampleOrders($storage);

        $customers = Customer::query()->withCount('orders')->orderBy('ID')->get();

        $this->assertSame([3, 1, 0], $customers->map(fn (Customer $customer): int => (int) $customer->getAttribute('orders_count'))->all());
        $this->assertSame([3, 1, 0], $customers->map(fn (Customer $customer): ?int => $customer->order_count)->all());
    }

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_an_unsaved_customer_has_no_orders_without_a_query(string $storage): void
    {
        $this->sampleOrders($storage);
        $customer = new Customer;
        $customer->orders();

        $this->assertSame(0, $this->queries(function () use ($customer): void {
            $this->assertSame([], self::ids($customer->orders));
        }));
    }

    /**
     * Orders follow the customer model's table prefix and that prefix's
     * order storage. The schema here is a test setup with its own users
     * table, not a real multisite network.
     */
    public function test_a_multisite_prefix_reads_its_own_orders(): void
    {
        $this->createSite('wp_2_');
        $this->sampleOrders('posts');
        $this->useStore('hpos', 'wp_2_');
        $this->order('hpos', 70, 16, 'wc-completed', 'shop_order', 'wp_2_');
        $this->order('hpos', 71, 16, 'wc-completed', 'shop_order', 'wp_2_');
        $this->order('hpos', 72, 17, 'wc-completed', 'shop_order', 'wp_2_');

        $query = static fn () => (new Customer)->setTablePrefix('wp_2_')->newQuery();

        $customer = $query()->findOrFail(16);
        $this->assertSame('hpos', $customer->orders()->getRelated()->storage);
        $this->assertSame([70, 71], self::ids($customer->orders));
        $this->assertSame([[70, 71], [72], []], $query()->with('orders')->orderBy('ID')->get()->map(fn (Customer $c): array => self::ids($c->orders))->all());
        $this->assertSame([16, 17], self::ids($query()->has('orders')->get()));
        $this->assertSame([2, 1, 0], $query()->withCount('orders')->orderBy('ID')->get()->map(fn (Customer $c): ?int => $c->order_count)->all());

        // The main site still reads its own posts orders.
        $this->assertSame([59, 60, 61], self::ids($this->customer(16)->orders));
    }

    // Order count

    public function test_order_count_reads_the_order_count_meta_first(): void
    {
        $this->sampleOrders('posts');
        $this->userMeta(16, '_order_count', '5');

        $this->assertSame(5, $this->customer(16)->order_count);
        $this->assertSame(5, Customer::query()->withCount('orders')->findOrFail(16)->order_count);
    }

    public function test_order_count_is_null_without_meta_or_a_loaded_count(): void
    {
        $this->sampleOrders('hpos');
        $this->userMeta(17, '_order_count', 'not a number');

        $this->assertNull($this->customer(16)->order_count);
        $this->assertNull($this->customer(17)->order_count);
        $this->assertSame(1, Customer::query()->withCount('orders')->findOrFail(17)->order_count);
    }

    public function test_order_count_never_counts_the_orders_itself(): void
    {
        $this->sampleOrders('hpos');
        $customer = Customer::query()->with('meta')->findOrFail(16);
        Eloquent::preventLazyLoading();

        $this->assertSame(0, $this->queries(function () use ($customer): void {
            $this->assertNull($customer->order_count);
            $this->assertArrayHasKey('order_count', $customer->toArray());
        }));
        $this->assertFalse($customer->relationLoaded('orders'));
    }

    // Addresses

    public function test_addresses_are_read_from_usermeta(): void
    {
        foreach (['first_name' => 'Customer', 'city' => 'San Francisco', 'email' => 'customer1@example.test', 'phone' => '555-0100', 'company' => ''] as $key => $value) {
            $this->userMeta(16, 'billing_'.$key, $value);
        }

        $this->userMeta(16, 'shipping_city', 'Austin');
        $this->userMeta(16, 'shipping_email', 'never@example.test');

        $customer = $this->customer(16);

        $this->assertInstanceOf(BillingAddress::class, $customer->billing_address);
        $this->assertInstanceOf(ShippingAddress::class, $customer->shipping_address);
        $this->assertSame('Customer', $customer->billing_address->first_name);
        $this->assertSame('San Francisco', $customer->billing_address->city);
        $this->assertSame('customer1@example.test', $customer->billing_address->email);
        $this->assertSame('555-0100', $customer->billing_address->phone);
        $this->assertNull($customer->billing_address->company);
        $this->assertSame('Austin', $customer->shipping_address->city);
        $this->assertArrayNotHasKey('email', $customer->shipping_address->toArray());
        $this->assertSame('Austin', $customer->addressField('shipping', 'city'));
    }

    public function test_a_customer_without_address_meta_has_every_key_null(): void
    {
        $customer = $this->customer(18);

        $this->assertSame([], array_filter($customer->billing_address->toArray()));
        $this->assertSame([], array_filter($customer->shipping_address->toArray()));
    }

    public function test_to_array_appends_corcels_fields(): void
    {
        $this->sampleOrders('posts');
        $this->userMeta(16, 'billing_city', 'San Francisco');

        $array = $this->customer(16)->toArray();

        $this->assertArrayHasKey('order_count', $array);
        $this->assertSame('San Francisco', $array['billing_address']['city']);
        $this->assertArrayHasKey('shipping_address', $array);
        $this->assertArrayNotHasKey('user_pass', $array);
    }

    // Lists of orders with their customers

    /**
     * Orders listed with their details, items and customers (with the
     * customers' meta) serialize without another query.
     *
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_orders_with_items_and_customer_meta_serialize_without_queries(string $storage): void
    {
        $this->sampleOrders($storage);
        $this->userMeta(16, 'billing_city', 'San Francisco');
        $this->userMeta(16, '_order_count', '3');
        $this->db()->table('woocommerce_order_items')->insert(['order_item_id' => 1, 'order_item_name' => 'PB Simple Shirt', 'order_item_type' => 'line_item', 'order_id' => 59]);
        $this->db()->table('woocommerce_order_itemmeta')->insert(['order_item_id' => 1, 'meta_key' => '_line_total', 'meta_value' => '27']);

        $orders = Order::query()->withDetails()->with(['items', 'customer.meta'])->get();
        Eloquent::preventLazyLoading();

        $this->assertSame(0, $this->queries(function () use ($orders): void {
            $array = $orders->keyBy(static fn (Order $order): int => (int) $order->getKey())->toArray();

            $this->assertSame('San Francisco', $array[59]['customer']['billing_address']['city']);
            $this->assertSame(3, $array[59]['customer']['order_count']);
            $this->assertSame('27.00', $array[59]['items'][0]['line_total']);
            $this->assertNull($array[63]['customer']);
        }));
    }

    // The order's customer

    /**
     * @dataProvider stores
     */
    #[DataProvider('stores')]
    public function test_an_orders_customer_is_a_customer(string $storage): void
    {
        $this->sampleOrders($storage);

        $order = Order::query()->findOrFail(59);

        $this->assertInstanceOf(BelongsTo::class, $order->customer());
        $this->assertInstanceOf(Customer::class, $order->customer);
        $this->assertSame(16, (int) $order->customer->getKey());
        $this->assertSame([59, 60, 61], self::ids($order->customer->orders));

        $eager = Order::query()->with('customer')->findOrFail(62);
        $this->assertInstanceOf(Customer::class, $eager->customer);
        $this->assertNull(Order::query()->findOrFail(63)->customer);
    }
}
