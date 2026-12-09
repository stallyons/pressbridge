<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Diagnostics;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Diagnostics\Check;
use Stallyons\PressBridge\Diagnostics\Doctor;
use Stallyons\PressBridge\Diagnostics\Report;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The doctor's checks, run against SQLite.
 */
class DoctorTest extends TestCase
{
    private const NETWORK_TABLES = ['blogs', 'blogmeta', 'site', 'sitemeta', 'signups', 'registration_log'];

    private Capsule $capsule;

    private bool $configured = false;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->createSite('wp_');
    }

    protected function tearDown(): void
    {
        if ($this->configured) {
            $container = Container::getInstance();
            $container->forgetInstance('config');
            unset($container['config']);
        }

        CorcelAliases::detectUsing(null);
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        Database::reset();
        parent::tearDown();
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function createSite(string $prefix, string $connection = 'wordpress'): void
    {
        $pdo = $this->db($connection)->getPdo();
        WordPressSchema::create($pdo, $prefix);
        $pdo->exec("CREATE TABLE {$prefix}links (link_id INTEGER PRIMARY KEY AUTOINCREMENT, link_url TEXT NOT NULL DEFAULT '')");
    }

    private function createNetworkTables(string $prefix, string $connection = 'wordpress'): void
    {
        foreach (self::NETWORK_TABLES as $table) {
            $this->db($connection)->getPdo()->exec("CREATE TABLE {$prefix}{$table} (id INTEGER PRIMARY KEY AUTOINCREMENT)");
        }
    }

    /**
     * @param  array<string, mixed>  $pressbridge
     */
    private function configure(array $pressbridge): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => $pressbridge]));
        $this->configured = true;
    }

    private function option(string $name, string $value, string $table = 'options'): void
    {
        $this->db()->table($table)->insert(['option_name' => $name, 'option_value' => $value]);
    }

    private function user(string $login, string $pass, string $email = ''): void
    {
        $this->db()->table('users')->insert(['user_login' => $login, 'user_pass' => $pass, 'user_email' => $email]);
    }

    private function check(Report $report, string $name): Check
    {
        foreach ($report->checks() as $check) {
            if ($check->name() === $name) {
                return $check;
            }
        }

        self::fail('No check named '.$name);
    }

    private function render(Report $report): string
    {
        $lines = [];

        foreach ($report->checks() as $check) {
            $lines[] = $check->name().' | '.$check->status().' | '.$check->detail();
        }

        return implode("\n", $lines);
    }

    public function test_the_checks_come_in_a_fixed_order(): void
    {
        $names = array_map(static fn (Check $check): string => $check->name(), (new Doctor)->run()->checks());

        $this->assertSame(
            ['Connection', 'Table prefix', 'Core tables', 'Multisite', 'WordPress', 'ACF', 'WooCommerce', 'Password hashes', 'Corcel aliases'],
            $names
        );
    }

    public function test_a_healthy_single_site_passes(): void
    {
        $report = (new Doctor)->run();

        $this->assertTrue($report->passed());
        $this->assertSame(Check::OK, $this->check($report, 'Connection')->status());
        $this->assertMatchesRegularExpression('/^wordpress \(sqlite\), \d+(\.\d+)? ms$/', $this->check($report, 'Connection')->detail());
        $this->assertSame('wp_', $this->check($report, 'Table prefix')->detail());
        $this->assertSame(Check::OK, $this->check($report, 'Core tables')->status());
        $this->assertSame('12 of 12 found', $this->check($report, 'Core tables')->detail());
        $this->assertSame(Check::INFO, $this->check($report, 'Multisite')->status());
        $this->assertSame('no', $this->check($report, 'Multisite')->detail());
    }

    public function test_a_named_connection_is_used(): void
    {
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'site_'], 'other');
        $this->createSite('site_', 'other');

        $report = (new Doctor)->run('other');

        $this->assertStringStartsWith('other (sqlite), ', $this->check($report, 'Connection')->detail());
        $this->assertSame('site_', $this->check($report, 'Table prefix')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_a_missing_core_table_fails(): void
    {
        $this->db()->getPdo()->exec('DROP TABLE wp_links');
        $this->db()->getPdo()->exec('DROP TABLE wp_termmeta');

        $report = (new Doctor)->run();

        $this->assertSame(Check::FAIL, $this->check($report, 'Core tables')->status());
        $this->assertSame('missing or unreadable: wp_termmeta, wp_links', $this->check($report, 'Core tables')->detail());
        $this->assertFalse($report->passed());
    }

    public function test_the_main_site_of_a_network_reports_multisite(): void
    {
        $this->createNetworkTables('wp_');

        $report = (new Doctor)->run();

        $this->assertSame('yes (network tables: 6 of 6 found)', $this->check($report, 'Multisite')->detail());
        $this->assertSame('wp_', $this->check($report, 'Table prefix')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_missing_network_tables_and_blog_versions_are_only_reported(): void
    {
        $this->createNetworkTables('wp_');
        $this->db()->getPdo()->exec('DROP TABLE wp_signups');
        $this->db()->getPdo()->exec('CREATE TABLE wp_blog_versions (blog_id INTEGER PRIMARY KEY)');

        $report = (new Doctor)->run();

        $this->assertSame(Check::INFO, $this->check($report, 'Multisite')->status());
        $this->assertSame('yes (network tables missing: wp_signups; wp_blog_versions found)', $this->check($report, 'Multisite')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_a_sub_site_prefix_finds_users_and_network_tables_at_the_base_prefix(): void
    {
        $this->createNetworkTables('wp_');
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_2_'], 'sub');
        $this->createSite('wp_', 'sub');
        $this->createNetworkTables('wp_', 'sub');
        $this->createSite('wp_2_', 'sub');
        $pdo = $this->db('sub')->getPdo();
        $pdo->exec('DROP TABLE wp_2_users');
        $pdo->exec('DROP TABLE wp_2_usermeta');
        $pdo->exec("INSERT INTO wp_users (user_login, user_pass) VALUES ('net', '\$P\$Babcdefghijklmnopqrstuvwxyz012')");

        $report = (new Doctor)->run('sub');

        $this->assertSame('wp_2_ (sub-site; users and network tables use wp_)', $this->check($report, 'Table prefix')->detail());
        $this->assertSame(Check::OK, $this->check($report, 'Core tables')->status());
        $this->assertSame('12 of 12 found', $this->check($report, 'Core tables')->detail());
        $this->assertSame('yes (network tables: 6 of 6 found)', $this->check($report, 'Multisite')->detail());
        $this->assertStringContainsString('phpass 1', $this->check($report, 'Password hashes')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_a_numbered_prefix_without_a_network_is_not_a_sub_site(): void
    {
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'shop_7_'], 'numbered');
        $this->createSite('shop_7_', 'numbered');

        $report = (new Doctor)->run('numbered');

        $this->assertSame('shop_7_', $this->check($report, 'Table prefix')->detail());
        $this->assertSame('no', $this->check($report, 'Multisite')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_wordpress_signals_are_reported(): void
    {
        $this->option('db_version', '60421');
        $this->user('a', '$wp$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234');
        $this->configure(['auth' => ['wordpress_version' => '6.8']]);

        $check = $this->check((new Doctor)->run(), 'WordPress');

        $this->assertSame(Check::OK, $check->status());
        $this->assertSame('db_version 60421; wp-bcrypt hashes: yes; auth.wordpress_version: 6.8', $check->detail());
    }

    public function test_odd_option_and_config_values_are_not_printed(): void
    {
        $this->option('db_version', 'leak-me-1');
        $this->option('woocommerce_version', 'leak-me-2');
        $this->configure(['auth' => ['wordpress_version' => 'leak-me-3'], 'woocommerce' => ['order_storage' => 'leak-me-4']]);

        $output = $this->render((new Doctor)->run());

        $this->assertStringNotContainsString('leak-me', $output);
        $this->assertStringContainsString('db_version: not a number', $output);
        $this->assertStringContainsString('auth.wordpress_version: not a version number', $output);
        $this->assertStringContainsString('configured: invalid value', $output);
    }

    public function test_a_missing_db_version_warns(): void
    {
        $check = $this->check((new Doctor)->run(), 'WordPress');

        $this->assertSame(Check::WARN, $check->status());
        $this->assertSame('db_version: missing; wp-bcrypt hashes: no; auth.wordpress_version: not set', $check->detail());
    }

    /**
     * Review Focus 4: a plain site is information only.
     */
    public function test_no_woocommerce_and_no_acf_are_information_only(): void
    {
        $this->option('db_version', '60421');

        $report = (new Doctor)->run();

        $this->assertSame(Check::INFO, $this->check($report, 'ACF')->status());
        $this->assertSame('no field groups found; 0 field definitions', $this->check($report, 'ACF')->detail());
        $this->assertSame(Check::INFO, $this->check($report, 'WooCommerce')->status());
        $this->assertSame('not installed', $this->check($report, 'WooCommerce')->detail());
        $this->assertTrue($report->passed());
    }

    public function test_acf_field_groups_are_counted(): void
    {
        $this->db()->table('posts')->insert([['post_type' => 'acf-field-group'], ['post_type' => 'acf-field-group'], ['post_type' => 'acf-field']]);

        $check = $this->check((new Doctor)->run(), 'ACF');

        $this->assertSame(Check::INFO, $check->status());
        $this->assertSame('2 field groups; 0 field definitions', $check->detail());
    }

    public function test_acf_field_definitions_are_counted_from_every_source(): void
    {
        $this->db()->table('posts')->insert([
            ['ID' => 10, 'post_type' => 'acf-field-group', 'post_parent' => 0, 'post_name' => 'group_d', 'post_excerpt' => '', 'post_content' => ''],
            ['ID' => 11, 'post_type' => 'acf-field', 'post_parent' => 10, 'post_name' => 'field_d1', 'post_excerpt' => 'd1', 'post_content' => serialize(['type' => 'text'])],
            ['ID' => 12, 'post_type' => 'acf-field', 'post_parent' => 10, 'post_name' => 'field_d2', 'post_excerpt' => 'd2', 'post_content' => serialize(['type' => 'number'])],
        ]);
        Acf::registerFieldGroup(['key' => 'group_p', 'fields' => [['key' => 'field_p1', 'name' => 'p1', 'type' => 'text']]]);

        $check = $this->check((new Doctor)->run(), 'ACF');

        $this->assertSame(Check::INFO, $check->status());
        $this->assertSame('1 field group; 3 field definitions', $check->detail());
    }

    public function test_acf_json_folders_are_reported_and_a_missing_one_warns(): void
    {
        $found = dirname(__DIR__, 2).'/fixtures/acf/json';
        $this->configure(['acf' => ['json_paths' => [$found, $found.'/old-json']]]);

        $report = (new Doctor)->run();
        $check = $this->check($report, 'ACF');

        $this->assertSame(Check::WARN, $check->status());
        $this->assertMatchesRegularExpression('/^no field groups found; \d+ field definitions; json_paths: json found, old-json missing$/D', $check->detail());
        $this->assertStringNotContainsString(dirname(__DIR__, 2), $check->detail());
        $this->assertTrue($report->passed());
    }

    public function test_acf_json_folder_names_are_cleaned_and_all_found_is_information_only(): void
    {
        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf/json', "bad\nname/"]);

        $check = $this->check((new Doctor)->run(), 'ACF');

        $this->assertSame(Check::WARN, $check->status());
        $this->assertStringEndsWith('json_paths: json found, folder 2 missing', $check->detail());

        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf/json']);
        Acf::flush();

        $check = $this->check((new Doctor)->run(), 'ACF');

        $this->assertSame(Check::INFO, $check->status());
        $this->assertStringEndsWith('json_paths: json found', $check->detail());
    }

    public function test_woocommerce_storage_is_detected_and_configured(): void
    {
        $this->option('woocommerce_version', '9.4.0');
        $this->option('woocommerce_custom_orders_table_enabled', 'yes');
        $this->option('woocommerce_custom_orders_table_data_sync_enabled', 'yes');
        $this->configure(['woocommerce' => ['order_storage' => 'POSTS']]);

        $check = $this->check((new Doctor)->run(), 'WooCommerce');

        $this->assertSame(Check::INFO, $check->status());
        $this->assertSame('version 9.4.0; orders detected: hpos; configured: posts; sync: on', $check->detail());
    }

    public function test_woocommerce_defaults_to_posts_and_auto(): void
    {
        $this->option('woocommerce_version', '3.9.1');

        $check = $this->check((new Doctor)->run(), 'WooCommerce');

        $this->assertSame('version 3.9.1; orders detected: posts; configured: auto; sync: off', $check->detail());
    }

    public function test_woocommerce_options_are_read_per_site_and_nothing_is_written(): void
    {
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_2_'], 'sub');
        $this->createSite('wp_', 'sub');
        $this->createNetworkTables('wp_', 'sub');
        $this->createSite('wp_2_', 'sub');
        $this->db('sub')->table('options')->insert([
            ['option_name' => 'woocommerce_version', 'option_value' => '8.2.0'],
            ['option_name' => 'woocommerce_custom_orders_table_enabled', 'option_value' => 'yes'],
        ]);

        $queries = [];
        $this->db('sub')->listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower((string) $query->sql);
        });

        $check = $this->check((new Doctor)->run('sub'), 'WooCommerce');

        $this->assertSame('version 8.2.0; orders detected: hpos; configured: auto; sync: off', $check->detail());
        $this->assertNotEmpty($queries);

        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/^select /', $sql);
        }
    }

    /**
     * @group TC-011
     */
    #[Group('TC-011')]
    public function test_password_hash_formats_are_counted(): void
    {
        $this->user('wp1', '$wp$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234');
        $this->user('b1', '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234');
        $this->user('b2', '$2a$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234');
        $this->user('b3', '$2b$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234');
        $this->user('p1', '$P$Babcdefghijklmnopqrstuvwxyz012');
        $this->user('p2', '$H$9abcdefghijklmnopqrstuvwxyz012');
        $this->user('a1', '$argon2id$v=19$m=65536,t=4,p=1$c2FsdHNhbHQ$aGFzaGhhc2hoYXNo');
        $this->user('m1', md5('pw'));
        $this->user('e1', '');
        $this->user('o1', 'plain-text-password');
        $this->user('o2', '$unknown$'.str_repeat('a', 23));

        $check = $this->check((new Doctor)->run(), 'Password hashes');

        $this->assertSame(Check::WARN, $check->status());
        $this->assertSame('wp-bcrypt 1, bcrypt 3, phpass 2, argon2 1, md5 (legacy) 1, empty 1, other 2', $check->detail());
    }

    public function test_hash_counts_without_md5_or_other_are_ok(): void
    {
        $this->user('p1', '$P$Babcdefghijklmnopqrstuvwxyz012');
        $this->user('e1', '');

        $check = $this->check((new Doctor)->run(), 'Password hashes');

        $this->assertSame(Check::OK, $check->status());
        $this->assertSame('wp-bcrypt 0, bcrypt 0, phpass 1, argon2 0, md5 (legacy) 0, empty 1, other 0', $check->detail());
    }

    public function test_only_md5_warns(): void
    {
        $this->user('m1', md5('pw'));

        $this->assertSame(Check::WARN, $this->check((new Doctor)->run(), 'Password hashes')->status());
    }

    /**
     * @group TC-011
     */
    #[Group('TC-011')]
    public function test_no_hash_or_email_appears_in_the_report(): void
    {
        $users = [
            ['wp1', '$wp$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234', 'one@example.test'],
            ['p1', '$P$Babcdefghijklmnopqrstuvwxyz012', 'two@example.test'],
            ['m1', md5('pw'), 'three@example.test'],
            ['o1', 'plain-text-password', 'four@example.test'],
        ];

        foreach ($users as [$login, $pass, $email]) {
            $this->user($login, $pass, $email);
        }

        $output = $this->render((new Doctor)->run());

        foreach ($users as [, $pass, $email]) {
            $this->assertStringNotContainsString($pass, $output);
            $this->assertStringNotContainsString($email, $output);
        }
    }

    public function test_no_query_reads_a_users_row_into_php(): void
    {
        $this->createNetworkTables('wp_');
        $this->user('p1', '$P$Babcdefghijklmnopqrstuvwxyz012', 'one@example.test');

        $queries = [];
        $this->db()->listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower((string) $query->sql);
        });

        (new Doctor)->run();

        $this->assertNotEmpty($queries);

        foreach ($queries as $sql) {
            $this->assertStringNotContainsString('select *', $sql);
            $this->assertDoesNotMatchRegularExpression('/^select\s+"?user_pass/', $sql, 'A query selects user_pass: '.$sql);
        }
    }

    public function test_a_connection_that_cannot_open_fails_safely_and_skips_the_rest(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pb-secret-dir-'.bin2hex(random_bytes(4)).DIRECTORY_SEPARATOR.'secret.sqlite';
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => $path], 'broken');

        $report = (new Doctor)->run('broken');
        $connection = $this->check($report, 'Connection');

        $this->assertSame(Check::FAIL, $connection->status());
        $this->assertMatchesRegularExpression('/^[A-Za-z]+( \(code [A-Za-z0-9]+\))?: could not connect$/', $connection->detail());
        $this->assertStringNotContainsString('secret', $this->render($report));
        $this->assertFalse($report->passed());

        foreach ($report->checks() as $check) {
            if (in_array($check->name(), ['Connection', 'Corcel aliases'], true)) {
                continue;
            }

            $this->assertSame(Check::INFO, $check->status(), $check->name());
            $this->assertSame('skipped, no connection', $check->detail(), $check->name());
        }
    }

    public function test_an_unknown_connection_fails_safely(): void
    {
        $connection = $this->check((new Doctor)->run('nope-secret'), 'Connection');

        $this->assertSame(Check::FAIL, $connection->status());
        $this->assertSame('ConnectionNotConfigured: could not connect', $connection->detail());
    }

    public function test_a_failing_query_gives_a_safe_text(): void
    {
        $this->db()->getPdo()->exec('DROP TABLE wp_users');

        $report = (new Doctor)->run();
        $check = $this->check($report, 'Password hashes');

        $this->assertSame(Check::FAIL, $check->status());
        $this->assertMatchesRegularExpression('/^QueryException( \(code [A-Za-z0-9]+\))?: query failed$/', $check->detail());
        $this->assertStringNotContainsString('select', strtolower($this->render($report)));
        $this->assertFalse($report->passed());
    }

    public function test_corcel_aliases_are_off_without_config(): void
    {
        $check = $this->check((new Doctor)->run(), 'Corcel aliases');

        $this->assertSame(Check::INFO, $check->status());
        $this->assertSame('off', $check->detail());
    }

    public function test_corcel_aliases_on(): void
    {
        $this->configure(['compat' => ['corcel_aliases' => true]]);
        CorcelAliases::detectUsing(static fn (): bool => false);

        $check = $this->check((new Doctor)->run(), 'Corcel aliases');

        $this->assertSame(Check::OK, $check->status());
        $this->assertSame('on', $check->detail());
    }

    public function test_corcel_aliases_on_with_corcel_installed_warns(): void
    {
        $this->configure(['compat' => ['corcel_aliases' => 'true']]);
        CorcelAliases::detectUsing(static fn (): bool => true);

        $check = $this->check((new Doctor)->run(), 'Corcel aliases');

        $this->assertSame(Check::WARN, $check->status());
        $this->assertSame('on, but jgrossi/corcel is installed', $check->detail());
    }

    public function test_a_report_passes_only_without_failures(): void
    {
        $this->assertTrue((new Report([new Check('a', Check::OK, ''), new Check('b', Check::WARN, ''), new Check('c', Check::INFO, '')]))->passed());
        $this->assertFalse((new Report([new Check('a', Check::OK, ''), new Check('b', Check::FAIL, '')]))->passed());
    }
}
