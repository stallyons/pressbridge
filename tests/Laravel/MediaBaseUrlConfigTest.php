<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;

class MediaBaseUrlConfigTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('database.connections.wp', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']);
        $app['config']->set('database.connections.shop', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']);
        $app['config']->set('pressbridge.connection', 'wp');
    }

    protected function setUp(): void
    {
        parent::setUp();

        UploadUrl::override(null);
        UploadUrl::flush();

        foreach (['wp' => 'http://wp.test', 'shop' => 'http://shop.test'] as $connection => $siteUrl) {
            WordPressSchema::create($this->app['db']->connection($connection)->getPdo());
            $this->app['db']->connection($connection)->table('options')->insert(['option_name' => 'siteurl', 'option_value' => $siteUrl]);
        }
    }

    protected function tearDown(): void
    {
        UploadUrl::override(null);
        UploadUrl::flush();

        parent::tearDown();
    }

    private function model(string $connection): Post
    {
        return (new Post)->setConnection($connection);
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_string_base_url_applies_to_every_connection_without_queries(): void
    {
        config(['pressbridge.media.base_url' => 'https://cdn.test/uploads/']);
        $this->app['db']->connection('wp')->enableQueryLog();

        $this->assertSame('https://cdn.test/uploads/a.jpg', UploadUrl::for($this->model('wp'), 'a.jpg'));
        $this->assertSame('https://cdn.test/uploads/a.jpg', UploadUrl::for($this->model('shop'), 'a.jpg'));
        $this->assertSame([], $this->app['db']->connection('wp')->getQueryLog());
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_per_connection_map_falls_through_to_options(): void
    {
        config(['pressbridge.media.base_url' => ['shop' => 'https://cdn.shop.test']]);

        $this->assertSame('https://cdn.shop.test/a.jpg', UploadUrl::for($this->model('shop'), 'a.jpg'));
        $this->assertSame('http://wp.test/wp-content/uploads/a.jpg', UploadUrl::for($this->model('wp'), 'a.jpg'));
    }
}
