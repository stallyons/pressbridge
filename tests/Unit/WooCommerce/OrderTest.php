<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Carbon\CarbonInterface;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Builder\OrderBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Meta\OrderMeta;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Support\Payment;

class OrderTest extends TestCase
{
    private Capsule $capsule;

    /** Unix time of 2026-01-01 11:24:00 UTC. */
    private const PAID_AT = 1767266640;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        self::createSchema($this->db()->getPdo());
    }

    protected function tearDown(): void
    {
        Eloquent::preventLazyLoading(false);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private static function createSchema(PDO $pdo, string $prefix = 'wp_'): void
    {
        WordPressSchema::create($pdo, $prefix);
        OrderStorageTest::createOrderTables($pdo, $prefix);
    }

    private function db(string $name = 'wordpress'): Connection
    {
        return $this->capsule->getConnection($name);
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

    /**
     * Makes the site keep its orders in the given storage, the way
     * WooCommerce's option says it.
     */
    private function useStore(string $storage, string $connection = 'wordpress', string $prefix = 'wp_'): void
    {
        $this->setOption('woocommerce_custom_orders_table_enabled', $storage === 'hpos' ? 'yes' : 'no', $connection, $prefix);
    }

    private function setOption(string $name, string $value, string $connection = 'wordpress', string $prefix = 'wp_'): void
    {
        $pdo = $this->db($connection)->getPdo();
        $statement = $pdo->prepare("INSERT OR REPLACE INTO {$prefix}options (option_name, option_value) VALUES (?, ?)");
        $statement->execute([$name, $value]);
        OrderStorage::flush();
    }

    /**
     * An order in the given storage. Fields use the public names; each
     * store writes them where it keeps them, the way the store dumps show.
     *
     * @param  array<string, string|int|null>  $fields
     * @param  array<string, string>  $meta  extra meta rows
     */
    private function order(string $storage, int $id, array $fields = [], array $meta = [], string $connection = 'wordpress', string $prefix = 'wp_', string $type = 'shop_order'): void
    {
        $pdo = $this->db($connection)->getPdo();
        $fields += [
            'status' => 'wc-completed',
            'date_created' => '2026-01-01 11:20:00',
        ];

        if ($storage === 'hpos') {
            $columns = [
                'id' => $id,
                'type' => $type,
                'status' => $fields['status'],
                'currency' => $fields['currency'] ?? null,
                'total_amount' => $fields['total'] ?? null,
                'tax_amount' => $fields['tax'] ?? null,
                'customer_id' => $fields['customer_id'] ?? null,
                'billing_email' => $fields['billing_email'] ?? null,
                'date_created_gmt' => $fields['date_created'],
                'parent_order_id' => $fields['parent_id'] ?? 0,
                'payment_method' => $fields['payment_method'] ?? null,
                'payment_method_title' => $fields['payment_method_title'] ?? null,
                'transaction_id' => $fields['transaction_id'] ?? null,
                'customer_note' => $fields['customer_note'] ?? null,
            ];
            $this->insert($pdo, $prefix.'wc_orders', $columns);
            $this->insert($pdo, $prefix.'wc_order_operational_data', [
                'order_id' => $id,
                'shipping_total_amount' => $fields['shipping'] ?? null,
                'shipping_tax_amount' => $fields['shipping_tax'] ?? null,
                'discount_total_amount' => $fields['discount_total'] ?? null,
                'date_paid_gmt' => $fields['date_paid'] ?? null,
                'date_completed_gmt' => $fields['date_completed'] ?? null,
            ]);

            foreach ($meta as $key => $value) {
                $this->insert($pdo, $prefix.'wc_orders_meta', ['order_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
            }

            return;
        }

        $this->insert($pdo, $prefix.'posts', [
            'ID' => $id,
            'post_type' => $type,
            'post_status' => $fields['status'],
            'post_date_gmt' => $fields['date_created'],
            'post_parent' => $fields['parent_id'] ?? 0,
            'post_excerpt' => $fields['customer_note'] ?? '',
        ]);

        $keys = [
            'currency' => '_order_currency',
            'total' => '_order_total',
            'tax' => '_order_tax',
            'shipping' => '_order_shipping',
            'shipping_tax' => '_order_shipping_tax',
            'discount_total' => '_cart_discount',
            'customer_id' => '_customer_user',
            'billing_email' => '_billing_email',
            'payment_method' => '_payment_method',
            'payment_method_title' => '_payment_method_title',
            'transaction_id' => '_transaction_id',
            'date_paid' => '_date_paid',
            'date_completed' => '_date_completed',
        ];

        foreach ($keys as $field => $key) {
            if (isset($fields[$field])) {
                $meta = [$key => (string) $fields[$field]] + $meta;
            }
        }

        foreach ($meta as $key => $value) {
            $this->insert($pdo, $prefix.'postmeta', ['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insert(PDO $pdo, string $table, array $row): void
    {
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$marks})")->execute(array_values($row));
    }

    /**
     * The first order of the store dumps (order 59), as each store keeps
     * it: the order tables hold 8-decimal amounts and UTC dates, posts
     * hold short amounts and Unix timestamps.
     */
    private function sampleOrder(string $storage, int $id = 59): void
    {
        $hpos = $storage === 'hpos';

        $this->order($storage, $id, [
            'status' => 'wc-completed',
            'currency' => 'USD',
            'total' => $hpos ? '57.00000000' : '57.00',
            'tax' => $hpos ? '0.00000000' : '0',
            'shipping' => $hpos ? '5.00000000' : '5',
            'shipping_tax' => $hpos ? '0.00000000' : '0',
            'discount_total' => $hpos ? '5.50000000' : '5.5',
            'customer_id' => 16,
            'billing_email' => 'customer@example.test',
            'payment_method' => 'bacs',
            'payment_method_title' => 'Direct bank transfer',
            'transaction_id' => $hpos ? '' : null,
            'date_created' => '2026-01-01 11:20:00',
            'date_paid' => $hpos ? '2026-01-01 11:24:00' : (string) self::PAID_AT,
            'date_completed' => $hpos ? '2026-01-01 11:30:00' : (string) (self::PAID_AT + 360),
            'customer_note' => 'PB customer note on the first order.',
        ]);
    }

    /**
     * Rows that are not orders: a refund in the store's table, and the
     * placeholder posts the order tables leave in posts.
     */
    private function notOrders(string $storage): void
    {
        $this->order($storage, 900, ['status' => 'wc-completed', 'customer_id' => 16], [], 'wordpress', 'wp_', 'shop_order_refund');
        $this->order('posts', 901, ['status' => 'wc-completed', 'customer_id' => 16], [], 'wordpress', 'wp_', 'shop_order_placehold');
        $this->order('posts', 902, ['status' => 'wc-completed', 'customer_id' => 16], [], 'wordpress', 'wp_', 'shop_order_refund');
    }

    private function queries(callable $callback, string $connection = 'wordpress'): int
    {
        $count = 0;
        $this->db($connection)->listen(function () use (&$count): void {
            $count++;
        });
        $callback();

        return $count;
    }

    private function find(int $id): Order
    {
        $order = Order::query()->find($id);
        $this->assertInstanceOf(Order::class, $order);

        return $order;
    }

    // Accessors

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_each_accessor_reads_the_same_on_both_stores(string $storage): void
    {
        $this->useStore($storage);
        $this->sampleOrder($storage);

        $order = $this->find(59);

        $this->assertSame($storage, $order->storage);
        $this->assertSame(59, $order->getKey());
        $this->assertSame('completed', $order->status);
        $this->assertSame('USD', $order->currency);
        $this->assertSame('57.00', $order->total);
        $this->assertSame('0.00', $order->tax);
        $this->assertSame('5.00', $order->shipping);
        $this->assertSame('0.00', $order->shipping_tax);
        $this->assertSame('5.50', $order->discount_total);
        $this->assertSame(16, $order->customer_id);
        $this->assertSame('customer@example.test', $order->billing_email);
        $this->assertNull($order->parent_id);
        $this->assertSame('PB customer note on the first order.', $order->customer_note);

        $this->assertDate('2026-01-01 11:20:00', $order->date_created);
        $this->assertDate('2026-01-01 11:24:00', $order->date_paid);
        $this->assertDate('2026-01-01 11:30:00', $order->date_completed);

        $this->assertInstanceOf(Payment::class, $order->payment);
        $this->assertSame('bacs', $order->payment->method);
        $this->assertSame('Direct bank transfer', $order->payment->method_title);
        $this->assertNull($order->payment->transaction_id);
        $this->assertSame(['method' => 'bacs', 'method_title' => 'Direct bank transfer', 'transaction_id' => null], $order->payment->toArray());
        $this->assertSame('{"method":"bacs","method_title":"Direct bank transfer","transaction_id":null}', $order->payment->toJson());
    }

    private function assertDate(string $expectedUtc, mixed $date): void
    {
        $this->assertInstanceOf(CarbonInterface::class, $date);
        $this->assertSame('UTC', $date->getTimezone()->getName());
        $this->assertSame($expectedUtc, $date->format('Y-m-d H:i:s'));
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_a_parent_and_a_transaction_id_are_read(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 70, ['parent_id' => 59, 'transaction_id' => 'tx-1', 'payment_method' => 'stripe']);

        $order = $this->find(70);

        $this->assertSame(59, $order->parent_id);
        $this->assertSame('tx-1', $order->payment->transaction_id);
        $this->assertSame('stripe', $order->payment->method);
        $this->assertNull($order->payment->method_title);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_missing_fields_are_null(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 71, ['customer_note' => '']);

        $order = $this->find(71);

        $this->assertNull($order->currency);
        $this->assertNull($order->total);
        $this->assertNull($order->tax);
        $this->assertNull($order->shipping);
        $this->assertNull($order->shipping_tax);
        $this->assertNull($order->discount_total);
        $this->assertNull($order->customer_id);
        $this->assertNull($order->billing_email);
        $this->assertNull($order->customer_note);
        $this->assertNull($order->date_paid);
        $this->assertNull($order->date_completed);
        $this->assertNull($order->payment->method);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_to_array_appends_corcels_fields(string $storage): void
    {
        $this->useStore($storage);
        $this->sampleOrder($storage);

        $array = $this->find(59)->toArray();

        foreach (['currency', 'total', 'shipping', 'tax', 'shipping_tax', 'status', 'date_completed', 'date_paid', 'payment'] as $key) {
            $this->assertArrayHasKey($key, $array);
        }

        $this->assertSame('57.00', $array['total']);
        $this->assertSame('completed', $array['status']);
        $this->assertSame(['method' => 'bacs', 'method_title' => 'Direct bank transfer', 'transaction_id' => null], $array['payment']);
    }

    // Money

    /**
     * @return array<string, array{string, int, string|null}>
     */
    public static function amounts(): array
    {
        return [
            'eight decimals' => ['57.00000000', 2, '57.00'],
            'whole' => ['5', 2, '5.00'],
            'one decimal' => ['5.5', 2, '5.50'],
            'empty' => ['', 2, null],
            'not a number' => ['abc', 2, null],
            'padded' => [' 12.3 ', 2, '12.30'],
            'half rounds up' => ['1.005', 2, '1.01'],
            'half rounds up where a float would not' => ['2.675', 2, '2.68'],
            'below half rounds down' => ['1.00499999', 2, '1.00'],
            'carry into the whole part' => ['9.995', 2, '10.00'],
            'carry into a new digit' => ['99.999', 2, '100.00'],
            'negative half rounds away from zero' => ['-1.005', 2, '-1.01'],
            'negative zero' => ['-0.001', 2, '0.00'],
            'leading zeros' => ['007.5', 2, '7.50'],
            'no whole part' => ['.5', 2, '0.50'],
            'trailing point' => ['5.', 2, '5.00'],
            'large' => ['123456789012345678.995', 2, '123456789012345679.00'],
            'exponent is not a stored amount' => ['1e3', 2, null],
            'two points' => ['1.2.3', 2, null],
            'only a point' => ['.', 2, null],
            'only a sign' => ['-', 2, null],
            'zero decimals' => ['57.00', 0, '57'],
            'zero decimals rounds half up' => ['5.5', 0, '6'],
            'zero decimals below half' => ['5.49', 0, '5'],
            'three decimals' => ['5.5', 3, '5.500'],
            'three decimals rounds' => ['1.0005', 3, '1.001'],
        ];
    }

    /**
     * @group TC-104
     *
     * @dataProvider amounts
     */
    #[Group('TC-104')]
    #[DataProvider('amounts')]
    public function test_money_is_normalised_to_the_price_decimals(string $stored, int $decimals, ?string $expected): void
    {
        $this->useStore('posts');
        $this->setOption('woocommerce_price_num_decimals', (string) $decimals);
        $this->order('posts', 72, ['total' => $stored, 'tax' => $stored, 'shipping' => $stored, 'shipping_tax' => $stored, 'discount_total' => $stored]);

        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $order = $this->find(72);
            $values = [$order->total, $order->tax, $order->shipping, $order->shipping_tax, $order->discount_total];
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame([$expected, $expected, $expected, $expected, $expected], $values);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function storedAmounts(): array
    {
        return [
            'eight decimals' => ['57.00000000', 2, '57.00'],
            'fraction' => ['5.50000000', 2, '5.50'],
            'zero decimals' => ['5.50000000', 0, '6'],
            'three decimals' => ['1.23450000', 3, '1.235'],
        ];
    }

    /**
     * @group TC-103
     *
     * @dataProvider storedAmounts
     */
    #[Group('TC-103')]
    #[DataProvider('storedAmounts')]
    public function test_order_table_amounts_are_normalised_too(string $stored, int $decimals, string $expected): void
    {
        $this->useStore('hpos');
        $this->setOption('woocommerce_price_num_decimals', (string) $decimals);
        $this->order('hpos', 73, ['total' => $stored, 'shipping' => $stored, 'discount_total' => $stored]);

        $order = $this->find(73);

        $this->assertSame($expected, $order->total);
        $this->assertSame($expected, $order->shipping);
        $this->assertSame($expected, $order->discount_total);
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_raw_amount_stays_reachable_through_get_meta(): void
    {
        $this->useStore('posts');
        $this->order('posts', 74, ['total' => '57.00000000']);

        $this->assertSame('57.00000000', $this->find(74)->getMeta('_order_total'));
    }

    // Dates

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_unix_date_meta_beats_the_older_string_meta(): void
    {
        $this->useStore('posts');
        $this->order('posts', 75, ['date_paid' => (string) self::PAID_AT, 'date_completed' => (string) (self::PAID_AT + 60)], [
            '_paid_date' => '2020-05-05 00:00:00',
            '_completed_date' => '2020-05-05 00:00:00',
        ]);

        $order = $this->find(75);

        $this->assertDate('2026-01-01 11:24:00', $order->date_paid);
        $this->assertDate('2026-01-01 11:25:00', $order->date_completed);
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_string_date_meta_is_read_when_the_unix_one_is_missing_or_empty(): void
    {
        $this->useStore('posts');
        $this->order('posts', 76, [], ['_date_paid' => '', '_paid_date' => '2026-01-01 11:24:00', '_completed_date' => '2026-01-02 08:00:00']);

        $order = $this->find(76);

        $this->assertDate('2026-01-01 11:24:00', $order->date_paid);
        $this->assertDate('2026-01-02 08:00:00', $order->date_completed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function outOfRangeTimestamps(): array
    {
        return [
            'past the integer range' => ['99999999999999999999'],
            'the largest integer' => [(string) PHP_INT_MAX],
            'sixteen digits' => ['9999999999999999'],
            'after the year 9999' => ['253402300800'],
        ];
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_last_second_of_the_year_9999_is_still_a_date(): void
    {
        $this->useStore('posts');
        $this->order('posts', 81, [], ['_date_paid' => '253402300799']);

        $this->assertDate('9999-12-31 23:59:59', $this->find(81)->date_paid);
    }

    /**
     * @group TC-104
     *
     * @dataProvider outOfRangeTimestamps
     */
    #[Group('TC-104')]
    #[DataProvider('outOfRangeTimestamps')]
    public function test_an_out_of_range_unix_date_is_null(string $timestamp): void
    {
        $this->useStore('posts');
        $this->order('posts', 79, [], ['_date_paid' => $timestamp, '_date_completed' => $timestamp]);

        $order = $this->find(79);

        $this->assertNull($order->date_paid);
        $this->assertNull($order->date_completed);
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_string_date_meta_is_read_when_the_unix_one_is_out_of_range(): void
    {
        $this->useStore('posts');
        $this->order('posts', 80, [], ['_date_paid' => '99999999999999999999', '_paid_date' => '2026-01-01 11:24:00']);

        $this->assertDate('2026-01-01 11:24:00', $this->find(80)->date_paid);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function siteTimezones(): array
    {
        return [
            'named zone' => ['timezone_string', 'Asia/Karachi'],
            'fractional offset' => ['gmt_offset', '5.5'],
        ];
    }

    /**
     * @group TC-104
     *
     * @dataProvider siteTimezones
     */
    #[Group('TC-104')]
    #[DataProvider('siteTimezones')]
    public function test_string_dates_are_site_time_converted_to_utc(string $option, string $value): void
    {
        $this->useStore('posts');
        $this->setOption($option, $value);
        // 16:24 in Karachi (+05:00) and 16:54 at +05:30 are both 11:24 UTC.
        $local = $option === 'timezone_string' ? '2026-01-01 16:24:00' : '2026-01-01 16:54:00';
        $this->order('posts', 77, ['date_paid' => (string) self::PAID_AT], ['_completed_date' => $local]);

        $order = $this->find(77);

        $this->assertDate('2026-01-01 11:24:00', $order->date_completed);
        // Unix timestamps and the GMT column are UTC whatever the site's zone.
        $this->assertDate('2026-01-01 11:24:00', $order->date_paid);
        $this->assertDate('2026-01-01 11:20:00', $order->date_created);
    }

    /**
     * @group TC-103
     */
    #[Group('TC-103')]
    public function test_order_table_dates_are_utc_whatever_the_site_timezone(): void
    {
        $this->useStore('hpos');
        $this->setOption('timezone_string', 'Asia/Karachi');
        $this->sampleOrder('hpos');

        $order = $this->find(59);

        $this->assertDate('2026-01-01 11:20:00', $order->date_created);
        $this->assertDate('2026-01-01 11:24:00', $order->date_paid);
        $this->assertDate('2026-01-01 11:30:00', $order->date_completed);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_the_zero_date_and_a_malformed_date_are_null(string $storage): void
    {
        $this->useStore($storage);
        $zero = '0000-00-00 00:00:00';
        $this->order($storage, 78, ['date_created' => $zero] + ($storage === 'hpos' ? ['date_paid' => $zero, 'date_completed' => 'garbage'] : []), $storage === 'posts' ? [
            '_paid_date' => $zero,
            '_date_completed' => 'garbage',
            '_completed_date' => 'garbage',
        ] : []);

        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            $order = $this->find(78);
            $dates = [$order->date_created, $order->date_paid, $order->date_completed];
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame([null, null, null], $dates);
    }

    // Status and scopes

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_the_status_is_read_without_its_prefix(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 80, ['status' => 'wc-on-hold']);
        $this->order($storage, 81, ['status' => 'trash']);

        $this->assertSame('on-hold', $this->find(80)->status);
        $this->assertSame('trash', $this->find(81)->status);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function scopes(): array
    {
        $rows = [];

        foreach (self::stores() as $name => [$storage]) {
            foreach ([
                'cancelled' => 'wc-cancelled',
                'completed' => 'wc-completed',
                'failed' => 'wc-failed',
                'onHold' => 'wc-on-hold',
                'pending' => 'wc-pending',
                'processing' => 'wc-processing',
                'refunded' => 'wc-refunded',
            ] as $scope => $status) {
                $rows[$name.' '.$scope] = [$storage, $scope, $status];
            }
        }

        return $rows;
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider scopes
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('scopes')]
    public function test_each_status_scope_keeps_only_its_orders(string $storage, string $scope, string $status): void
    {
        $this->useStore($storage);
        $id = 100;

        foreach (['wc-cancelled', 'wc-completed', 'wc-failed', 'wc-on-hold', 'wc-pending', 'wc-processing', 'wc-refunded'] as $each) {
            $this->order($storage, $id++, ['status' => $each]);
        }

        $this->notOrders($storage);

        $orders = Order::query()->{$scope}()->get();
        $this->assertCount(1, $orders);
        $this->assertSame(substr($status, 3), $orders->first()?->status);

        // The same scope called statically.
        $this->assertSame(1, Order::{$scope}()->count());
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_status_takes_a_name_with_or_without_the_prefix_or_a_list(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 110, ['status' => 'wc-completed']);
        $this->order($storage, 111, ['status' => 'wc-processing']);
        $this->order($storage, 112, ['status' => 'wc-shipped']);
        $this->order($storage, 113, ['status' => 'trash']);

        $this->assertSame([110], Order::query()->status('completed')->get()->modelKeys());
        $this->assertSame([110], Order::query()->status('wc-completed')->get()->modelKeys());
        $this->assertSame([110, 111], Order::query()->status(['completed', 'wc-processing'])->orderBy(Order::query()->getModel()->getQualifiedKeyName())->get()->modelKeys());
        $this->assertSame([112], Order::query()->status('shipped')->get()->modelKeys());
        $this->assertSame([113], Order::query()->status('trash')->get()->modelKeys());
        $this->assertSame([], Order::query()->status([])->get()->modelKeys());
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_status_casts_each_name_to_text(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 114, ['status' => '1']);
        $this->order($storage, 115, ['status' => 'wc-completed']);

        $this->assertSame([114], Order::query()->status([1])->get()->modelKeys());
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_customer_keeps_the_customers_orders(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 120, ['customer_id' => 16]);
        $this->order($storage, 121, ['customer_id' => 17]);
        $this->order($storage, 122, ['customer_id' => 16, 'status' => 'wc-processing']);
        $this->notOrders($storage);

        $this->assertSame([120, 122], Order::query()->customer(16)->oldest()->get()->modelKeys());
        $this->assertSame([122], Order::query()->customer(16)->processing()->get()->modelKeys());
        $this->assertSame([], Order::query()->customer(99)->get()->modelKeys());
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_latest_and_oldest_order_by_the_creation_date(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 130, ['date_created' => '2026-02-01 00:00:00']);
        $this->order($storage, 131, ['date_created' => '2026-01-01 00:00:00']);
        $this->order($storage, 132, ['date_created' => '2026-03-01 00:00:00']);

        $this->assertSame([132, 130, 131], Order::query()->latest()->get()->modelKeys());
        $this->assertSame([132, 130, 131], Order::query()->latest('date_created')->get()->modelKeys());
        $this->assertSame([131, 130, 132], Order::query()->oldest()->get()->modelKeys());
        $this->assertSame([131, 130, 132], Order::query()->oldest('date_created')->get()->modelKeys());
        $this->assertSame([132, 131, 130], Order::query()->latest(Order::query()->getModel()->getQualifiedKeyName())->get()->modelKeys());
    }

    // Rows that are not orders

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_refunds_and_placeholders_are_never_returned(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 140, ['customer_id' => 16]);
        $this->notOrders($storage);

        $this->assertSame([140], Order::all()->modelKeys());
        $this->assertSame([140], Order::completed()->get()->modelKeys());
        $this->assertSame([140], Order::query()->status('completed')->get()->modelKeys());
        $this->assertSame([140], Order::query()->customer(16)->get()->modelKeys());
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, Order::completed()->count());
        $this->assertNull(Order::query()->find(900));
        $this->assertNull(Order::query()->find(901));
        $this->assertNull(Order::query()->find(902));
        $this->assertSame([140], Order::query()->findMany([140, 900, 901, 902])->modelKeys());
        $this->assertSame(1, Order::completed()->paginate(10)->total());
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_pagination_works_on_both_stores(string $storage): void
    {
        $this->useStore($storage);

        foreach ([150, 151, 152] as $id) {
            $this->order($storage, $id);
        }

        $this->order($storage, 153, ['status' => 'wc-pending']);
        $this->notOrders($storage);

        $page = Order::completed()->oldest()->paginate(2, ['*'], 'page', 2);

        $this->assertSame(3, $page->total());
        $this->assertSame([152], $page->getCollection()->modelKeys());

        $simple = Order::query()->oldest()->simplePaginate(3);
        $this->assertSame([150, 151, 152], $simple->getCollection()->modelKeys());
        $this->assertTrue($simple->hasMorePages());
    }

    // Meta

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_meta_is_read_from_the_stores_meta_table(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 160, [], ['_custom' => 'a:1:{s:1:"k";s:1:"v";}', '_other' => 'plain', '_evil' => 'O:8:"stdClass":0:{}']);

        $order = $this->find(160);

        $this->assertInstanceOf(HasMany::class, $order->meta());
        $this->assertInstanceOf($storage === 'hpos' ? OrderMeta::class : PostMeta::class, $order->meta()->getRelated());
        $this->assertSame(['k' => 'v'], $order->getMeta('_custom'));
        $this->assertSame('plain', $order->getMeta('_other'));
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $order->getMeta('_evil'));
        $this->assertNull($order->getMeta('_missing'));
        $this->assertCount(3, $order->meta);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_there_is_no_magic_meta_fallback(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 161, [], ['_other' => 'plain', 'other' => 'plain']);

        $order = $this->find(161);

        $this->assertNull($order->getAttribute('_other'));
        $this->assertNull($order->getAttribute('other'));
    }

    // Eager loading

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_with_details_lets_to_array_run_no_queries(string $storage): void
    {
        $this->useStore($storage);
        $this->sampleOrder($storage, 59);
        $this->sampleOrder($storage, 60);
        $this->order($storage, 61, ['customer_id' => 0]);

        $orders = Order::query()->withDetails()->get();
        $this->assertCount(3, $orders);

        Eloquent::preventLazyLoading();

        $this->assertSame(0, $this->queries(function () use ($orders): void {
            $array = $orders->toArray();
            $this->assertSame('57.00', $array[0]['total']);

            foreach ($orders as $order) {
                $order->date_created;
                $order->discount_total;
                $order->customer_id;
                $order->billing_email;
                $order->customer_note;
                $order->parent_id;
                $order->storage;
            }
        }));
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_customer_eager_loads_on_both_stores(string $storage): void
    {
        $this->useStore($storage);
        $this->db()->table('users')->insert([['ID' => 16, 'user_login' => 'ann'], ['ID' => 17, 'user_login' => 'bob']]);
        $this->order($storage, 170, ['customer_id' => 16]);
        $this->order($storage, 171, ['customer_id' => 17]);
        $this->order($storage, 172, ['customer_id' => 0]);
        $this->order($storage, 173);

        // with('customer') first: the details still load before it.
        $orders = Order::query()->with('customer')->withDetails()->oldest()->get();

        $this->assertInstanceOf(BelongsTo::class, $orders[0]->customer());
        $this->assertTrue($orders[0]->relationLoaded('customer'));
        $this->assertSame('ann', $orders[0]->customer?->user_login);
        $this->assertSame('bob', $orders[1]->customer?->user_login);
        $this->assertNull($orders[2]->customer);
        $this->assertNull($orders[3]->customer);
        $this->assertInstanceOf(User::class, $orders[0]->customer);
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_a_guest_order_has_no_customer_and_runs_no_query(string $storage): void
    {
        $this->useStore($storage);
        $this->order($storage, 180, ['customer_id' => 0]);
        $this->order($storage, 181);

        foreach ([180, 181] as $id) {
            $order = Order::query()->withDetails()->findOrFail($id);
            Eloquent::preventLazyLoading();

            $this->assertSame(0, $this->queries(function () use ($order): void {
                $this->assertNull($order->customer_id);
                $this->assertNull($order->customer);
            }));

            Eloquent::preventLazyLoading(false);
        }
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider stores
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('stores')]
    public function test_a_customer_loads_lazily(string $storage): void
    {
        $this->useStore($storage);
        $this->db()->table('users')->insert(['ID' => 16, 'user_login' => 'ann']);
        $this->order($storage, 182, ['customer_id' => 16]);

        $this->assertSame('ann', $this->find(182)->customer?->user_login);
    }

    // Store resolution

    public function test_nothing_is_read_when_an_order_is_made(): void
    {
        $this->assertSame(0, $this->queries(function (): void {
            new Order;
            (new Order)->setConnection('wordpress')->setTablePrefix('wp_');
        }));
    }

    public function test_the_store_is_resolved_once_per_instance_and_shared_with_loaded_orders(): void
    {
        $this->useStore('hpos');
        $this->order('hpos', 190);
        $this->order('hpos', 191);

        $orders = Order::query()->get();
        // A change of option is not seen by the orders already loaded.
        $this->useStore('posts');

        $this->assertSame(0, $this->queries(function () use ($orders): void {
            $this->assertSame(['hpos', 'hpos'], $orders->map(fn (Order $order): string => $order->storage)->all());
            $this->assertSame('hpos', $orders[0]->newInstance()->storage);
        }));
    }

    /**
     * Review focus: two connections, one with the order tables and one
     * with posts, each read through its own store.
     *
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_on_reads_each_connections_own_store(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'other');
        self::createSchema($this->db('other')->getPdo());
        $this->useStore('hpos');
        $this->useStore('posts', 'other');
        $this->order('hpos', 200, ['total' => '1.00000000']);
        $this->order('posts', 300, ['total' => '3'], [], 'other');
        // Decoys: rows of the other storage in each database.
        $this->order('posts', 201, ['total' => '9'], []);
        $this->order('hpos', 301, ['total' => '9'], [], 'other');

        $here = Order::query()->get();
        $there = Order::on('other')->get();

        $this->assertSame([200], $here->modelKeys());
        $this->assertSame('hpos', $here[0]->storage);
        $this->assertSame('1.00', $here[0]->total);
        $this->assertSame([300], $there->modelKeys());
        $this->assertSame('posts', $there[0]->storage);
        $this->assertSame('3.00', $there[0]->total);
        $this->assertSame('other', $there[0]->getConnectionName());

        $this->assertSame(1, Order::on('other')->completed()->count());
        $this->assertSame([300], Order::on('other')->withDetails()->get()->modelKeys());

        $order = new Order;
        $this->assertSame('hpos', $order->storage);
        $order->setConnection('other');
        $this->assertSame('posts', $order->storage);
        $this->assertSame('posts', $order->getTable());
        $this->assertSame('ID', $order->getKeyName());
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_a_multisite_prefix_reads_its_own_site(): void
    {
        self::createSchema($this->db()->getPdo(), 'wp_2_');
        $this->useStore('posts');
        $this->useStore('hpos', 'wordpress', 'wp_2_');
        $this->order('posts', 400);
        $this->order('hpos', 500, ['status' => 'wc-completed', 'shipping' => '4.5'], [], 'wordpress', 'wp_2_');
        $this->order('hpos', 501, ['status' => 'wc-completed'], [], 'wordpress', 'wp_2_', 'shop_order_refund');

        $site = (new Order)->setTablePrefix('wp_2_');
        $orders = $site->newQuery()->completed()->get();

        $this->assertSame([500], $orders->modelKeys());
        $this->assertSame('hpos', $orders[0]->storage);
        // The operational data row comes from the site's own table.
        $this->assertSame('4.50', $orders[0]->shipping);
        $this->assertSame('posts', (new Order)->storage);
        $this->assertSame([400], Order::completed()->get()->modelKeys());

        $order = new Order;
        $this->assertSame('posts', $order->storage);
        $order->setTablePrefix('wp_2_');
        $this->assertSame('hpos', $order->storage);
        $this->assertSame('wc_orders', $order->getTable());
    }

    public function test_the_store_is_not_serialized(): void
    {
        $this->useStore('hpos');
        $this->order('hpos', 210, ['total' => '2']);
        $order = $this->find(210);
        $this->assertSame('hpos', $order->storage);

        $serialized = serialize($order);
        $this->assertStringNotContainsString('HposStore', $serialized);

        $this->useStore('posts');
        $copy = unserialize($serialized);
        $this->assertInstanceOf(Order::class, $copy);
        $this->assertSame('posts', $copy->storage);
    }

    public function test_the_builder_is_an_order_builder(): void
    {
        $this->assertInstanceOf(OrderBuilder::class, Order::query());
        $this->assertInstanceOf(OrderBuilder::class, Order::on('wordpress'));
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_use_storage_overrides_the_option_for_orders(): void
    {
        $this->useStore('hpos');
        $this->order('hpos', 220);
        $this->order('posts', 221);

        OrderStorage::useStorage('posts');

        $this->assertSame([221], Order::all()->modelKeys());
        $this->assertSame('posts', $this->find(221)->storage);
    }
}
