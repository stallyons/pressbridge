<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\WooCommerce;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;
use Stallyons\PressBridge\Tests\Integration\ProfileFixturesTest;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

/**
 * Orders read from the WooCommerce fixtures, checked against what
 * WooCommerce itself reported for each order (manifest woocommerce.orders).
 * The fixtures keep orders in the order tables (woo-hpos, woo-hpos-sync)
 * or in posts (woo-legacy, woo-posts).
 */
class OrderTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        OrderStorage::reset();
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();
        $container->forgetInstance('config');
        unset($container['config']);

        Model::preventLazyLoading(false);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        return ProfileFixturesTest::wooLabels();
    }

    /**
     * The profiles whose manifest records orders in the order tables.
     *
     * @return array<string, array{string}>
     */
    public static function orderTableLabels(): array
    {
        return self::labelsStoredIn('hpos');
    }

    /**
     * The profiles whose manifest records orders in posts.
     *
     * @return array<string, array{string}>
     */
    public static function postsLabels(): array
    {
        return self::labelsStoredIn('posts');
    }

    /**
     * @group TC-103
     *
     * @dataProvider orderTableLabels
     */
    #[Group('TC-103')]
    #[DataProvider('orderTableLabels')]
    public function test_completed_orders_on_order_table_stores(string $label): void
    {
        $woo = $this->connectTo($label);

        $this->assertCompletedOrdersAndShape($label, $woo, 'hpos');
        $this->assertNoPlaceholders($label, $woo);
    }

    /**
     * @group TC-104
     *
     * @dataProvider postsLabels
     */
    #[Group('TC-104')]
    #[DataProvider('postsLabels')]
    public function test_completed_orders_on_posts_stores(string $label): void
    {
        $woo = $this->connectTo($label);

        $this->assertCompletedOrdersAndShape($label, $woo, 'posts');
        $this->assertNoPlaceholders($label, $woo);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider labels
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('labels')]
    public function test_every_order_matches_the_manifest(string $label): void
    {
        $woo = $this->connectTo($label);

        $this->assertOrdersMatch($label, $woo['orders'], $woo['storage']);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider labels
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('labels')]
    public function test_eager_loaded_orders_need_no_lazy_loads(string $label): void
    {
        $woo = $this->connectTo($label);
        Model::preventLazyLoading();

        $orders = Order::query()->withDetails()->with('customer')->get();

        $this->assertCount(count($woo['orders']), $orders, "{$label}: orders");
        $this->assertOrdersMatch($label, $woo['orders'], $woo['storage'], $orders->all());

        foreach ($orders as $order) {
            $this->assertIsArray($order->toArray());
        }
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider labels
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('labels')]
    public function test_the_customer_filter_and_relation(string $label): void
    {
        $woo = $this->connectTo($label);
        $customerId = $woo['customers']['customer1']['id'];

        $expected = [];
        foreach ($woo['orders'] as $order) {
            if ($order['customer_id'] === $customerId) {
                $expected[] = $order['id'];
            }
        }

        $orders = Order::query()->customer($customerId)->get();
        $this->assertSame($this->sorted($expected), $this->sorted($this->ids($orders->all())), "{$label}: the customer's orders");

        $first = $orders->first();
        $this->assertInstanceOf(Order::class, $first);
        $this->assertInstanceOf(User::class, $first->customer);
        $this->assertSame($customerId, (int) $first->customer->getKey());
    }

    /**
     * The taxed order (10% on the line item and on shipping): tax is the
     * cart tax only, on both storages, and with shipping_tax it adds up to
     * WooCommerce's total tax and to the order total.
     *
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider labels
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('labels')]
    public function test_the_taxed_order_splits_cart_and_shipping_tax(string $label): void
    {
        $woo = $this->connectTo($label);
        $this->assertTaxedOrder($label, $woo['orders'], $woo['storage']);
    }

    /**
     * The same taxed order read from the synced post copies of an order
     * table store gives the same amounts.
     *
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_the_taxed_order_reads_the_same_from_the_synced_posts(): void
    {
        $woo = $this->connectTo('woo-hpos-sync');
        $this->configureStorage('posts');

        $this->assertTaxedOrder('woo-hpos-sync', $woo['orders'], 'posts');
    }

    /**
     * @param  list<array<string, mixed>>  $orders
     */
    private function assertTaxedOrder(string $label, array $orders, string $storage): void
    {
        $taxed = array_values(array_filter($orders, static fn (array $order): bool => $order['total_tax'] !== '0.00'));
        $this->assertCount(1, $taxed, "{$label}: one taxed order in the manifest");
        $expected = $taxed[0];
        $this->assertSame($expected, end($orders), "{$label}: the taxed order is the last one");
        $this->assertNotSame('0.00', $expected['cart_tax'], "{$label}: cart tax");
        $this->assertNotSame('0.00', $expected['shipping_tax'], "{$label}: shipping tax");

        $order = Order::query()->find($expected['id']);
        $this->assertInstanceOf(Order::class, $order);
        $at = "{$label}: order {$expected['id']}";

        $this->assertSame($storage, $order->storage, "{$at} storage");
        $this->assertSame($expected['cart_tax'], $order->tax, "{$at} tax");
        $this->assertSame($expected['shipping_tax'], $order->shipping_tax, "{$at} shipping tax");
        $this->assertSame($expected['shipping_total'], $order->shipping, "{$at} shipping");
        $this->assertSame($expected['total'], $order->total, "{$at} total");
        $this->assertSame($expected['total_tax'], number_format((float) $order->tax + (float) $order->shipping_tax, 2, '.', ''), "{$at} tax + shipping tax = total tax");

        $lines = 0.0;
        foreach ($expected['items'] as $item) {
            if ($item['type'] === 'line_item') {
                $lines += (float) $item['total'];
            }
        }
        $this->assertSame(
            $expected['total'],
            number_format($lines + (float) $order->shipping + (float) $order->tax + (float) $order->shipping_tax, 2, '.', ''),
            "{$at} line totals + shipping + tax + shipping tax = total",
        );
    }

    /**
     * On a store that keeps orders in the order tables and copies them to
     * posts, posts storage reads the copies, which agree with the manifest.
     *
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_posts_storage_reads_the_synced_post_copies(): void
    {
        $woo = $this->connectTo('woo-hpos-sync');
        $this->assertTrue($woo['sync']);
        $this->configureStorage('posts');

        $this->assertCompletedOrdersAndShape('woo-hpos-sync', $woo, 'posts');
        $this->assertOrdersMatch('woo-hpos-sync', $woo['orders'], 'posts');
    }

    /**
     * Without sync, the posts table holds only placeholder rows, which are
     * not orders: posts storage finds none.
     *
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_posts_storage_on_an_unsynced_store_finds_no_orders(): void
    {
        $woo = $this->connectTo('woo-hpos');
        $this->assertFalse($woo['sync']);
        $this->assertGreaterThan(0, $woo['placeholder_posts']);
        $this->configureStorage('posts');

        $this->assertSame('posts', (new Order)->storage);
        $this->assertSame(0, Order::query()->count());
        $this->assertSame([], $this->ids(Order::completed()->get()->all()));

        foreach ($woo['orders'] as $order) {
            $this->assertNull(Order::query()->find($order['id']), "woo-hpos: order {$order['id']}");
        }
    }

    /**
     * @param  array{orders: list<array<string, mixed>>, storage: string, placeholder_posts: int}  $woo
     */
    private function assertCompletedOrdersAndShape(string $label, array $woo, string $storage): void
    {
        $completed = [];
        $all = [];
        foreach ($woo['orders'] as $order) {
            $all[] = $order['id'];
            if ($order['status'] === 'completed') {
                $completed[] = $order['id'];
            }
        }
        $this->assertNotSame([], $completed, "{$label}: the manifest has completed orders");

        $orders = Order::completed()->get();

        $this->assertSame($this->sorted($completed), $this->sorted($this->ids($orders->all())), "{$label}: completed orders");

        foreach ($orders as $order) {
            $this->assertInstanceOf(Order::class, $order);
            $this->assertSame($storage, $order->storage, "{$label}: storage");
            $this->assertSame('completed', $order->status);
        }

        $this->assertSame($this->sorted($all), $this->sorted($this->ids(Order::all()->all())), "{$label}: every order");
        $this->assertSame(count($all), Order::query()->count(), "{$label}: order count");
    }

    /**
     * No placeholder post is ever read as an order. WooCommerce gives a
     * placeholder post the ID of the order it reserves, so the IDs match;
     * the rows read must still be the orders themselves, never the posts.
     *
     * @param  array{orders: list<array<string, mixed>>, placeholder_posts: int}  $woo
     */
    private function assertNoPlaceholders(string $label, array $woo): void
    {
        $placeholders = Post::query()->where('post_type', 'shop_order_placehold')->pluck('ID')->map(static fn ($id): int => (int) $id)->all();

        $this->assertCount($woo['placeholder_posts'], $placeholders, "{$label}: placeholder posts");

        $orders = Order::all();
        $this->assertCount(count($woo['orders']), $orders, "{$label}: only the orders");

        foreach ($orders as $order) {
            $this->assertNotSame('shop_order_placehold', $order->getAttributes()['post_type'] ?? null, "{$label}: order {$order->getKey()}");
            $this->assertNotSame('shop_order_placehold', $order->getAttributes()['type'] ?? null, "{$label}: order {$order->getKey()}");
        }

        foreach ($placeholders as $id) {
            // A placeholder reserves its order's ID: find() returns that order,
            // read from the order table.
            $found = Order::query()->find($id);

            $this->assertNotNull($found, "{$label}: placeholder {$id}");
            $this->assertContains($id, array_column($woo['orders'], 'id'), "{$label}: placeholder {$id}");
            $this->assertSame('hpos', $found->storage, "{$label}: placeholder {$id}");
            $this->assertSame('shop_order', $found->getAttributes()['type'] ?? null, "{$label}: placeholder {$id}");
        }
    }

    /**
     * @param  list<array<string, mixed>>  $expected
     * @param  list<Order>|null  $loaded
     */
    private function assertOrdersMatch(string $label, array $expected, string $storage, ?array $loaded = null): void
    {
        $byId = [];
        foreach ($loaded ?? Order::all()->all() as $order) {
            $byId[(int) $order->getKey()] = $order;
        }

        $this->assertSame($this->sorted(array_column($expected, 'id')), $this->sorted(array_keys($byId)), "{$label}: order IDs");

        foreach ($expected as $order) {
            $model = $byId[$order['id']];
            $at = "{$label}: order {$order['id']}";

            $this->assertSame($storage, $model->storage, "{$at} storage");
            $this->assertSame($order['status'], $model->status, "{$at} status");
            $this->assertSame($order['currency'], $model->currency, "{$at} currency");
            $this->assertSame($order['total'], $model->total, "{$at} total");
            $this->assertSame($order['shipping_total'], $model->shipping, "{$at} shipping total");
            $this->assertSame($order['discount_total'], $model->discount_total, "{$at} discount total");
            $this->assertSame($order['cart_tax'], $model->tax, "{$at} tax (cart tax)");
            $this->assertSame($order['shipping_tax'], $model->shipping_tax, "{$at} shipping tax");
            // The manifest records a guest order's customer as 0.
            $this->assertSame($order['customer_id'] === 0 ? null : $order['customer_id'], $model->customer_id, "{$at} customer");
            $this->assertSame($order['billing_email'], $model->billing_email, "{$at} billing email");
            $this->assertSame($order['date_created'], $this->utc($model->date_created), "{$at} date created");
            $this->assertSame($order['date_paid'], $this->utc($model->date_paid), "{$at} date paid");
            $this->assertSame($order['date_completed'], $this->utc($model->date_completed), "{$at} date completed");
        }
    }

    /**
     * A date as "Y-m-d H:i:s", checked to be in UTC (the fixtures' site
     * time is UTC, so it equals the manifest's site-time value).
     */
    private function utc(?\DateTimeInterface $date): ?string
    {
        if ($date === null) {
            return null;
        }

        $this->assertSame(0, $date->getOffset());

        return $date->format('Y-m-d H:i:s');
    }

    private function configureStorage(string $storage): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['woocommerce' => ['order_storage' => $storage]]]));
        OrderStorage::flush();
    }

    /**
     * @return array{orders: list<array<string, mixed>>, storage: string, sync: bool, placeholder_posts: int, customers: array<string, array{id: int}>}
     */
    private function connectTo(string $label): array
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $woo = $fixture->manifest()['woocommerce'];
        $this->assertIsArray($woo);
        $this->assertIsArray($woo['orders']);
        $this->assertNotSame([], $woo['orders'], "{$label}: the manifest has orders");

        /** @var array{orders: list<array<string, mixed>>, storage: string, sync: bool, placeholder_posts: int, customers: array<string, array{id: int}>} $woo */
        return $woo;
    }

    /**
     * @return array<string, array{string}>
     */
    private static function labelsStoredIn(string $storage): array
    {
        $cases = [];

        foreach (ProfileFixturesTest::wooLabels() as $label => $case) {
            $file = dirname(__DIR__, 2).'/fixtures/wp/'.$label.'/manifest.json';
            $manifest = json_decode((string) file_get_contents($file), true);

            if (is_array($manifest) && ($manifest['woocommerce']['storage'] ?? null) === $storage) {
                $cases[$label] = $case;
            }
        }

        return $cases;
    }

    /**
     * @param  list<Order>  $orders
     * @return list<int>
     */
    private function ids(array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            $ids[] = (int) $order->getKey();
        }

        return $ids;
    }

    /**
     * @param  list<mixed>  $values
     * @return list<mixed>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
