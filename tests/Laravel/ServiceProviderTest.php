<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;

class ServiceProviderTest extends TestCase
{
    private const DEFAULTS = [
        'connection' => 'wordpress',
        'post_types' => [],
        'shortcodes' => [],
        'shortcode_parser' => 'Thunder\\Shortcode\\Parser\\RegularParser',
        'auth' => [
            'hash_format' => 'auto',
            'wordpress_version' => null,
            'rehash_on_login' => false,
            'application_passwords' => ['update_last_used' => false, 'require_https' => true],
        ],
        'capabilities' => ['allow' => []],
        'acf' => ['enabled' => true, 'json_paths' => []],
        'woocommerce' => ['order_storage' => 'auto', 'lookup_table' => true],
        'blocks' => ['renderers' => []],
        'content' => ['pipeline' => ['blocks', 'shortcodes', 'autop']],
        'media' => ['base_url' => null],
        'compat' => ['corcel_aliases' => false],
    ];

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    /**
     * @group TC-001
     */
    #[Group('TC-001')]
    public function test_provider_registers_config_defaults(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(PressBridgeServiceProvider::class));
        $this->assertSame(self::DEFAULTS, config('pressbridge'));
    }

    /**
     * @group TC-001
     */
    #[Group('TC-001')]
    public function test_package_is_auto_discoverable(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

        $this->assertIsArray($composer);
        $this->assertSame(
            [PressBridgeServiceProvider::class],
            $composer['extra']['laravel']['providers'] ?? null
        );
    }

    /**
     * @group TC-003
     */
    #[Group('TC-003')]
    public function test_publishes_config_with_every_documented_key(): void
    {
        $paths = ServiceProvider::pathsToPublish(PressBridgeServiceProvider::class, 'pressbridge-config');

        $this->assertCount(1, $paths);
        $source = (string) array_key_first($paths);
        $this->assertSame('pressbridge.php', basename($source));
        $this->assertSame(config_path('pressbridge.php'), $paths[$source]);
        $this->assertSame(self::DEFAULTS, require $source);
    }
}
