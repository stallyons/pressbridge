<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\CorcelStyleVideo;
use Stallyons\PressBridge\Tests\Support\Models\Video;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostTypesTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $this->capsule->getConnection('wordpress')->table('posts')->insert([
            ['ID' => 1, 'post_title' => 'A post', 'post_type' => 'post', 'post_date' => '2026-01-01 00:00:00', 'post_modified' => '2026-01-01 00:00:00'],
            ['ID' => 2, 'post_title' => 'A video', 'post_type' => 'video', 'post_date' => '2026-01-02 00:00:00', 'post_modified' => '2026-01-02 00:00:00'],
            ['ID' => 3, 'post_title' => 'A page', 'post_type' => 'page', 'post_date' => '2026-01-03 00:00:00', 'post_modified' => '2026-01-03 00:00:00'],
            ['ID' => 4, 'post_title' => 'A file', 'post_type' => 'attachment', 'post_date' => '2026-01-04 00:00:00', 'post_modified' => '2026-01-04 00:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Video::flushEventListeners();
        Post::unsetEventDispatcher();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-017
     */
    #[Group('TC-017')]
    public function test_registered_type_returns_mapped_class(): void
    {
        Post::registerPostType('video', Video::class);

        $this->assertInstanceOf(Video::class, Post::query()->type('video')->first());
        $this->assertSame(Post::class, get_class(Post::query()->findOrFail(1)));
    }

    public function test_mapped_class_keeps_row_attributes_and_exists(): void
    {
        Post::registerPostType('video', Video::class);
        $raw = (array) $this->capsule->getConnection('wordpress')->table('posts')->where('ID', 2)->first();

        $video = Post::query()->findOrFail(2);

        $this->assertInstanceOf(Video::class, $video);
        $this->assertTrue($video->exists);
        $this->assertEquals($raw, $video->getAttributes());
        $this->assertFalse($video->isDirty());
    }

    public function test_mapping_keeps_connection_and_prefix(): void
    {
        Post::registerPostType('video', Video::class);
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type) VALUES (7, 'Site two video', 'video')");

        $video = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->firstOrFail();

        $this->assertInstanceOf(Video::class, $video);
        $this->assertSame('second', $video->getConnectionName());
        $this->assertSame('wp_2_', $video->getTablePrefix());
        $this->assertSame('Site two video', $video->fresh()?->post_title);
    }

    public function test_register_rejects_non_post_classes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('stdClass');

        Post::registerPostType('x', \stdClass::class);
    }

    public function test_clear_registered_post_types(): void
    {
        Post::registerPostType('video', Video::class);
        Post::clearRegisteredPostTypes();

        $this->assertSame([], Post::getRegisteredPostTypes());
        $this->assertSame(Post::class, get_class(Post::query()->findOrFail(2)));
    }

    public function test_retrieved_event_fires_for_mapped_instances(): void
    {
        Post::registerPostType('video', Video::class);
        Post::setEventDispatcher(new Dispatcher);
        $seen = [];
        Video::retrieved(function (Post $model) use (&$seen): void {
            $seen[] = get_class($model);
        });

        Post::query()->type('video')->get();

        $this->assertSame([Video::class], $seen);
    }

    public function test_page_scopes_queries_to_pages(): void
    {
        $this->assertSame([3], Page::all()->pluck('ID')->all());
        $this->assertTrue(Page::query()->type('post')->get()->isEmpty());
        $this->assertSame([4], Attachment::all()->pluck('ID')->all());
        $this->assertInstanceOf(Page::class, Page::query()->firstOrFail());
    }

    public function test_corcel_style_untyped_post_type_subclass(): void
    {
        $this->assertSame([2], CorcelStyleVideo::all()->pluck('ID')->all());
        $this->assertNull(CorcelStyleVideo::query()->find(1));

        $video = new CorcelStyleVideo;
        $video->post_title = 'New video';
        $video->save();
        $this->assertSame('video', $this->capsule->getConnection('wordpress')->table('posts')->where('ID', $video->ID)->value('post_type'));
    }

    public function test_fixed_type_is_written_on_create(): void
    {
        $empty = ['post_content' => '', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => ''];

        $page = Page::create(['post_title' => 'New'] + $empty);
        $other = Page::create(['post_title' => 'Typed', 'post_type' => 'landing'] + $empty);

        $db = $this->capsule->getConnection('wordpress')->table('posts');
        $this->assertSame('page', $db->where('ID', $page->ID)->value('post_type'));
        $this->assertSame('landing', $this->capsule->getConnection('wordpress')->table('posts')->where('ID', $other->ID)->value('post_type'));
    }

    public function test_query_casts_apply_to_mapped_instances(): void
    {
        Post::registerPostType('video', Video::class);

        $video = Post::query()->withCasts(['menu_order' => 'string'])->findOrFail(2);

        $this->assertInstanceOf(Video::class, $video);
        $this->assertSame('0', $video->menu_order);
    }
}
