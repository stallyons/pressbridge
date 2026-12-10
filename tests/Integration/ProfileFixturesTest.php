<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;

/**
 * Proof that the profile fixtures (tests/fixtures/build/profiles.json) hold
 * what their manifests say. Each test reads its capability from the
 * manifest, so it runs only on the fixtures that have it. These tests prove
 * the fixture data, not package behaviour, so they carry no test case IDs.
 *
 * @group fixtures
 */
#[Group('fixtures')]
class ProfileFixturesTest extends IntegrationTestCase
{
    /**
     * Fixtures whose manifest has the given top-level key.
     *
     * @return array<string, array{string}>
     */
    private static function labelsWith(string $key): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__).'/fixtures/wp/*/manifest.json') ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);

            if (is_array($manifest) && isset($manifest[$key])) {
                $label = basename(dirname($file));
                $cases[$label] = [$label];
            }
        }

        ksort($cases);

        return $cases;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function multisiteLabels(): array
    {
        return self::labelsWith('multisite');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wooLabels(): array
    {
        return self::labelsWith('woocommerce');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acfLabels(): array
    {
        return self::labelsWith('acf');
    }

    /**
     * @return array<string, mixed>
     */
    private function acf(string $label): array
    {
        $acf = $this->fixture($label)->manifest()['acf'];
        $this->assertIsArray($acf);

        /** @var array<string, mixed> $acf */
        return $acf;
    }

    /**
     * @return array<string, mixed>
     */
    private function multisite(string $label): array
    {
        $multisite = $this->fixture($label)->manifest()['multisite'];
        $this->assertIsArray($multisite);

        /** @var array<string, mixed> $multisite */
        return $multisite;
    }

    /**
     * @return array<string, mixed>
     */
    private function woo(string $label): array
    {
        $woo = $this->fixture($label)->manifest()['woocommerce'];
        $this->assertIsArray($woo);

        /** @var array<string, mixed> $woo */
        return $woo;
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $stmt->execute([$table]);

        return (int) $stmt->fetchColumn() === 1;
    }

    private function option(PDO $pdo, string $prefix, string $name): ?string
    {
        $stmt = $pdo->prepare("SELECT option_value FROM `{$prefix}options` WHERE option_name = ?");
        $stmt->execute([$name]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(PDO $pdo, string $sql): array
    {
        $stmt = $pdo->query($sql);
        $this->assertNotFalse($stmt);

        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @dataProvider multisiteLabels
     */
    #[DataProvider('multisiteLabels')]
    public function test_multisite_tables_and_sites_match_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $sites = $this->multisite($label)['sites'];
        $this->assertIsArray($sites);
        $this->assertCount(2, $sites);

        $blogs = [];

        foreach ($this->rows($pdo, "SELECT blog_id, domain, path FROM `{$prefix}blogs` ORDER BY blog_id") as $row) {
            $blogs[(string) $row['blog_id']] = ['domain' => $row['domain'], 'path' => $row['path']];
        }

        $expected = [];

        foreach ($sites as $id => $site) {
            $this->assertIsArray($site);
            $expected[(string) $id] = ['domain' => $site['domain'], 'path' => $site['path']];
            $this->assertSame((int) $id === 1 ? $prefix : $prefix.$id.'_', $site['prefix']);
        }

        ksort($expected);
        $this->assertSame($expected, $blogs);
        $this->assertCount(1, $this->rows($pdo, "SELECT id FROM `{$prefix}site`"));

        foreach ($sites as $site) {
            $this->assertIsArray($site);
            $this->assertIsArray($site['posts']);
            $this->assertNotSame([], $site['posts']);

            foreach ($site['posts'] as $slug => $post) {
                $this->assertIsArray($post);
                $stmt = $pdo->prepare("SELECT post_name, post_type, post_status FROM `{$site['prefix']}posts` WHERE ID = ?");
                $stmt->execute([$post['id']]);

                $this->assertSame(
                    ['post_name' => (string) $slug, 'post_type' => $post['type'], 'post_status' => $post['status']],
                    $stmt->fetch(PDO::FETCH_ASSOC),
                    "{$label}: {$site['prefix']}posts {$slug}"
                );
            }
        }

        $count = $this->rows($pdo, "SELECT COUNT(*) AS n FROM `{$prefix}2_posts`");
        $this->assertGreaterThan(0, (int) $count[0]['n']);
    }

    /**
     * @dataProvider multisiteLabels
     */
    #[DataProvider('multisiteLabels')]
    public function test_multisite_spam_and_deleted_users_flagged(string $label): void
    {
        $fixture = $this->fixture($label);
        $prefix = $fixture->prefix();
        $multisite = $this->multisite($label);

        $this->assertNotSame([], $multisite['spam_users']);
        $this->assertNotSame([], $multisite['deleted_users']);

        $spam = array_column($this->rows($fixture->pdo(), "SELECT user_login FROM `{$prefix}users` WHERE spam = 1 ORDER BY ID"), 'user_login');
        $deleted = array_column($this->rows($fixture->pdo(), "SELECT user_login FROM `{$prefix}users` WHERE deleted = 1 ORDER BY ID"), 'user_login');

        $this->assertSame($multisite['spam_users'], $spam);
        $this->assertSame($multisite['deleted_users'], $deleted);
    }

    /**
     * @dataProvider wooLabels
     */
    #[DataProvider('wooLabels')]
    public function test_woo_storage_option_matches_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $woo = $this->woo($label);
        $hposTables = ['wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta'];

        $this->assertContains($woo['storage'], ['hpos', 'posts']);
        $this->assertIsBool($woo['sync']);

        // Each profile's order storage, as profiles.json asks for it.
        $profiles = [
            'woo-legacy' => ['storage' => 'posts', 'sync' => false],
            'woo-posts' => ['storage' => 'posts', 'sync' => false],
            'woo-hpos' => ['storage' => 'hpos', 'sync' => false],
            'woo-hpos-sync' => ['storage' => 'hpos', 'sync' => true],
        ];
        $this->assertArrayHasKey($label, $profiles, "{$label}: unknown WooCommerce profile");
        $this->assertSame($profiles[$label], ['storage' => $woo['storage'], 'sync' => $woo['sync']], "{$label}: order storage");
        $this->assertSame($woo['storage'] === 'hpos' ? 'yes' : 'no', $this->option($pdo, $prefix, 'woocommerce_custom_orders_table_enabled') ?? 'no', "{$label}: HPOS option");
        $this->assertSame($woo['sync'] ? 'yes' : 'no', $this->option($pdo, $prefix, 'woocommerce_custom_orders_table_data_sync_enabled') ?? 'no', "{$label}: sync option");

        $present = array_values(array_filter($hposTables, fn (string $table): bool => $this->tableExists($pdo, $prefix.$table)));
        $this->assertSame($woo['hpos_tables'], $present, "{$label}: HPOS tables");

        if ($woo['storage'] === 'hpos' || $woo['sync']) {
            $this->assertSame($hposTables, $present, "{$label}: HPOS storage needs every HPOS table");
        }

        $placeholders = $this->rows($pdo, "SELECT COUNT(*) AS n FROM `{$prefix}posts` WHERE post_type = 'shop_order_placehold'");
        $this->assertSame($woo['placeholder_posts'], (int) $placeholders[0]['n'], "{$label}: placeholder posts");

        if ($woo['storage'] === 'hpos' && ! $woo['sync']) {
            $this->assertGreaterThan(0, $woo['placeholder_posts'], "{$label}: HPOS without sync keeps placeholder posts");
        } else {
            $this->assertSame(0, $woo['placeholder_posts'], "{$label}: placeholder posts");
        }
    }

    /**
     * @dataProvider wooLabels
     */
    #[DataProvider('wooLabels')]
    public function test_woo_orders_match_manifest_in_their_storage(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $woo = $this->woo($label);
        $this->assertIsArray($woo['orders']);
        $this->assertCount(5, $woo['orders']);

        $expected = [];
        $items = [];

        foreach ($woo['orders'] as $order) {
            $this->assertIsArray($order);
            $this->assertIsArray($order['items']);
            $expected[] = ['id' => $order['id'], 'status' => 'wc-'.$order['status'], 'customer_id' => $order['customer_id'], 'total' => $order['total']];

            foreach ($order['items'] as $item) {
                $this->assertIsArray($item);
                $items[] = ['id' => $item['id'], 'order_id' => $order['id'], 'type' => $item['type'], 'name' => $item['name']];
            }

            $coupons = array_column(array_filter($order['items'], static fn (mixed $item): bool => is_array($item) && $item['type'] === 'coupon'), 'name');
            $this->assertSame($order['coupons'], $coupons, "{$label}: order {$order['id']} coupons");
        }

        $customers = $woo['customers'];
        $this->assertIsArray($customers);
        $this->assertIsArray($customers['customer1']);
        $this->assertSame([$customers['customer1']['id'], $customers['customer1']['id'], $customers['customer1']['id'], 0, $customers['customer1']['id']], array_column($expected, 'customer_id'), "{$label}: three customer orders, a guest order, then the taxed customer order");
        $this->assertSame([1, 0, 0, 0, 0], array_map(static fn (mixed $order): int => is_array($order) ? count($order['coupons']) : -1, $woo['orders']), "{$label}: only the first order has a coupon");

        $hpos = $woo['storage'] === 'hpos' || $woo['sync'];
        $posts = $woo['storage'] === 'posts' || $woo['sync'];

        $hposRows = [];

        if ($this->tableExists($pdo, $prefix.'wc_orders')) {
            foreach ($this->rows($pdo, "SELECT id, status, customer_id, total_amount FROM `{$prefix}wc_orders` WHERE type = 'shop_order' ORDER BY id") as $row) {
                $hposRows[] = ['id' => (int) $row['id'], 'status' => $row['status'], 'customer_id' => (int) $row['customer_id'], 'total' => self::money($row['total_amount'])];
            }
        }

        $postRows = [];

        foreach ($this->rows($pdo, "SELECT p.ID, p.post_status, c.meta_value AS customer_id, t.meta_value AS total FROM `{$prefix}posts` p LEFT JOIN `{$prefix}postmeta` c ON c.post_id = p.ID AND c.meta_key = '_customer_user' LEFT JOIN `{$prefix}postmeta` t ON t.post_id = p.ID AND t.meta_key = '_order_total' WHERE p.post_type = 'shop_order' ORDER BY p.ID") as $row) {
            $postRows[] = ['id' => (int) $row['ID'], 'status' => $row['post_status'], 'customer_id' => (int) $row['customer_id'], 'total' => self::money($row['total'])];
        }

        $this->assertSame($hpos ? $expected : [], $hposRows, "{$label}: orders in {$prefix}wc_orders");
        $this->assertSame($posts ? $expected : [], $postRows, "{$label}: shop_order posts");

        // The manifest records line, shipping, fee and coupon items; the
        // tax item (the rate's line) belongs to the last, taxed order.
        $itemRows = [];
        $taxOrders = [];

        foreach ($this->rows($pdo, "SELECT order_item_id, order_id, order_item_type, order_item_name FROM `{$prefix}woocommerce_order_items` ORDER BY order_item_id") as $row) {
            if ($row['order_item_type'] === 'tax') {
                $taxOrders[] = (int) $row['order_id'];

                continue;
            }

            $itemRows[] = ['id' => (int) $row['order_item_id'], 'order_id' => (int) $row['order_id'], 'type' => $row['order_item_type'], 'name' => $row['order_item_name']];
        }

        $this->assertSame($items, $itemRows, "{$label}: order items");
        $this->assertSame(array_slice(array_column($expected, 'id'), -1), $taxOrders, "{$label}: one tax item, on the taxed order");
    }

    /**
     * @dataProvider wooLabels
     */
    #[DataProvider('wooLabels')]
    public function test_woo_lookup_tables_match_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $lookup = $this->woo($label)['lookup'];
        $this->assertIsArray($lookup);
        $known = ['wc_product_meta_lookup', 'wc_product_attributes_lookup', 'wc_category_lookup', 'wc_customer_lookup', 'wc_order_stats', 'wc_order_product_lookup', 'wc_order_coupon_lookup', 'wc_order_tax_lookup'];

        foreach ($known as $table) {
            $this->assertSame(array_key_exists($table, $lookup), $this->tableExists($pdo, $prefix.$table), "{$label}: {$table} is in the manifest exactly when it exists");
        }

        foreach ($lookup as $table => $rows) {
            $count = $this->rows($pdo, "SELECT COUNT(*) AS n FROM `{$prefix}{$table}`");
            $this->assertSame($rows, (int) $count[0]['n'], "{$label}: {$table} rows");
        }

        $products = $this->woo($label)['products'];
        $this->assertIsArray($products);
        $this->assertSame(count($products) + 1, $lookup['wc_product_meta_lookup'] ?? null, "{$label}: every product (the draft one included) and variation has a meta lookup row");

        if (array_key_exists('wc_customer_lookup', $lookup)) {
            $this->assertGreaterThan(0, $lookup['wc_customer_lookup'], "{$label}: customer lookup is populated");
        }
    }

    /**
     * @dataProvider wooLabels
     */
    #[DataProvider('wooLabels')]
    public function test_woo_products_by_sku_match_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $products = $this->woo($label)['products'];
        $this->assertIsArray($products);
        $this->assertSame(
            [
                'PB-CHILD-1', 'PB-CHILD-2', 'PB-EXTERNAL', 'PB-GROUPED', 'PB-OOS', 'PB-SALE-FUTURE', 'PB-SALE-OPEN', 'PB-SALE-PAST', 'PB-SIMPLE',
                'PB-VARIABLE', 'PB-VARIABLE-BLUE', 'PB-VARIABLE-RED', 'PB-VARIABLE-SALE', 'PB-VARIABLE-SALE-BLUE', 'PB-VARIABLE-SALE-RED',
            ],
            (function (array $skus): array {
                sort($skus);

                return $skus;
            })(array_keys($products))
        );

        $sql = "SELECT s.meta_value AS sku, p.ID, p.post_type, p.post_parent, t.slug AS product_type, r.meta_value AS regular_price, sp.meta_value AS sale_price, k.meta_value AS stock, sf.meta_value AS sale_from, st.meta_value AS sale_to
            FROM `{$prefix}postmeta` s
            JOIN `{$prefix}posts` p ON p.ID = s.post_id
            LEFT JOIN `{$prefix}term_relationships` tr ON tr.object_id = p.ID AND tr.term_taxonomy_id IN (SELECT term_taxonomy_id FROM `{$prefix}term_taxonomy` WHERE taxonomy = 'product_type')
            LEFT JOIN `{$prefix}term_taxonomy` tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            LEFT JOIN `{$prefix}terms` t ON t.term_id = tt.term_id
            LEFT JOIN `{$prefix}postmeta` r ON r.post_id = p.ID AND r.meta_key = '_regular_price'
            LEFT JOIN `{$prefix}postmeta` sp ON sp.post_id = p.ID AND sp.meta_key = '_sale_price'
            LEFT JOIN `{$prefix}postmeta` k ON k.post_id = p.ID AND k.meta_key = '_stock'
            LEFT JOIN `{$prefix}postmeta` sf ON sf.post_id = p.ID AND sf.meta_key = '_sale_price_dates_from'
            LEFT JOIN `{$prefix}postmeta` st ON st.post_id = p.ID AND st.meta_key = '_sale_price_dates_to'
            WHERE s.meta_key = '_sku' AND s.meta_value LIKE 'PB-%'";

        $actual = [];

        foreach ($this->rows($pdo, $sql) as $row) {
            $sku = (string) $row['sku'];
            $this->assertArrayNotHasKey($sku, $actual, "{$label}: SKU {$sku} is unique");
            $actual[$sku] = $row;
        }

        $this->assertSame(array_keys($products), array_values(array_intersect(array_keys($products), array_keys($actual))));
        $this->assertCount(count($products), $actual);

        foreach ($products as $sku => $product) {
            $this->assertIsArray($product);
            $row = $actual[$sku];
            $variation = $product['type'] === 'variation';

            $this->assertSame($product['id'], (int) $row['ID'], "{$label}: {$sku} id");
            $this->assertSame($variation ? 'product_variation' : 'product', $row['post_type'], "{$label}: {$sku} post type");
            $this->assertSame($variation ? null : $product['type'], $row['product_type'], "{$label}: {$sku} product type");
            $this->assertSame($product['parent'], (int) $row['post_parent'], "{$label}: {$sku} parent");

            if ($product['regular_price'] !== '') {
                $this->assertSame($product['regular_price'], self::money($row['regular_price']), "{$label}: {$sku} regular price");
            }

            $this->assertSame($product['sale_price'], $row['sale_price'] === null || $row['sale_price'] === '' ? '' : self::money($row['sale_price']), "{$label}: {$sku} sale price");

            if ($product['stock'] !== null) {
                $this->assertSame($product['stock'], (int) $row['stock'], "{$label}: {$sku} stock");
            }

            $this->assertIsBool($product['on_sale'], "{$label}: {$sku} on sale");
            $this->assertSame($product['sale_from'], $row['sale_from'], "{$label}: {$sku} raw sale start");
            $this->assertSame($product['sale_to'], $row['sale_to'], "{$label}: {$sku} raw sale end");
            $this->assertIsArray($product['attributes'], "{$label}: {$sku} attributes");
        }

        $this->assertSame($products['PB-VARIABLE']['id'] ?? null, $products['PB-VARIABLE-RED']['parent'] ?? null);
        $this->assertSame([$products['PB-CHILD-1']['id'] ?? null, $products['PB-CHILD-2']['id'] ?? null], $products['PB-GROUPED']['children'] ?? null);
        $this->assertSame('outofstock', $products['PB-OOS']['stock_status'] ?? null);
        $this->assertSame('15.00', $products['PB-SIMPLE']['sale_price'] ?? null, "{$label}: PB-SIMPLE is on sale");

        // Scheduled sales, as WooCommerce itself reports them.
        $expected = ['PB-SALE-PAST' => false, 'PB-SALE-FUTURE' => false, 'PB-SALE-OPEN' => true, 'PB-SIMPLE' => true, 'PB-VARIABLE' => false, 'PB-VARIABLE-SALE' => true, 'PB-VARIABLE-SALE-RED' => true, 'PB-VARIABLE-SALE-BLUE' => false];
        $onSale = [];
        foreach (array_keys($expected) as $sku) {
            $onSale[$sku] = $products[$sku]['on_sale'] ?? null;
        }
        $this->assertSame($expected, $onSale, "{$label}: on sale");
        $this->assertNull($products['PB-SALE-OPEN']['sale_from'] ?? null, "{$label}: PB-SALE-OPEN has no sale start");
        $this->assertSame(['pa_color' => ['blue', 'red']], $products['PB-VARIABLE-SALE']['attributes'] ?? null, "{$label}: PB-VARIABLE-SALE attributes");
        $this->assertSame(['pa_color' => ['red']], $products['PB-VARIABLE-SALE-RED']['attributes'] ?? null, "{$label}: PB-VARIABLE-SALE-RED attributes");
    }

    /**
     * Free ACF field types the fixture holds (Pro types are not in it yet).
     */
    private const ACF_FREE_TYPES = [
        'text', 'textarea', 'number', 'range', 'email', 'url', 'password', 'wysiwyg', 'oembed', 'image', 'file',
        'select', 'checkbox', 'radio', 'button_group', 'true_false', 'link', 'post_object', 'page_link',
        'relationship', 'taxonomy', 'user', 'google_map', 'date_picker', 'time_picker', 'date_time_picker',
        'color_picker', 'group',
    ];

    /**
     * The meta table, its object id column and the object id of an ACF
     * manifest object key (post:<slug>, term:<taxonomy>/<slug>,
     * user:<login>, comment:<n>).
     *
     * @param  array<string, mixed>  $manifest
     * @return array{string, string, int}
     */
    private function acfObject(PDO $pdo, string $prefix, array $manifest, string $object): array
    {
        [$kind, $name] = explode(':', $object, 2);

        if ($kind === 'comment') {
            $ids = array_map(static fn (array $row): int => (int) $row['comment_ID'], $this->rows($pdo, "SELECT comment_ID FROM `{$prefix}comments` ORDER BY comment_ID"));
            $this->assertArrayHasKey((int) $name - 1, $ids, "{$object}: comment exists");

            return ["{$prefix}commentmeta", 'comment_id', $ids[(int) $name - 1]];
        }

        $sources = [
            'post' => ['posts', 'id', "{$prefix}postmeta", 'post_id'],
            'term' => ['terms', 'term_id', "{$prefix}termmeta", 'term_id'],
            'user' => ['users', 'id', "{$prefix}usermeta", 'user_id'],
        ];
        $this->assertArrayHasKey($kind, $sources, "{$object}: known object kind");
        [$list, $idKey, $table, $column] = $sources[$kind];
        $this->assertIsArray($manifest[$list]);
        $this->assertIsArray($manifest[$list][$name] ?? null, "{$object}: in the manifest's {$list}");

        return [$table, $column, (int) $manifest[$list][$name][$idKey]];
    }

    /**
     * @return array<string, string>
     */
    private function meta(PDO $pdo, string $table, string $column, int $id): array
    {
        $meta = [];

        foreach ($this->rows($pdo, "SELECT meta_key, meta_value FROM `{$table}` WHERE `{$column}` = {$id}") as $row) {
            $meta[(string) $row['meta_key']] = (string) $row['meta_value'];
        }

        return $meta;
    }

    /**
     * @dataProvider acfLabels
     */
    #[DataProvider('acfLabels')]
    public function test_acf_fields_have_meta_and_reference_rows(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $manifest = $fixture->manifest();
        $acf = $this->acf($label);
        $this->assertFalse($acf['pro'], "{$label}: ACF free");
        $this->assertIsArray($acf['field_groups']);
        $this->assertIsArray($acf['objects']);

        // Field definitions by name and object kind, from the field groups.
        $definitions = [];

        foreach ($acf['field_groups'] as $key => $group) {
            $this->assertIsArray($group);
            $this->assertStringStartsWith('group_pb_', (string) $key);
            $this->assertIsArray($group['fields']);

            foreach ($group['fields'] as $name => $field) {
                $definitions[$group['object']][$name] = $field;
            }
        }

        $this->assertSame(['comment', 'post', 'term', 'user'], (function (array $kinds): array {
            sort($kinds);

            return $kinds;
        })(array_keys($definitions)), "{$label}: field groups on posts, terms, users and comments");

        $types = [];

        foreach ($acf['objects'] as $object => $fields) {
            $this->assertIsArray($fields);
            $this->assertNotSame([], $fields, "{$label}: {$object} has fields");
            [$table, $column, $id] = $this->acfObject($pdo, $prefix, $manifest, (string) $object);
            $meta = $this->meta($pdo, $table, $column, $id);
            $kind = explode(':', (string) $object, 2)[0];

            foreach ($fields as $name => $field) {
                $this->assertIsArray($field);
                $where = "{$label}: {$object} {$name}";
                $this->assertIsArray($definitions[$kind][$name] ?? null, "{$where}: defined in a field group for {$kind}s");
                $definition = $definitions[$kind][$name];
                $this->assertSame($definition['key'], $field['key'], "{$where}: key");
                $this->assertSame($definition['type'], $field['type'], "{$where}: type");
                $this->assertArrayHasKey($name, $meta, "{$where}: value row");
                $this->assertSame($field['key'], $meta['_'.$name] ?? null, "{$where}: reference row _{$name}");
                $this->assertStringStartsWith('field_pb_', $meta['_'.$name]);
                $types[] = $field['type'];

                if (is_string($field['raw'])) {
                    $this->assertSame($field['raw'], $meta[$name], "{$where}: raw value");
                } elseif (is_array($field['raw']) && $field['type'] === 'group') {
                    // A group stores '' under its name and each sub field
                    // as <group>_<sub>; the raw value is keyed by sub field key.
                    $this->assertSame('', $meta[$name], "{$where}: group value row");

                    foreach ($definition['sub_fields'] ?? [] as $sub => $subField) {
                        $this->assertArrayHasKey($subField['key'], $field['raw'], "{$where}: raw sub field {$sub}");
                        $this->assertEquals($field['raw'][$subField['key']], $meta["{$name}_{$sub}"] ?? null, "{$where}: sub field {$sub} value");
                    }
                } elseif (is_array($field['raw'])) {
                    $this->assertEquals($field['raw'], unserialize($meta[$name], ['allowed_classes' => false]), "{$where}: raw array value");
                }

                foreach ($definition['sub_fields'] ?? [] as $sub => $subField) {
                    $this->assertArrayHasKey("{$name}_{$sub}", $meta, "{$where}: sub field value row");
                    $this->assertSame($subField['key'], $meta["_{$name}_{$sub}"] ?? null, "{$where}: sub field reference row");
                }
            }
        }

        $this->assertSame([], array_values(array_diff(self::ACF_FREE_TYPES, $types)), "{$label}: every free field type has a stored value");

        // Empty date pickers: the value row exists and is empty.
        $featured = $acf['objects']['post:pb-post-featured'] ?? null;
        $this->assertIsArray($featured);

        foreach (['pb_date_empty' => 'date_picker', 'pb_datetime_empty' => 'date_time_picker'] as $name => $type) {
            $this->assertSame($type, $featured[$name]['type'] ?? null);
            $this->assertSame('', $featured[$name]['raw'] ?? null, "{$label}: {$name} raw value");
            $this->assertArrayHasKey('formatted', $featured[$name]);
        }
    }

    /**
     * @dataProvider acfLabels
     */
    #[DataProvider('acfLabels')]
    public function test_acf_relationship_decoy_contains_target_id(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $acf = $this->acf($label);
        $target = $acf['relationship_target'];
        $decoy = $acf['relationship_decoy'];
        $this->assertIsInt($target);
        $this->assertIsInt($decoy);
        $this->assertSame('1'.$target, (string) $decoy, "{$label}: the decoy id is \"1\" + the target id");

        $posts = [];

        foreach ($this->rows($pdo, "SELECT ID, post_type FROM `{$prefix}posts` WHERE ID IN ({$target}, {$decoy})") as $row) {
            $posts[(int) $row['ID']] = $row['post_type'];
        }

        $this->assertSame([$target => 'post', $decoy => 'post'], $posts + [$target => null, $decoy => null], "{$label}: target and decoy posts exist");

        $holdsTarget = [];
        $holdsDecoy = [];

        foreach ($this->rows($pdo, "SELECT post_id, meta_value FROM `{$prefix}postmeta` WHERE meta_key = 'pb_relationship'") as $row) {
            $ids = unserialize((string) $row['meta_value'], ['allowed_classes' => false]);
            $this->assertIsArray($ids);

            if (in_array((string) $target, $ids, true)) {
                $holdsTarget[] = (int) $row['post_id'];
            }

            if (in_array((string) $decoy, $ids, true)) {
                $holdsDecoy[] = (int) $row['post_id'];
            }
        }

        $this->assertNotSame([], $holdsTarget, "{$label}: a post relates to the target");
        $this->assertNotSame([], $holdsDecoy, "{$label}: a post relates to the decoy");
        $this->assertSame([], array_values(array_intersect($holdsTarget, $holdsDecoy)), "{$label}: no post relates to both");

        // A plain substring match cannot tell them apart.
        $like = $this->rows($pdo, "SELECT COUNT(*) AS n FROM `{$prefix}postmeta` WHERE meta_key = 'pb_relationship' AND meta_value LIKE '%{$target}%'");
        $this->assertSame(count($holdsTarget) + count($holdsDecoy), (int) $like[0]['n'], "{$label}: LIKE '%{$target}%' also matches the decoy");
    }

    /**
     * Field keys of a JSON field list, with sub fields, as key => [name, type].
     *
     * @param  array<mixed>  $fields
     * @return array<string, array{string, string}>
     */
    private static function jsonFields(array $fields): array
    {
        $out = [];

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $out[(string) $field['key']] = [(string) $field['name'], (string) $field['type']];

            if (is_array($field['sub_fields'] ?? null)) {
                $out += self::jsonFields($field['sub_fields']);
            }
        }

        return $out;
    }

    /**
     * @dataProvider acfLabels
     */
    #[DataProvider('acfLabels')]
    public function test_acf_json_groups_match_database_groups(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $acf = $this->acf($label);
        $this->assertIsArray($acf['field_groups']);

        $json = [];

        foreach (glob(dirname(__DIR__).'/fixtures/acf/json/*.json') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            $this->assertStringNotContainsString("\r", $text, basename($file).': LF line endings');
            $this->assertStringEndsWith("}\n", $text, basename($file).': ends with a newline');
            $group = json_decode($text, true);
            $this->assertIsArray($group, basename($file).': valid JSON');
            $this->assertSame(basename($file, '.json'), $group['key'], basename($file).': named after its key');
            $this->assertArrayNotHasKey('modified', $group, basename($file).': no build time');
            $this->assertIsArray($group['fields']);
            $json[(string) $group['key']] = $group;
        }

        $groups = [];

        foreach ($this->rows($pdo, "SELECT ID, post_name, post_title FROM `{$prefix}posts` WHERE post_type = 'acf-field-group' AND post_status = 'publish' ORDER BY post_name") as $row) {
            $groups[(string) $row['post_name']] = ['id' => (int) $row['ID'], 'title' => (string) $row['post_title']];
        }

        $keys = array_keys($json);
        sort($keys);
        $manifestKeys = array_keys($acf['field_groups']);
        sort($manifestKeys);
        $this->assertSame(array_keys($groups), $keys, "{$label}: JSON files = field groups in the database");
        $this->assertSame($keys, $manifestKeys, "{$label}: JSON files = manifest field groups");

        $fields = [];

        foreach ($this->rows($pdo, "SELECT ID, post_parent, post_name, post_excerpt, post_content FROM `{$prefix}posts` WHERE post_type = 'acf-field' AND post_status = 'publish'") as $row) {
            $settings = unserialize((string) $row['post_content'], ['allowed_classes' => false]);
            $this->assertIsArray($settings, "{$label}: field {$row['post_name']} settings");
            $fields[(int) $row['ID']] = ['parent' => (int) $row['post_parent'], 'key' => (string) $row['post_name'], 'name' => (string) $row['post_excerpt'], 'type' => (string) $settings['type']];
        }

        foreach ($groups as $key => $group) {
            $this->assertSame($json[$key]['title'], $group['title'], "{$label}: {$key} title");
            $this->assertSame($acf['field_groups'][$key]['title'] ?? null, $group['title'], "{$label}: {$key} manifest title");

            // Fields of the group in the database, with nested sub fields.
            $parents = [$group['id']];
            $database = [];

            do {
                $found = array_filter($fields, static fn (array $field, int $id): bool => in_array($field['parent'], $parents, true) && ! array_key_exists($field['key'], $database), ARRAY_FILTER_USE_BOTH);

                foreach ($found as $field) {
                    $database[$field['key']] = [$field['name'], $field['type']];
                }

                $parents = array_keys($found);
            } while ($found !== []);

            $expected = self::jsonFields($json[$key]['fields']);
            ksort($expected);
            ksort($database);
            $this->assertNotSame([], $database, "{$label}: {$key} has fields");
            $this->assertSame($expected, $database, "{$label}: {$key} JSON fields = database fields");
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function contentLabels(): array
    {
        return self::labelsWith('content');
    }

    /**
     * The block posts load through the models, and the reusable block they
     * refer to is the wp_block the manifest names.
     *
     * @dataProvider contentLabels
     */
    #[DataProvider('contentLabels')]
    public function test_content_posts_load_through_the_models(string $label): void
    {
        $fixture = $this->fixture($label);
        $content = $fixture->manifest()['content'];
        $this->assertIsArray($content);
        $this->assertIsArray($content['post_ids']);

        Database::reset();
        Database::connect($this->connectionParams($fixture));

        try {
            $blocks = Post::query()->where('post_name', 'pb-blocks')->first();
            $this->assertInstanceOf(Post::class, $blocks, "{$label}: pb-blocks");
            $this->assertSame($content['post_ids']['pb-blocks'], $blocks->ID);
            $this->assertStringContainsString('<!-- wp:block {"ref":'.$content['reusable_block_id'].'} /-->', (string) $blocks->post_content);

            $reusable = Post::query()->find($content['reusable_block_id']);
            $this->assertInstanceOf(Post::class, $reusable, "{$label}: reusable block");
            $this->assertSame('wp_block', $reusable->post_type);
            $this->assertSame('pb-reusable', $reusable->post_name);

            foreach ($content['post_ids'] as $slug => $id) {
                $this->assertIsInt($id, "{$label}: {$slug} id");
                $this->assertSame($slug, Post::query()->find($id)?->post_name, "{$label}: {$slug}");
            }
        } finally {
            Database::reset();
        }
    }

    /**
     * The recorded path lookups and excerpts load, and every path lookup
     * names a seeded path item of the manifest (or nothing).
     *
     * @dataProvider contentLabels
     */
    #[DataProvider('contentLabels')]
    public function test_content_paths_and_excerpts_are_recorded(string $label): void
    {
        $content = $this->fixture($label)->manifest()['content'];
        $this->assertIsArray($content);
        $this->assertIsArray($content['path_ids'] ?? null, "{$label}: path_ids");
        $pathIds = array_values($content['path_ids']);

        $paths = $this->contentSamples('paths.json');
        $this->assertGreaterThanOrEqual(14, count($paths), 'paths.json samples');
        $this->assertSameSize($paths, array_unique(array_column($paths, 'name')), 'paths.json sample names are unique');

        foreach ($paths as $sample) {
            $this->assertIsString($sample['name']);
            $this->assertIsString($sample['path'], "{$sample['name']}: path");
            $this->assertIsString($sample['type'], "{$sample['name']}: type");
            $this->assertArrayHasKey('expected_id', $sample, $sample['name']);

            if ($sample['expected_id'] !== null) {
                $this->assertContains($sample['expected_id'], $pathIds, "{$sample['name']}: a manifest path item");
            }
        }

        $excerpts = $this->contentSamples('excerpts.json');
        $this->assertGreaterThanOrEqual(11, count($excerpts), 'excerpts.json samples');
        $this->assertSameSize($excerpts, array_unique(array_column($excerpts, 'name')), 'excerpts.json sample names are unique');
        $registered = $this->contentData('excerpts.json')['registered_shortcodes'] ?? null;
        $this->assertIsArray($registered, 'excerpts.json registered_shortcodes');
        $this->assertContains('pb_excerpt_box', $registered, 'excerpts.json registered_shortcodes');

        foreach ($registered as $tag) {
            $this->assertIsString($tag, 'excerpts.json registered shortcode');
        }

        foreach ($excerpts as $sample) {
            $this->assertIsString($sample['name']);
            $this->assertIsString($sample['post_content'], "{$sample['name']}: post_content");
            $this->assertIsString($sample['post_excerpt'], "{$sample['name']}: post_excerpt");
            $this->assertIsInt($sample['length'], "{$sample['name']}: length");
            $this->assertIsString($sample['output'], "{$sample['name']}: output");

            if (array_key_exists('divergent', $sample)) {
                $this->assertIsString($sample['divergent'], "{$sample['name']}: divergent reason");
            }
        }
    }

    /**
     * The recorded password posts are in the fixture with the stored value
     * the recording names, and hasPassword() gives WordPress's answer.
     *
     * @dataProvider contentLabels
     */
    #[DataProvider('contentLabels')]
    public function test_content_password_posts_match_the_recording(string $label): void
    {
        $fixture = $this->fixture($label);
        $content = $fixture->manifest()['content'];
        $this->assertIsArray($content);

        $samples = $this->contentSamples('passwords.json');
        $this->assertSame(['none', 'zero', 'abc'], array_column($samples, 'name'));

        Database::reset();
        Database::connect($this->connectionParams($fixture));

        try {
            foreach ($samples as $sample) {
                $this->assertIsString($sample['slug'], "{$sample['name']}: slug");
                $this->assertIsString($sample['stored'], "{$sample['name']}: stored");
                $this->assertIsBool($sample['required'], "{$sample['name']}: required");

                $post = Post::query()->find($content['post_ids'][$sample['slug']] ?? null);
                $this->assertInstanceOf(Post::class, $post, "{$label}: {$sample['slug']}");
                $this->assertSame($sample['stored'], $post->getAttribute('post_password'), "{$label}: {$sample['slug']} post_password");
                $this->assertSame($sample['required'], $post->hasPassword(), "{$label}: {$sample['slug']} hasPassword()");
            }
        } finally {
            Database::reset();
        }
    }

    /**
     * The samples of a recorded file in tests/fixtures/content.
     *
     * @return list<array<string, mixed>>
     */
    private function contentSamples(string $file): array
    {
        $data = $this->contentData($file);
        $this->assertIsArray($data['samples'] ?? null, "{$file}: samples");

        /** @var list<array<string, mixed>> $samples */
        $samples = $data['samples'];

        return $samples;
    }

    /**
     * A recorded file in tests/fixtures/content, decoded.
     *
     * @return array<string, mixed>
     */
    private function contentData(string $file): array
    {
        $path = dirname(__DIR__).'/fixtures/content/'.$file;
        $this->assertFileExists($path);
        $text = (string) file_get_contents($path);
        $this->assertStringNotContainsString("\r", $text, "{$file}: LF line endings");
        $data = json_decode($text, true);
        $this->assertIsArray($data, "{$file}: valid JSON");
        $this->assertIsString($data['wordpress'] ?? null, "{$file}: WordPress version");

        /** @var array<string, mixed> $data */
        return $data;
    }
}
