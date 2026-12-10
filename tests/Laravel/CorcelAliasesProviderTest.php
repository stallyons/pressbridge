<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;

/**
 * The provider registers the Corcel class aliases when compat.corcel_aliases is on.
 */
class CorcelAliasesProviderTest extends TestCase
{
    private const WARNING = PressBridgeServiceProvider::CORCEL_INSTALLED_WARNING;

    private static bool $aliases = false;

    private static bool $corcelInstalled = false;

    /** @var list<string> */
    private static array $warnings = [];

    protected function tearDown(): void
    {
        parent::tearDown();
        CorcelAliases::detectUsing(null);
        self::$aliases = false;
        self::$corcelInstalled = false;
        self::$warnings = [];
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('pressbridge', ['compat' => ['corcel_aliases' => self::$aliases]]);
        $app['config']->set('auth.providers.legacy', ['driver' => 'corcel']);

        $installed = self::$corcelInstalled;
        CorcelAliases::detectUsing(static fn (): bool => $installed);

        /** @var LogManager&MockInterface $log */
        $log = Mockery::mock(LogManager::class);
        $log->shouldReceive('warning')->andReturnUsing(function ($message): void {
            self::$warnings[] = (string) $message;
        });
        $log->shouldReceive('info');
        $app->instance('log', $log);
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_aliases_register_when_the_switch_is_on(): void
    {
        self::$aliases = true;
        $this->refreshApplication();

        $this->assertInstanceOf(Post::class, new \Corcel\Model\Post);
        $this->assertTrue(trait_exists('Corcel\Concerns\MetaFields'));
        $this->assertTrue(class_exists('Corcel\Acf\AdvancedCustomFields'));
        $this->assertSame(AdvancedCustomFields::class, (new ReflectionClass('Corcel\Acf\AdvancedCustomFields'))->getName());
        $this->assertTrue(trait_exists('Corcel\Concerns\AdvancedCustomFields'));
        $this->assertSame([], self::$warnings);
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_aliases_are_not_registered_when_the_switch_is_off(): void
    {
        $this->refreshApplication();

        $this->assertFalse(class_exists('Corcel\Model\Post'));
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_aliases_register_with_cached_config(): void
    {
        $app = new class(sys_get_temp_dir()) extends Application
        {
            public function configurationIsCached()
            {
                return true;
            }
        };
        $app->instance('config', new Repository(['pressbridge' => ['compat' => ['corcel_aliases' => true]]]));

        (new PressBridgeServiceProvider($app))->register();

        // The cached config is left alone, and the aliases still work.
        $this->assertSame(['compat' => ['corcel_aliases' => true]], $app->make('config')->get('pressbridge'));
        $this->assertInstanceOf(Post::class, new \Corcel\Model\Post);
    }

    /**
     * @group TC-010
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[Group('TC-010')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_nothing_is_aliased_and_a_warning_is_logged_when_corcel_is_installed(): void
    {
        self::$aliases = true;
        self::$corcelInstalled = true;
        $this->refreshApplication();

        $this->assertFalse(class_exists('Corcel\Model\Post'));
        $this->assertSame([self::WARNING], self::$warnings);
        $this->assertStringContainsString('Remove jgrossi/corcel ', self::WARNING);

        $this->expectException(InvalidArgumentException::class);
        Auth::createUserProvider('legacy');
    }

    /**
     * @group TC-010
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[Group('TC-010')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_no_warning_outside_the_console(): void
    {
        $app = new class(sys_get_temp_dir()) extends Application
        {
            public function runningInConsole()
            {
                return false;
            }
        };
        $app->instance('config', new Repository(['pressbridge' => ['compat' => ['corcel_aliases' => true]]]));
        CorcelAliases::detectUsing(static fn (): bool => true);

        /** @var LogManager&MockInterface $log */
        $log = Mockery::mock(LogManager::class);
        $log->shouldReceive('warning')->andReturnUsing(function ($message): void {
            self::$warnings[] = (string) $message;
        });
        $app->instance('log', $log);

        $provider = new PressBridgeServiceProvider($app);
        $provider->register();
        $provider->boot();

        $this->assertFalse(class_exists('Corcel\Model\Post'));
        $this->assertSame([], self::$warnings);
    }

    /**
     * @group TC-010
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[Group('TC-010')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_no_warning_when_the_switch_is_off(): void
    {
        self::$corcelInstalled = true;
        $this->refreshApplication();

        $this->assertSame([], self::$warnings);
    }
}
