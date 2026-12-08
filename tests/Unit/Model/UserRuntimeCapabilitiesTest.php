<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\RuntimeCapabilities;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Capabilities WordPress decides at run time (constants, server checks,
 * multisite) are denied, whatever the stored role or user grant says.
 */
class UserRuntimeCapabilitiesTest extends TestCase
{
    private Capsule $capsule;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->connection = $this->capsule->getConnection('wordpress');
        WordPressSchema::create($this->connection->getPdo());
        $this->roles($this->connection, 'wp_', ['administrator' => $this->everything()]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * A role named "administrator" granting every listed capability.
     *
     * @return array{name: string, capabilities: array<string, bool>}
     */
    private function everything(): array
    {
        $capabilities = ['read' => true, 'edit_posts' => true, 'manage_options' => true, 'list_users' => true, 'level_10' => true];

        foreach (array_merge(RuntimeCapabilities::ALWAYS_DENIED, RuntimeCapabilities::RUNTIME, RuntimeCapabilities::MULTISITE_DENIED) as $capability) {
            $capabilities[$capability] = true;
        }

        return ['name' => 'Administrator', 'capabilities' => $capabilities];
    }

    /**
     * @param  array<string, array{name: string, capabilities: array<string, bool>}>  $roles
     */
    private function roles(Connection $connection, string $prefix, array $roles): void
    {
        $connection->getPdo()->prepare("INSERT INTO {$prefix}options (option_name, option_value) VALUES (?, ?)")
            ->execute([$prefix.'user_roles', serialize($roles)]);
    }

    /**
     * @param  array<string, bool>  $entries
     */
    private function user(Connection $connection, string $prefix, int $id, array $entries): void
    {
        $pdo = $connection->getPdo();
        $pdo->prepare("INSERT INTO {$prefix}users (ID, user_login) VALUES (?, ?)")->execute([$id, 'user'.$id]);
        $pdo->prepare("INSERT INTO {$prefix}usermeta (user_id, meta_key, meta_value) VALUES (?, ?, ?)")
            ->execute([$id, $prefix.'capabilities', serialize($entries)]);
    }

    private function blogsTable(Connection $connection, string $table): void
    {
        $connection->getPdo()->exec("CREATE TABLE {$table} (blog_id INTEGER PRIMARY KEY, domain TEXT NOT NULL DEFAULT '')");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function runtimeCapabilities(): array
    {
        $cases = [];

        foreach (RuntimeCapabilities::RUNTIME as $capability) {
            $cases[$capability] = [$capability];
        }

        return $cases;
    }

    public function test_do_not_allow_is_always_denied(): void
    {
        $this->user($this->connection, 'wp_', 1, ['administrator' => true, 'do_not_allow' => true]);
        $user = User::findOrFail(1);

        $this->assertFalse($user->hasCapability('do_not_allow'));
        $this->assertFalse($user->capabilities()['do_not_allow']);
    }

    /**
     * @dataProvider runtimeCapabilities
     */
    #[DataProvider('runtimeCapabilities')]
    public function test_runtime_capability_is_denied_without_config(string $capability): void
    {
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);
        $this->user($this->connection, 'wp_', 2, [$capability => true]);

        $this->assertFalse(User::findOrFail(1)->hasCapability($capability));
        $this->assertFalse(User::findOrFail(2)->hasCapability($capability));
    }

    public function test_runtime_lists_match_the_documented_sets(): void
    {
        $this->assertSame(['do_not_allow'], RuntimeCapabilities::ALWAYS_DENIED);
        $this->assertSame([
            'unfiltered_upload', 'unfiltered_html', 'edit_files', 'edit_plugins', 'edit_themes',
            'install_plugins', 'install_themes', 'update_plugins', 'update_themes', 'delete_plugins',
            'delete_themes', 'update_core', 'install_languages', 'update_languages',
        ], RuntimeCapabilities::RUNTIME);
        $this->assertSame([
            'edit_users', 'delete_users', 'create_users', 'unfiltered_html', 'install_plugins',
            'delete_plugins', 'edit_plugins', 'install_themes', 'delete_themes', 'edit_themes',
            'update_plugins', 'update_themes', 'update_core',
        ], RuntimeCapabilities::MULTISITE_DENIED);
    }

    public function test_other_capabilities_and_role_names_are_unaffected_on_a_single_site(): void
    {
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);
        $user = User::findOrFail(1);

        foreach (['read', 'edit_posts', 'manage_options', 'level_10', 'administrator', 'edit_users', 'create_users', 'delete_users'] as $capability) {
            $this->assertTrue($user->hasCapability($capability), $capability);
        }

        $this->assertSame(['administrator'], $user->roles());
        $this->assertTrue($user->hasRole('administrator'));
    }

    public function test_multisite_set_is_denied_on_a_network_site(): void
    {
        WordPressSchema::create($this->connection->getPdo(), 'wp_2_');
        $this->blogsTable($this->connection, 'wp_blogs');
        $this->roles($this->connection, 'wp_2_', ['administrator' => $this->everything()]);
        $this->user($this->connection, 'wp_2_', 1, ['administrator' => true, 'edit_users' => true]);

        $user = (new User)->setTablePrefix('wp_2_')->newQuery()->findOrFail(1);

        foreach (RuntimeCapabilities::MULTISITE_DENIED as $capability) {
            $this->assertFalse($user->hasCapability($capability), $capability);
        }

        foreach (['read', 'manage_options', 'list_users', 'level_10', 'administrator'] as $capability) {
            $this->assertTrue($user->hasCapability($capability), $capability);
        }

        $this->assertSame(['administrator'], $user->roles());
    }

    public function test_main_site_of_a_network_is_multisite(): void
    {
        $this->blogsTable($this->connection, 'wp_blogs');
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);

        $this->assertFalse(User::findOrFail(1)->hasCapability('edit_users'));
    }

    public function test_multisite_is_detected_when_the_connection_carries_the_site_prefix(): void
    {
        $site = Database::connect(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_2_'], 'site2')->getConnection('site2');
        WordPressSchema::create($site->getPdo(), 'wp_2_');
        $this->blogsTable($site, 'wp_blogs');
        $this->roles($site, 'wp_2_', ['administrator' => $this->everything()]);
        $this->user($site, 'wp_2_', 1, ['administrator' => true]);

        $user = (new User)->setConnection('site2')->newQuery()->findOrFail(1);

        $this->assertFalse($user->hasCapability('edit_users'));
        $this->assertTrue($user->hasCapability('list_users'));

        // The lookup outside the connection's prefix leaves the connection as it was.
        $this->assertSame('wp_2_', $site->getTablePrefix());
        $this->assertSame(1, $site->table('users')->count());
    }

    public function test_main_site_whose_prefix_ends_in_digits_is_multisite(): void
    {
        // wp2_ could be site 2 of a "wp" network or the main site of a "wp2_" one; either blogs table counts.
        WordPressSchema::create($this->connection->getPdo(), 'wp2_');
        $this->blogsTable($this->connection, 'wp2_blogs');
        $this->roles($this->connection, 'wp2_', ['administrator' => $this->everything()]);
        $this->user($this->connection, 'wp2_', 1, ['administrator' => true]);

        $this->assertFalse((new User)->setTablePrefix('wp2_')->newQuery()->findOrFail(1)->hasCapability('edit_users'));
    }

    public function test_a_blogs_table_under_another_base_prefix_is_not_multisite(): void
    {
        $this->blogsTable($this->connection, 'other_blogs');
        $this->blogsTable($this->connection, 'wp_2_blogs');
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);

        $this->assertTrue(User::findOrFail(1)->hasCapability('edit_users'));
    }

    public function test_multisite_detection_is_memoized_per_connection_and_base_prefix(): void
    {
        WordPressSchema::create($this->connection->getPdo(), 'wp_2_');
        $this->blogsTable($this->connection, 'wp_blogs');
        $this->roles($this->connection, 'wp_2_', ['administrator' => $this->everything()]);
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);
        $this->user($this->connection, 'wp_2_', 1, ['administrator' => true]);

        $this->assertFalse(User::findOrFail(1)->hasCapability('edit_users'));
        $this->connection->enableQueryLog();

        // The same connection and base prefix (wp_2_ is a site of wp_) asks no more.
        $this->assertFalse(User::findOrFail(1)->hasCapability('edit_users'));
        $this->assertFalse((new User)->setTablePrefix('wp_2_')->newQuery()->findOrFail(1)->hasCapability('edit_users'));

        $this->assertSame([], $this->schemaQueries());
    }

    public function test_multisite_detection_is_not_shared_across_base_prefixes(): void
    {
        $this->user($this->connection, 'wp_', 1, ['administrator' => true]);
        $this->assertTrue(User::findOrFail(1)->hasCapability('edit_users'));

        WordPressSchema::create($this->connection->getPdo(), 'net_');
        $this->blogsTable($this->connection, 'net_blogs');
        $this->roles($this->connection, 'net_', ['administrator' => $this->everything()]);
        $this->user($this->connection, 'net_', 1, ['administrator' => true]);

        $this->assertFalse((new User)->setTablePrefix('net_')->newQuery()->findOrFail(1)->hasCapability('edit_users'));
    }

    public function test_no_detection_query_without_a_multisite_capability(): void
    {
        $this->user($this->connection, 'wp_', 1, ['subscriber' => true, 'read' => true]);
        $user = User::findOrFail(1);
        $user->roleDefinitions();
        $this->connection->enableQueryLog();

        $this->assertTrue($user->hasCapability('read'));
        $this->assertSame([], $this->schemaQueries());
    }

    public function test_base_prefix_strips_a_trailing_site_number(): void
    {
        $this->assertSame('wp_', RuntimeCapabilities::basePrefix('wp_'));
        $this->assertSame('wp_', RuntimeCapabilities::basePrefix('wp_2_'));
        $this->assertSame('wp_', RuntimeCapabilities::basePrefix('wp_123_'));
        $this->assertSame('my_wp_', RuntimeCapabilities::basePrefix('my_wp_7_'));
        $this->assertSame('wp', RuntimeCapabilities::basePrefix('wp2_'));
        $this->assertSame('', RuntimeCapabilities::basePrefix(''));
        $this->assertSame('', RuntimeCapabilities::basePrefix('2_'));
    }

    /**
     * @return list<string>
     */
    private function schemaQueries(): array
    {
        $queries = [];

        foreach ($this->connection->getQueryLog() as $query) {
            if (str_contains((string) $query['query'], 'sqlite_master') || str_contains((string) $query['query'], 'blogs')) {
                $queries[] = (string) $query['query'];
            }
        }

        return $queries;
    }
}
