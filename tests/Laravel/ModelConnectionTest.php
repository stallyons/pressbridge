<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Exceptions\ConnectionNotConfigured;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\Models\TestPost;

class ModelConnectionTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('pressbridge.connection', 'wp2');
    }

    public function test_models_use_the_configured_connection(): void
    {
        $this->assertSame('wp2', (new TestPost)->getConnectionName());
    }

    /**
     * @group TC-005
     */
    #[Group('TC-005')]
    public function test_missing_configured_connection_gives_a_clear_error(): void
    {
        $this->expectException(ConnectionNotConfigured::class);
        $this->expectExceptionMessage('PressBridge connection [wp2] is not defined in config/database.php.');

        TestPost::query()->first();
    }

    public function test_configured_connection_is_used_for_queries(): void
    {
        $this->app['config']->set('database.connections.wp2', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => 'wp_',
        ]);
        $this->app['db']->connection('wp2')->getPdo()->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_title TEXT)');
        $this->app['db']->connection('wp2')->getPdo()->exec("INSERT INTO wp_posts VALUES (1, 'from wp2')");

        $this->assertSame('from wp2', TestPost::query()->value('post_title'));
    }

    public function test_null_connection_uses_the_app_default_connection_like_corcel(): void
    {
        // An in-memory default connection, so the table never lands in a shared
        // database (on Laravel 9/10 Testbench's default is MySQL when DB_* is set).
        $this->app['config']->set('database.connections.app_default', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $this->app['config']->set('database.default', 'app_default');
        $this->app['config']->set('pressbridge.connection', null);
        $this->app['db']->connection()->getPdo()->exec('CREATE TABLE posts (ID INTEGER PRIMARY KEY, post_title TEXT)');
        $this->app['db']->connection()->getPdo()->exec("INSERT INTO posts VALUES (1, 'from default')");

        $this->assertNull((new TestPost)->getConnectionName());
        $this->assertSame('from default', TestPost::query()->value('post_title'));
    }
}
