<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use DateTimeZone;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository as CacheContract;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Meta\OrderMeta;
use Stallyons\PressBridge\WooCommerce\Storage\FieldLocation;
use Stallyons\PressBridge\WooCommerce\Storage\HposStore;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStore;
use Stallyons\PressBridge\WooCommerce\Storage\PostsStore;

class OrderStorageTest extends TestCase
{
    private Capsule $capsule;

    private float $now = 1000.0;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        self::createOrderTables($this->db()->getPdo());
        OrderStorage::setClock(fn (): float => $this->now);
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();
        $container->forgetInstance(CacheContract::class);
        unset($container[CacheContract::class]);
        $container->forgetInstance('config');
        unset($container['config']);

        OrderStorage::setClock(null);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * The order tables of WooCommerce's order storage, as the 11.3.1 store
     * dumps show them (only the columns the tests need).
     */
    public static function createOrderTables(PDO $pdo, string $prefix = 'wp_'): void
    {
        $pdo->exec("CREATE TABLE {$prefix}wc_orders (
            id INTEGER PRIMARY KEY,
            status VARCHAR(20) NULL,
            currency VARCHAR(10) NULL,
            type VARCHAR(20) NULL,
            tax_amount DECIMAL(26,8) NULL,
            total_amount DECIMAL(26,8) NULL,
            customer_id INTEGER NULL,
            billing_email VARCHAR(320) NULL,
            date_created_gmt DATETIME NULL,
            date_updated_gmt DATETIME NULL,
            parent_order_id INTEGER NULL,
            payment_method VARCHAR(100) NULL,
            payment_method_title TEXT NULL,
            transaction_id VARCHAR(100) NULL,
            customer_note TEXT NULL
        )");
        $pdo->exec("CREATE TABLE {$prefix}wc_order_operational_data (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NULL,
            date_paid_gmt DATETIME NULL,
            date_completed_gmt DATETIME NULL,
            shipping_tax_amount DECIMAL(26,8) NULL,
            shipping_total_amount DECIMAL(26,8) NULL,
            discount_tax_amount DECIMAL(26,8) NULL,
            discount_total_amount DECIMAL(26,8) NULL
        )");
        $pdo->exec("CREATE TABLE {$prefix}wc_orders_meta (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NULL,
            meta_key VARCHAR(255) NULL,
            meta_value TEXT NULL
        )");
        $pdo->exec("CREATE TABLE {$prefix}wc_order_addresses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            address_type VARCHAR(20) NULL,
            first_name TEXT NULL,
            last_name TEXT NULL,
            company TEXT NULL,
            address_1 TEXT NULL,
            address_2 TEXT NULL,
            city TEXT NULL,
            state TEXT NULL,
            postcode TEXT NULL,
            country TEXT NULL,
            email VARCHAR(320) NULL,
            phone VARCHAR(100) NULL
        )");
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    private function option(string $name, string $value, string $prefix = 'wp_'): void
    {
        $table = substr($prefix, 3).'options';
        $this->db()->table($table)->updateOrInsert(['option_name' => $name], ['option_value' => $value]);
    }

    private function dropOption(string $name): void
    {
        $this->db()->table('options')->where('option_name', $name)->delete();
    }

    /**
     * @param  array<string, mixed>  $woocommerce
     */
    private function configure(array $woocommerce): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['woocommerce' => $woocommerce]]));
    }

    private function queries(callable $callback): int
    {
        $count = 0;
        $this->db()->listen(function () use (&$count): void {
            $count++;
        });
        $callback();
        $this->db()->flushQueryLog();

        return $count;
    }

    /**
     * @group TC-103
     */
    #[Group('TC-103')]
    public function test_option_yes_selects_hpos(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');

        $store = OrderStorage::for(new Post);

        $this->assertInstanceOf(HposStore::class, $store);
        $this->assertSame('hpos', $store->name());
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_option_no_selects_posts(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'no');

        $store = OrderStorage::for(new Post);

        $this->assertInstanceOf(PostsStore::class, $store);
        $this->assertSame('posts', $store->name());
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_a_missing_option_selects_posts(): void
    {
        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notExactlyYes(): array
    {
        return [
            'upper case' => ['YES'],
            'padded' => [' yes'],
            'one' => ['1'],
            'empty' => [''],
            'true' => ['true'],
        ];
    }

    /**
     * @group TC-104
     *
     * @dataProvider notExactlyYes
     */
    #[Group('TC-104')]
    #[DataProvider('notExactlyYes')]
    public function test_only_exactly_yes_selects_hpos(string $value): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', $value);

        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_config_hpos_overrides_the_option(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'no');
        $this->configure(['order_storage' => 'hpos']);

        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_config_posts_overrides_the_option(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->configure(['order_storage' => ' Posts ']);

        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_config_auto_and_null_read_the_option(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');

        $this->configure(['order_storage' => 'auto']);
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());

        $this->configure(['order_storage' => null]);
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidSettings(): array
    {
        return [
            'unknown word' => ['custom'],
            'empty' => [''],
            'bool' => [true],
            'array' => [['hpos']],
        ];
    }

    /**
     * @group TC-105
     *
     * @dataProvider invalidSettings
     *
     * @param  mixed  $value
     */
    #[Group('TC-105')]
    #[DataProvider('invalidSettings')]
    public function test_an_invalid_setting_throws_naming_it($value): void
    {
        $this->configure(['order_storage' => $value]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pressbridge.woocommerce.order_storage');

        OrderStorage::for(new Post);
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_use_storage_sets_the_storage_without_laravel_config_and_wins_over_it(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->configure(['order_storage' => 'hpos']);

        OrderStorage::useStorage('posts');
        $this->assertSame('posts', OrderStorage::for(new Post)->name());

        OrderStorage::useStorage(null);
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_use_storage_rejects_an_unknown_storage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        OrderStorage::useStorage('mixed');
    }

    public function test_the_answer_is_cached_for_the_ttl(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());

        $this->option('woocommerce_custom_orders_table_enabled', 'no');
        $this->now += OrderStorage::TTL - 1;

        $this->assertSame(0, $this->queries(function (): void {
            $this->assertSame('hpos', OrderStorage::for(new Post)->name());
        }));

        $this->now += 2;
        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    public function test_a_posts_answer_expires_after_the_same_ttl(): void
    {
        $this->assertSame('posts', OrderStorage::for(new Post)->name());

        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->now += OrderStorage::TTL - 1;
        $this->assertSame('posts', OrderStorage::for(new Post)->name());

        $this->now += 2;
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    public function test_one_query_resolves_the_storage_and_the_decimals(): void
    {
        $this->assertSame(1, $this->queries(function (): void {
            OrderStorage::for(new Post);
        }));
    }

    public function test_flush_forgets_the_cached_answer(): void
    {
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());

        $this->option('woocommerce_custom_orders_table_enabled', 'no');
        OrderStorage::flush();

        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_flush_keeps_the_use_storage_override_and_reset_clears_it(): void
    {
        OrderStorage::useStorage('hpos');
        OrderStorage::flush();
        $this->assertSame('hpos', OrderStorage::for(new Post)->name());

        OrderStorage::reset();
        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @group TC-105
     */
    #[Group('TC-105')]
    public function test_an_override_still_reads_the_price_decimals(): void
    {
        $this->option('woocommerce_price_num_decimals', '3');
        OrderStorage::useStorage('hpos');

        $this->assertSame(3, OrderStorage::for(new Post)->priceDecimals());
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_a_multisite_prefix_reads_its_own_site(): void
    {
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        self::createOrderTables($pdo, 'wp_2_');
        $this->option('woocommerce_custom_orders_table_enabled', 'no');
        $this->option('woocommerce_price_num_decimals', '2');
        $this->option('woocommerce_custom_orders_table_enabled', 'yes', 'wp_2_');
        $this->option('woocommerce_price_num_decimals', '0', 'wp_2_');

        $site2 = OrderStorage::for((new Post)->setTablePrefix('wp_2_'));
        $main = OrderStorage::for(new Post);

        $this->assertSame('hpos', $site2->name());
        $this->assertSame(0, $site2->priceDecimals());
        $this->assertSame('posts', $main->name());
        $this->assertSame(2, $main->priceDecimals());
    }

    public function test_connections_are_cached_apart(): void
    {
        $other = Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'other');
        WordPressSchema::create($other->getConnection('other')->getPdo());
        $other->getConnection('other')->table('options')
            ->insert(['option_name' => 'woocommerce_custom_orders_table_enabled', 'option_value' => 'yes']);

        $this->assertSame('posts', OrderStorage::for(new Post)->name());
        $this->assertSame('hpos', OrderStorage::for((new Post)->setConnection('other'))->name());
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function decimals(): array
    {
        return [
            'two' => ['2', 2],
            'zero' => ['0', 0],
            'four' => ['4', 4],
            'padded' => [' 3 ', 3],
            'missing' => [null, 2],
            'empty' => ['', 2],
            'text' => ['abc', 2],
            'negative' => ['-1', 2],
            'fraction' => ['2.5', 2],
        ];
    }

    /**
     * @dataProvider decimals
     */
    #[DataProvider('decimals')]
    public function test_price_decimals_come_from_the_option(?string $stored, int $expected): void
    {
        if ($stored !== null) {
            $this->option('woocommerce_price_num_decimals', $stored);
        }

        $this->assertSame($expected, OrderStorage::for(new Post)->priceDecimals());
    }

    public function test_price_decimals_are_cached_with_the_storage(): void
    {
        $this->option('woocommerce_price_num_decimals', '3');
        $this->assertSame(3, OrderStorage::for(new Post)->priceDecimals());

        $this->option('woocommerce_price_num_decimals', '1');
        $this->assertSame(3, OrderStorage::for(new Post)->priceDecimals());

        $this->now += OrderStorage::TTL + 1;
        $this->assertSame(1, OrderStorage::for(new Post)->priceDecimals());
    }

    public function test_nothing_is_read_until_asked(): void
    {
        $this->assertSame(0, $this->queries(function (): void {
            new Post;
            new OrderMeta;
        }));
    }

    public function test_the_app_cache_store_keeps_the_answer_across_processes(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        Container::getInstance()->instance(CacheContract::class, $cache);
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->option('woocommerce_price_num_decimals', '3');
        OrderStorage::for(new Post);

        // A new process: nothing in memory, the store still answers.
        OrderStorage::flush();
        $this->option('woocommerce_custom_orders_table_enabled', 'no');

        $this->assertSame(0, $this->queries(function (): void {
            $store = OrderStorage::for(new Post);
            $this->assertSame('hpos', $store->name());
            $this->assertSame(3, $store->priceDecimals());
        }));
    }

    public function test_a_stored_answer_never_outlives_its_ttl(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        Container::getInstance()->instance(CacheContract::class, $cache);

        OrderStorage::for(new Post);

        // The stored value carries its own expiry; an expired copy is ignored.
        $stored = $this->firstStored($cache);
        $this->assertIsArray($stored);
        $stored[3] = time() - 1;
        $this->putFirst($cache, $stored);

        OrderStorage::flush();
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');

        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    public function test_forget_drops_the_answer_in_memory_and_in_the_store(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        Container::getInstance()->instance(CacheContract::class, $cache);
        $this->assertSame('posts', OrderStorage::for(new Post)->name());

        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        OrderStorage::forget(new Post);

        $this->assertSame('hpos', OrderStorage::for(new Post)->name());
    }

    public function test_an_unavailable_cache_store_is_ignored(): void
    {
        Container::getInstance()->bind(CacheContract::class, function (): void {
            throw new \RuntimeException('cache down');
        });

        $this->assertSame('posts', OrderStorage::for(new Post)->name());
    }

    /**
     * @return mixed
     */
    private function firstStored(CacheRepository $cache)
    {
        $store = $cache->getStore();
        $this->assertInstanceOf(ArrayStore::class, $store);
        $items = (fn (): array => $this->storage)->call($store);
        $this->assertCount(1, $items);
        $key = (string) array_key_first($items);

        return $store->get($key);
    }

    /**
     * @param  mixed  $value
     */
    private function putFirst(CacheRepository $cache, $value): void
    {
        $store = $cache->getStore();
        $this->assertInstanceOf(ArrayStore::class, $store);
        $items = (fn (): array => $this->storage)->call($store);
        $store->put((string) array_key_first($items), $value, 3600);
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_posts_store_describes_shop_order_posts(): void
    {
        $store = new PostsStore(2);

        $this->assertSame('posts', $store->name());
        $this->assertSame('posts', $store->table());
        $this->assertSame('ID', $store->keyName());
        $this->assertSame('post_status', $store->statusColumn());
        $this->assertSame('post_date_gmt', $store->dateCreatedColumn());
        $this->assertSame(PostMeta::class, $store->metaModel());
        $this->assertSame('post_id', $store->metaForeignKey());
        $this->assertSame(2, $store->priceDecimals());
    }

    /**
     * @group TC-103
     */
    #[Group('TC-103')]
    public function test_the_hpos_store_describes_the_orders_table(): void
    {
        $store = new HposStore(3);

        $this->assertSame('hpos', $store->name());
        $this->assertSame('wc_orders', $store->table());
        $this->assertSame('id', $store->keyName());
        $this->assertSame('status', $store->statusColumn());
        $this->assertSame('date_created_gmt', $store->dateCreatedColumn());
        $this->assertSame(OrderMeta::class, $store->metaModel());
        $this->assertSame('order_id', $store->metaForeignKey());
        $this->assertSame(3, $store->priceDecimals());
    }

    /**
     * @group TC-104
     */
    #[Group('TC-104')]
    public function test_the_posts_type_constraint_keeps_only_orders(): void
    {
        foreach ([1 => 'shop_order', 2 => 'shop_order_placehold', 3 => 'shop_order_refund', 4 => 'post', 5 => 'shop_order'] as $id => $type) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_type' => $type, 'post_status' => 'wc-completed']);
        }

        $query = (new Post)->newQueryWithoutScopes();
        (new PostsStore(2))->typeConstraint($query);

        $this->assertSame([1, 5], $query->orderBy('ID')->pluck('ID')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @group TC-103
     */
    #[Group('TC-103')]
    public function test_the_hpos_type_constraint_keeps_only_orders(): void
    {
        foreach ([1 => 'shop_order', 2 => 'shop_order_refund', 3 => 'shop_order'] as $id => $type) {
            $this->db()->table('wc_orders')->insert(['id' => $id, 'type' => $type, 'status' => 'wc-completed']);
        }

        $query = $this->db()->table('wc_orders');
        (new HposStore(2))->typeConstraint($query);

        $this->assertSame([1, 3], $query->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * Every public field and where each store keeps it.
     *
     * @return array<string, array{string, array{string, string, string|null, string|null, string|null}, array{string, string, string|null, string|null, string|null}}>
     */
    public static function fieldMap(): array
    {
        $op = 'wc_order_operational_data';

        return [
            'status' => ['status', ['column', 'post_status', null, null, null], ['column', 'status', null, null, null]],
            'currency' => ['currency', ['meta', '_order_currency', null, null, null], ['column', 'currency', null, null, null]],
            'total' => ['total', ['meta', '_order_total', null, null, null], ['column', 'total_amount', null, null, null]],
            'tax' => ['tax', ['meta', '_order_tax', null, null, null], ['column', 'tax_amount', null, null, null]],
            'shipping' => ['shipping', ['meta', '_order_shipping', null, null, null], ['side', 'shipping_total_amount', $op, 'order_id', null]],
            'shipping_tax' => ['shipping_tax', ['meta', '_order_shipping_tax', null, null, null], ['side', 'shipping_tax_amount', $op, 'order_id', null]],
            'discount_total' => ['discount_total', ['meta', '_cart_discount', null, null, null], ['side', 'discount_total_amount', $op, 'order_id', null]],
            'customer_id' => ['customer_id', ['meta', '_customer_user', null, null, null], ['column', 'customer_id', null, null, null]],
            'billing_email' => ['billing_email', ['meta', '_billing_email', null, null, null], ['column', 'billing_email', null, null, null]],
            'payment_method' => ['payment_method', ['meta', '_payment_method', null, null, null], ['column', 'payment_method', null, null, null]],
            'payment_method_title' => ['payment_method_title', ['meta', '_payment_method_title', null, null, null], ['column', 'payment_method_title', null, null, null]],
            'transaction_id' => ['transaction_id', ['meta', '_transaction_id', null, null, null], ['column', 'transaction_id', null, null, null]],
            'date_created' => ['date_created', ['column', 'post_date_gmt', null, null, null], ['column', 'date_created_gmt', null, null, null]],
            'date_paid' => ['date_paid', ['meta', '_date_paid', null, null, '_paid_date'], ['side', 'date_paid_gmt', $op, 'order_id', null]],
            'date_completed' => ['date_completed', ['meta', '_date_completed', null, null, '_completed_date'], ['side', 'date_completed_gmt', $op, 'order_id', null]],
            'parent_id' => ['parent_id', ['column', 'post_parent', null, null, null], ['column', 'parent_order_id', null, null, null]],
            'customer_note' => ['customer_note', ['column', 'post_excerpt', null, null, null], ['column', 'customer_note', null, null, null]],
        ];
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider fieldMap
     *
     * @param  array{string, string, string|null, string|null, string|null}  $posts
     * @param  array{string, string, string|null, string|null, string|null}  $hpos
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('fieldMap')]
    public function test_each_field_maps_to_its_location_on_both_stores(string $field, array $posts, array $hpos): void
    {
        $this->assertSame($posts, self::describe((new PostsStore(2))->field($field)));
        $this->assertSame($hpos, self::describe((new HposStore(2))->field($field)));
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_the_field_list_matches_the_map(): void
    {
        $this->assertSame(array_keys(self::fieldMap()), OrderStore::FIELDS);
    }

    /**
     * @return array{string, string, string|null, string|null, string|null}
     */
    private static function describe(FieldLocation $location): array
    {
        $kind = $location->isColumn() ? 'column' : ($location->isSideColumn() ? 'side' : 'meta');

        if ($location->isMeta()) {
            self::assertSame('meta', $kind);
        }

        return [$kind, $location->name(), $location->table(), $location->joinKey(), $location->fallback()];
    }

    public function test_an_unknown_field_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('order_key');

        (new HposStore(2))->field('order_key');
    }

    public function test_order_meta_reads_the_orders_meta_table(): void
    {
        $this->db()->table('wc_orders_meta')->insert([
            ['order_id' => 7, 'meta_key' => 'plain', 'meta_value' => 'x'],
            ['order_id' => 7, 'meta_key' => 'list', 'meta_value' => serialize(['a', 'b'])],
            ['order_id' => 7, 'meta_key' => 'object', 'meta_value' => 'O:8:"stdClass":0:{}'],
        ]);

        $meta = OrderMeta::query()->where('order_id', 7)->orderBy('id')->get();

        $this->assertSame('wc_orders_meta', (new OrderMeta)->getTable());
        $this->assertSame('id', (new OrderMeta)->getKeyName());
        $this->assertSame(['plain', 'list', 'object'], $meta->pluck('meta_key')->all());
        $this->assertSame('x', $meta[0]->value);
        $this->assertSame(['a', 'b'], $meta[1]->value);
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $meta[2]->value);
        $this->assertFalse($meta[0]->timestamps);
    }

    public function test_order_meta_follows_a_multisite_prefix(): void
    {
        $pdo = $this->db()->getPdo();
        self::createOrderTables($pdo, 'wp_2_');
        $this->db()->table('wc_orders_meta')->insert(['order_id' => 1, 'meta_key' => 'site', 'meta_value' => 'one']);
        $this->db()->table('2_wc_orders_meta')->insert(['order_id' => 1, 'meta_key' => 'site', 'meta_value' => 'two']);

        $value = (new OrderMeta)->setTablePrefix('wp_2_')->newQuery()->value('meta_value');

        $this->assertSame('two', $value);
    }

    /**
     * @return array<string, array{string|null, string|null, string}>
     */
    public static function timezones(): array
    {
        return [
            'named zone' => ['Asia/Karachi', null, 'Asia/Karachi'],
            'named zone wins over the offset' => ['Europe/London', '5', 'Europe/London'],
            'fractional offset' => [null, '5.5', '+05:30'],
            'empty zone falls back to the offset' => ['', '5.5', '+05:30'],
            'invalid zone falls back to the offset' => ['Not/AZone', '-3.75', '-03:45'],
            'whole negative offset' => ['', '-5', '-05:00'],
            'zero offset' => ['', '0', 'UTC'],
            'nothing set' => [null, null, 'UTC'],
            'offset not numeric' => ['', 'abc', 'UTC'],
            'offset out of range' => ['', '30', 'UTC'],
        ];
    }

    /**
     * @group TC-103
     * @group TC-104
     *
     * @dataProvider timezones
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    #[DataProvider('timezones')]
    public function test_the_site_timezone_comes_from_its_options(?string $zone, ?string $offset, string $expected): void
    {
        if ($zone !== null) {
            $this->option('timezone_string', $zone);
        }

        if ($offset !== null) {
            $this->option('gmt_offset', $offset);
        }

        $timezone = OrderStorage::for(new Post)->timezone();

        $this->assertInstanceOf(DateTimeZone::class, $timezone);
        $this->assertSame($expected, $timezone->getName());
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_the_timezone_is_read_in_the_same_query_and_cached(): void
    {
        $this->option('timezone_string', 'Asia/Karachi');

        $this->assertSame(1, $this->queries(function (): void {
            $this->assertSame('Asia/Karachi', OrderStorage::for(new Post)->timezone()->getName());
        }));

        $this->option('timezone_string', 'Europe/Paris');
        $this->assertSame('Asia/Karachi', OrderStorage::for(new Post)->timezone()->getName());

        $this->now += OrderStorage::TTL + 1;
        $this->assertSame('Europe/Paris', OrderStorage::for(new Post)->timezone()->getName());
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_the_app_cache_store_keeps_the_timezone(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        Container::getInstance()->instance(CacheContract::class, $cache);
        $this->option('gmt_offset', '5.5');
        OrderStorage::for(new Post);

        OrderStorage::flush();
        $this->option('gmt_offset', '0');

        $this->assertSame('+05:30', OrderStorage::for(new Post)->timezone()->getName());
    }

    /**
     * @group TC-103
     * @group TC-104
     */
    #[Group('TC-103')]
    #[Group('TC-104')]
    public function test_a_store_without_a_timezone_uses_utc(): void
    {
        $this->assertSame('UTC', (new PostsStore(2))->timezone()->getName());
        $this->assertSame('UTC', (new HposStore(2))->timezone()->getName());
    }

    public function test_the_stores_give_qualified_columns_for_joins(): void
    {
        $posts = new PostsStore(2);
        $hpos = new HposStore(2);

        $this->assertSame('posts.ID', $posts->qualifiedKeyName());
        $this->assertSame('posts.post_status', $posts->qualifiedStatusColumn());
        $this->assertSame('posts.post_date_gmt', $posts->qualifiedDateCreatedColumn());
        $this->assertSame('wc_orders.id', $hpos->qualifiedKeyName());
        $this->assertSame('wc_orders.status', $hpos->qualifiedStatusColumn());
        $this->assertSame('wc_orders.date_created_gmt', $hpos->qualifiedDateCreatedColumn());
    }
}
