<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Log\LogManager;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;

/**
 * The provider reads config/corcel.php when the app has no config/pressbridge.php.
 */
class CorcelFallbackProviderTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private static ?array $corcel = null;

    /** @var array<string, mixed>|null */
    private static ?array $pressbridge = null;

    /** @var list<string> */
    private static array $infoLines = [];

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$corcel = null;
        self::$pressbridge = null;
        self::$infoLines = [];
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    /**
     * Runs before package providers register, like a real app's config files.
     */
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        if (self::$corcel !== null) {
            $app['config']->set('corcel', self::$corcel);
        }

        if (self::$pressbridge !== null) {
            $app['config']->set('pressbridge', self::$pressbridge);
        }

        /** @var LogManager&MockInterface $log */
        $log = Mockery::mock(LogManager::class);
        $log->shouldReceive('info')->andReturnUsing(function ($message): void {
            self::$infoLines[] = (string) $message;
        });
        $app->instance('log', $log);
    }

    /**
     * @group TC-004
     */
    #[Group('TC-004')]
    public function test_corcel_config_is_used_when_pressbridge_config_absent(): void
    {
        self::$corcel = ['connection' => 'wp2', 'post_types' => ['video' => 'App\\Video']];
        $this->refreshApplication();

        $this->assertSame('wp2', config('pressbridge.connection'));
        $this->assertSame(['video' => 'App\\Video'], config('pressbridge.post_types'));
        $this->assertSame([], config('pressbridge.shortcodes'));
        $this->assertSame('auto', config('pressbridge.auth.hash_format'));
        $this->assertCount(1, self::$infoLines);
        $this->assertStringContainsString('config/corcel.php', self::$infoLines[0]);
        $this->assertStringContainsString('vendor:publish --tag=pressbridge-config', self::$infoLines[0]);
    }

    public function test_pressbridge_config_wins_over_corcel(): void
    {
        self::$corcel = ['connection' => 'wp2'];
        self::$pressbridge = ['connection' => 'mine'];
        $this->refreshApplication();

        $this->assertSame('mine', config('pressbridge.connection'));
        $this->assertSame([], config('pressbridge.post_types'));
        $this->assertSame([], self::$infoLines);
    }

    public function test_notice_is_not_logged_on_web_requests(): void
    {
        self::$corcel = ['connection' => 'wp2'];
        $_ENV['APP_RUNNING_IN_CONSOLE'] = $_SERVER['APP_RUNNING_IN_CONSOLE'] = 'false';

        try {
            $this->refreshApplication();
        } finally {
            unset($_ENV['APP_RUNNING_IN_CONSOLE'], $_SERVER['APP_RUNNING_IN_CONSOLE']);
        }

        $this->assertFalse($this->app->runningInConsole());
        $this->assertSame('wp2', config('pressbridge.connection'));
        $this->assertSame([], self::$infoLines);
    }

    public function test_partial_pressbridge_config_keeps_nested_defaults(): void
    {
        self::$pressbridge = [
            'auth' => ['rehash_on_login' => true, 'application_passwords' => []],
            'content' => ['pipeline' => ['shortcodes']],
        ];
        $this->refreshApplication();

        $this->assertTrue(config('pressbridge.auth.rehash_on_login'));
        $this->assertSame('auto', config('pressbridge.auth.hash_format'));
        $this->assertNull(config('pressbridge.auth.wordpress_version'));
        $this->assertFalse(config('pressbridge.auth.application_passwords.update_last_used'));
        $this->assertSame(['shortcodes'], config('pressbridge.content.pipeline'));
        $this->assertSame('wordpress', config('pressbridge.connection'));
    }

    public function test_no_corcel_and_no_pressbridge_gives_defaults(): void
    {
        $this->refreshApplication();

        $this->assertSame('wordpress', config('pressbridge.connection'));
        $this->assertSame([], self::$infoLines);
    }
}
