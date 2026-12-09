<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel\Auth;

use Closure;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Laravel\TestCase;

/**
 * @group TC-070
 */
#[Group('TC-070')]
class ProviderRegistrationTest extends TestCase
{
    private static bool $corcelAliases = false;

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$corcelAliases = false;
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('pressbridge.compat.corcel_aliases', self::$corcelAliases);
        $app['config']->set('auth.providers.wp', ['driver' => 'pressbridge']);
        $app['config']->set('auth.providers.legacy', ['driver' => 'corcel']);
    }

    public function test_the_pressbridge_driver_creates_the_provider(): void
    {
        $this->app['config']->set('auth.providers.users', ['driver' => 'pressbridge']);

        $this->assertInstanceOf(AuthUserProvider::class, Auth::createUserProvider('users'));
        $this->assertInstanceOf(AuthUserProvider::class, Auth::createUserProvider('wp'));
    }

    public function test_the_corcel_driver_is_unknown_without_the_compat_flag(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Auth::createUserProvider('legacy');
    }

    public function test_the_corcel_driver_works_with_the_compat_flag(): void
    {
        self::$corcelAliases = true;
        $this->refreshApplication();

        $this->assertInstanceOf(AuthUserProvider::class, Auth::createUserProvider('legacy'));
    }

    public function test_the_provider_config_reaches_the_provider(): void
    {
        $this->app['config']->set('auth.providers.users', ['driver' => 'pressbridge', 'model' => \stdClass::class]);

        $this->expectException(InvalidArgumentException::class);

        Auth::createUserProvider('users');
    }

    public function test_without_auth_nothing_is_resolved_or_bound(): void
    {
        // A bare container: no auth binding, no foundation application, not a console run.
        $app = new class extends Container
        {
            public function runningInConsole(): bool
            {
                return false;
            }
        };
        $app->instance('config', new Repository([]));

        $provider = new PressBridgeServiceProvider($app);
        $provider->register();
        $provider->boot();

        $this->assertFalse($app->bound('auth'));
        $this->assertFalse($app->resolved('auth'));

        // An auth manager bound later still gets the driver once it resolves.
        $fake = new class
        {
            /** @var array<string, Closure> */
            public array $drivers = [];

            public function provider(string $name, Closure $callback): void
            {
                $this->drivers[$name] = $callback;
            }
        };
        $app->singleton('auth', static fn () => $fake);
        $app->make('auth');

        $this->assertSame(['pressbridge'], array_keys($fake->drivers));
        $this->assertInstanceOf(AuthUserProvider::class, ($fake->drivers['pressbridge'])($app, []));
    }
}
