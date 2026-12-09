<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\WooCommerce;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;
use Stallyons\PressBridge\Tests\Integration\ProfileFixturesTest;
use Stallyons\PressBridge\WooCommerce\Model\Coupon;
use Stallyons\PressBridge\WooCommerce\Model\Customer;
use Stallyons\PressBridge\WooCommerce\Model\Item;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

/**
 * Order items, coupons, addresses and customers read from the WooCommerce
 * fixtures, checked against what WooCommerce itself reported (manifest
 * woocommerce.orders, customers and coupons). Order and product IDs differ
 * between profiles, so every expectation comes from the manifest.
 *
 * @phpstan-type ManifestItem array{id: int, name: string, type: string, product_id?: int, variation_id?: int, quantity?: int, total?: string, discount?: string}
 * @phpstan-type ManifestOrder array{id: int, customer_id: int, billing_email: string|null, total: string, shipping_total: string, discount_total: string, cart_tax: string, shipping_tax: string, total_tax: string, coupons: list<string>, items: list<ManifestItem>}
 * @phpstan-type Manifest array{storage: string, orders: list<ManifestOrder>, customers: array{customer1: array{id: int, email: string, billing_city: string, shipping_city: string}}, coupons: array<string, array{id: int, amount: string, discount_type: string, usage_count: int}>, products: array<string, array{id: int, type: string}>}
 */
class OrderDetailsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        OrderStorage::reset();
    }

    protected function tearDown(): void
    {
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
     * Every order's items, coupons, billing address and totals, eager
     * loaded with no lazy load afterwards.
     *
     * @group TC-106
     *
     * @dataProvider labels
     */
    #[Group('TC-106')]
    #[DataProvider('labels')]
    public function test_every_orders_details_match_the_manifest(string $label): void
    {
        $woo = $this->connectTo($label);
        $customer = $woo['customers']['customer1'];

        $orders = Order::query()->withDetails()->with(['items', 'coupons'])->get()->keyBy(static fn (Order $order): int => (int) $order->getKey());
        Model::preventLazyLoading();

        $this->assertSame($this->sorted(array_column($woo['orders'], 'id')), $this->sorted($orders->keys()->all()), "{$label}: order IDs");

        foreach ($woo['orders'] as $expected) {
            $order = $orders[$expected['id']];
            $this->assertInstanceOf(Order::class, $order);
            $at = "{$label}: order {$expected['id']}";

            $this->assertSame($woo['storage'], $order->storage, "{$at} storage");
            $this->assertSame($expected['total'], $order->total, "{$at} total");
            $this->assertSame($expected['shipping_total'], $order->shipping, "{$at} shipping");
            $this->assertSame($expected['discount_total'], $order->discount_total, "{$at} discount total");
            $this->assertSame($expected['billing_email'], $order->billing_email, "{$at} billing email");
            $this->assertSame($expected['billing_email'], $order->billing_address->email, "{$at} billing address email");

            if ($expected['customer_id'] === $customer['id']) {
                $this->assertSame($customer['billing_city'], $order->billing_address->city, "{$at} billing city");
                $this->assertSame($customer['shipping_city'], $order->shipping_address->city, "{$at} shipping city");
            } else {
                // The manifest records no address for a guest; the order still has one.
                $this->assertIsString($order->billing_address->city, "{$at} guest billing city");
            }

            $this->assertSame($expected['coupons'], $order->coupons->map(static fn (Item $item): ?string => $item->name)->all(), "{$at} coupons");
            // The manifest records line, shipping, fee and coupon items; the
            // taxed order also has one tax item (the rate's line).
            $recorded = $order->items->filter(static fn (Item $item): bool => $item->type !== 'tax');
            $taxItems = $order->items->filter(static fn (Item $item): bool => $item->type === 'tax');
            $this->assertCount($expected['total_tax'] === '0.00' ? 0 : 1, $taxItems, "{$at} tax items");
            $this->assertItemsMatch($at, $expected['items'], $recorded->values()->all());
            $this->assertIsArray($order->toArray(), "{$at} toArray");
        }
    }

    /**
     * The first customer's orders, lazily, eagerly and through existence
     * queries.
     *
     * @group TC-107
     *
     * @dataProvider labels
     */
    #[Group('TC-107')]
    #[DataProvider('labels')]
    public function test_a_customers_orders_match_the_manifest(string $label): void
    {
        $woo = $this->connectTo($label);
        $expected = $woo['customers']['customer1'];
        $id = $expected['id'];

        $mine = [];
        foreach ($woo['orders'] as $order) {
            if ($order['customer_id'] === $id) {
                $mine[] = $order['id'];
            }
        }
        // Three untaxed orders and the taxed one.
        $this->assertCount(4, $mine, "{$label}: the manifest customer's orders");

        $customer = Customer::query()->find($id);
        $this->assertInstanceOf(Customer::class, $customer);
        $this->assertSame($this->sorted($mine), $this->sorted($this->keys($customer->orders->modelKeys())), "{$label}: orders");
        $this->assertContainsOnlyInstancesOf(Order::class, $customer->orders);
        $this->assertSame($expected['email'], $customer->user_email, "{$label}: email");
        $this->assertSame($expected['billing_city'], $customer->billing_address->city, "{$label}: billing city");
        $this->assertSame($expected['shipping_city'], $customer->shipping_address->city, "{$label}: shipping city");

        $this->assertContains($id, $this->keys(Customer::has('orders')->get()->modelKeys()), "{$label}: has orders");
        $this->assertNotContains($id, $this->keys(Customer::doesntHave('orders')->get()->modelKeys()), "{$label}: doesn't have orders");

        $counted = Customer::query()->withCount('orders')->findOrFail($id);
        $this->assertSame(4, (int) $counted->getAttribute('orders_count'), "{$label}: orders_count");
        $this->assertSame(4, $counted->order_count, "{$label}: order_count");

        // Eager loading over every user: each gets exactly their orders.
        $users = Customer::query()->with('orders')->get();
        Model::preventLazyLoading();

        foreach ($users as $user) {
            $keys = $this->sorted($this->keys($user->orders->modelKeys()));
            $this->assertSame((int) $user->getKey() === $id ? $this->sorted($mine) : [], $keys, "{$label}: user {$user->getKey()} orders");

            foreach ($user->orders as $order) {
                $this->assertArrayNotHasKey(HasManyByMeta::KEY_ALIAS, $order->getAttributes());
            }
        }

        Model::preventLazyLoading(false);
        $order = Order::query()->findOrFail($mine[0]);
        $this->assertInstanceOf(Customer::class, $order->customer, "{$label}: an order's customer");
        $this->assertSame($id, (int) $order->customer->getKey());
    }

    /**
     * corcel/woocommerce #34: has() and doesntHave() on a product's items.
     *
     * @group TC-106
     *
     * @dataProvider labels
     */
    #[Group('TC-106')]
    #[DataProvider('labels')]
    public function test_products_with_and_without_sales(string $label): void
    {
        $woo = $this->connectTo($label);

        $sold = [];
        $soldVariations = [];
        foreach ($woo['orders'] as $order) {
            foreach ($order['items'] as $item) {
                if (($item['product_id'] ?? 0) > 0) {
                    $sold[$item['product_id']] = $item['product_id'];
                }
                if (($item['variation_id'] ?? 0) > 0) {
                    $soldVariations[$item['variation_id']] = $item['variation_id'];
                }
            }
        }
        $this->assertNotSame([], $sold, "{$label}: the manifest sold products");

        $unsold = $woo['products']['PB-EXTERNAL']['id'];
        $this->assertNotContains($unsold, $sold);

        $withSales = $this->keys(Product::has('items')->get()->modelKeys());
        $withoutSales = $this->keys(Product::doesntHave('items')->get()->modelKeys());

        $this->assertSame($this->sorted(array_values($sold)), $this->sorted($withSales), "{$label}: has('items')");
        $this->assertSame([], array_values(array_intersect($withoutSales, $sold)), "{$label}: doesntHave('items') excludes the sold products");
        $this->assertContains($unsold, $withoutSales, "{$label}: doesntHave('items') includes an unsold product");
        $this->assertSame(Product::query()->count(), count($withSales) + count($withoutSales), "{$label}: every product once");

        $this->assertSame($this->sorted(array_values($soldVariations)), $this->sorted($this->keys(ProductVariation::has('items')->get()->modelKeys())), "{$label}: variations with sales");

        $counted = Product::query()->withCount('items')->findOrFail($woo['products']['PB-SIMPLE']['id']);
        $this->assertGreaterThan(0, (int) $counted->getAttribute('items_count'), "{$label}: withCount('items')");
    }

    /**
     * @group TC-106
     *
     * @dataProvider labels
     */
    #[Group('TC-106')]
    #[DataProvider('labels')]
    public function test_the_coupon_matches_the_manifest(string $label): void
    {
        $woo = $this->connectTo($label);
        $expected = $woo['coupons']['pbsave10'];

        $coupon = Coupon::code('PBSAVE10')->first();

        $this->assertInstanceOf(Coupon::class, $coupon, "{$label}: coupon");
        $this->assertSame($expected['id'], (int) $coupon->getKey(), "{$label}: id");
        $this->assertSame('pbsave10', $coupon->code, "{$label}: code");
        $this->assertSame($expected['amount'], $coupon->amount, "{$label}: amount");
        $this->assertSame($expected['discount_type'], $coupon->discount_type, "{$label}: discount type");
        $this->assertSame($expected['usage_count'], $coupon->usage_count, "{$label}: usage count");
    }

    /**
     * @param  list<ManifestItem>  $expected
     * @param  array<int, Item>  $items
     */
    private function assertItemsMatch(string $at, array $expected, array $items): void
    {
        $this->assertSame(array_column($expected, 'id'), array_map(static fn (Item $item): int => (int) $item->getKey(), $items), "{$at} item IDs");

        foreach (array_values($items) as $i => $item) {
            $want = $expected[$i];
            $where = "{$at} item {$want['id']}";

            $this->assertSame($want['name'], $item->name, "{$where} name");
            $this->assertSame($want['type'], $item->type, "{$where} type");
            // The manifest records "no product" as 0.
            $this->assertSame(($want['product_id'] ?? 0) === 0 ? null : $want['product_id'], $item->product_id, "{$where} product");
            $this->assertSame(($want['variation_id'] ?? 0) === 0 ? null : $want['variation_id'], $item->variation_id, "{$where} variation");
            $this->assertSame($want['total'] ?? null, $item->total, "{$where} total");
            $this->assertSame($want['discount'] ?? null, $item->discount, "{$where} discount");

            if (isset($want['quantity'])) {
                $this->assertSame((string) $want['quantity'], $item->quantity, "{$where} quantity");
            }
        }
    }

    /**
     * @return Manifest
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

        /** @var Manifest $woo */
        return $woo;
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<int>
     */
    private function keys(array $keys): array
    {
        return array_values(array_map(static fn ($key): int => is_numeric($key) ? (int) $key : 0, $keys));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<mixed>
     */
    private function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
    }
}
