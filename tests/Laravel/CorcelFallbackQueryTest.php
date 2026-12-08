<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;

/**
 * An app with only config/corcel.php queries the WordPress database it names.
 */
class CorcelFallbackQueryTest extends TestCase
{
    use UsesTestDatabase;

    /** @var array<string, mixed>|null */
    private static ?array $wp2 = null;

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$wp2 = null;
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        if (self::$wp2 !== null) {
            $app['config']->set('database.connections.wp2', self::$wp2);
            $app['config']->set('corcel', ['connection' => 'wp2']);
        }
    }

    /**
     * @group TC-004
     */
    #[Group('TC-004')]
    public function test_queries_run_on_the_corcel_connection(): void
    {
        $this->requireTestDatabase();
        $fixture = $this->fixture('7.1');
        self::$wp2 = $this->connectionParams($fixture);
        $this->refreshApplication();

        $this->assertSame('wp2', config('pressbridge.connection'));
        $this->assertSame(
            (int) $fixture->manifest()['counts']['posts_by_type_status']['post']['publish'],
            Post::query()->published()->type('post')->count()
        );
        $this->assertSame('wp2', Post::query()->firstOrFail()->getConnectionName());
    }
}
