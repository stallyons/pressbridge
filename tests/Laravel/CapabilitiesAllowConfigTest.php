<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Database\Connection;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\RuntimeCapabilities;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;

class CapabilitiesAllowConfigTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.connections.wp', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']);
        $app['config']->set('pressbridge.connection', 'wp');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo);
        $capabilities = ['read' => true, 'do_not_allow' => true];

        foreach (array_merge(RuntimeCapabilities::RUNTIME, RuntimeCapabilities::MULTISITE_DENIED) as $capability) {
            $capabilities[$capability] = true;
        }

        $pdo->prepare('INSERT INTO wp_options (option_name, option_value) VALUES (?, ?)')->execute([
            'wp_user_roles',
            serialize(['administrator' => ['name' => 'Administrator', 'capabilities' => $capabilities]]),
        ]);
        $pdo->exec("INSERT INTO wp_users (ID, user_login) VALUES (1, 'admin')");
        $pdo->prepare('INSERT INTO wp_usermeta (user_id, meta_key, meta_value) VALUES (1, ?, ?)')
            ->execute(['wp_capabilities', serialize(['administrator' => true])]);
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->app['db']->connection('wp');

        return $connection;
    }

    public function test_runtime_capabilities_are_denied_by_default(): void
    {
        $this->assertSame([], config('pressbridge.capabilities.allow'));
        $user = User::findOrFail(1);

        foreach (RuntimeCapabilities::RUNTIME as $capability) {
            $this->assertFalse($user->hasCapability($capability), $capability);
        }

        $this->assertTrue($user->hasCapability('read'));
    }

    public function test_allowed_runtime_capabilities_follow_the_stored_grant(): void
    {
        config(['pressbridge.capabilities.allow' => ['unfiltered_html', 'edit_files', 'do_not_allow', 'edit_users', 42]]);
        $user = User::findOrFail(1);

        $this->assertTrue($user->hasCapability('unfiltered_html'));
        $this->assertTrue($user->hasCapability('edit_files'));
        $this->assertFalse($user->hasCapability('install_plugins'));
        $this->assertFalse($user->hasCapability('do_not_allow'));
        $this->assertTrue($user->hasCapability('edit_users'));
    }

    public function test_allow_list_only_restores_what_was_granted(): void
    {
        config(['pressbridge.capabilities.allow' => ['update_core']]);
        $this->db()->table('usermeta')->where('meta_key', 'wp_capabilities')
            ->update(['meta_value' => serialize(['administrator' => true, 'update_core' => false])]);

        $this->assertFalse(User::findOrFail(1)->hasCapability('update_core'));
    }

    public function test_multisite_deny_wins_over_the_allow_list(): void
    {
        config(['pressbridge.capabilities.allow' => ['unfiltered_html', 'install_plugins', 'edit_files']]);
        $this->db()->getPdo()->exec("CREATE TABLE wp_blogs (blog_id INTEGER PRIMARY KEY, domain TEXT NOT NULL DEFAULT '')");
        $user = User::findOrFail(1);

        $this->assertFalse($user->hasCapability('unfiltered_html'));
        $this->assertFalse($user->hasCapability('install_plugins'));
        $this->assertFalse($user->hasCapability('edit_users'));
        $this->assertTrue($user->hasCapability('edit_files'));
    }
}
