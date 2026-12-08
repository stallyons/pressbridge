<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\Video;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;

class PostTypesConfigTest extends TestCase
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

        Post::clearRegisteredPostTypes();
        WordPressSchema::create($this->app['db']->connection('wp')->getPdo());
        $this->app['db']->connection('wp')->table('posts')->insert([
            ['ID' => 1, 'post_title' => 'Clip one', 'post_type' => 'video'],
            ['ID' => 2, 'post_title' => 'Clip two', 'post_type' => 'video'],
            ['ID' => 3, 'post_title' => 'Plain', 'post_type' => 'post'],
        ]);
    }

    /**
     * @group TC-018
     */
    #[Group('TC-018')]
    public function test_config_post_types_map_rows(): void
    {
        config(['pressbridge.post_types' => ['video' => Video::class]]);

        $videos = Post::query()->type('video')->get();

        $this->assertCount(2, $videos);
        $this->assertContainsOnlyInstancesOf(Video::class, $videos);
        $this->assertSame(Post::class, get_class(Post::query()->findOrFail(3)));
    }

    public function test_registered_type_wins_over_config(): void
    {
        config(['pressbridge.post_types' => ['video' => 'App\Missing']]);
        Post::registerPostType('video', Video::class);

        $this->assertInstanceOf(Video::class, Post::query()->type('video')->first());
    }

    public function test_bad_config_class_throws_a_clear_error(): void
    {
        config(['pressbridge.post_types' => ['video' => 'App\Missing']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('App\Missing');

        Post::query()->type('video')->first();
    }

    public function test_non_string_config_entry_throws_a_clear_error(): void
    {
        config(['pressbridge.post_types' => ['video' => [Video::class]]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('video');

        Post::query()->type('video')->first();
    }
}
