<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostRelationsTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $date = '2026-01-01 00:00:00';
        $row = static fn (int $id, string $type, int $parent): array => [
            'ID' => $id, 'post_title' => "Row $id", 'post_type' => $type, 'post_parent' => $parent,
            'post_date' => $date, 'post_modified' => $date,
        ];

        $this->capsule->getConnection('wordpress')->table('posts')->insert([
            $row(10, 'page', 0),
            $row(11, 'page', 10),
            $row(12, 'attachment', 10),
            $row(13, 'revision', 10),
            $row(14, 'post', 0),
        ]);
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    public function test_parent_returns_the_parent_post(): void
    {
        $this->assertSame(10, (int) Post::findOrFail(11)->parent?->ID);
        $this->assertNull(Post::findOrFail(10)->parent);
    }

    public function test_children_attachment_and_revision(): void
    {
        $post = Post::findOrFail(10);

        $this->assertSame([11, 12, 13], $post->children->pluck('ID')->map(fn ($id) => (int) $id)->sort()->values()->all());
        $this->assertSame([12], $post->attachment->pluck('ID')->map(fn ($id) => (int) $id)->all());
        $this->assertContainsOnlyInstancesOf(Attachment::class, $post->attachment);
        $this->assertSame([13], $post->revision->pluck('ID')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * @group TC-019
     */
    #[Group('TC-019')]
    public function test_children_eager_load_in_one_query_as_mapped_classes(): void
    {
        Post::registerPostType('page', Page::class);
        $connection = $this->capsule->getConnection('wordpress');
        $connection->enableQueryLog();

        $posts = Post::query()->whereIn('ID', [10, 14])->with('children')->get();

        $this->assertCount(2, $connection->getQueryLog());
        $child = $posts->firstWhere('ID', 10)->children->firstWhere('ID', 11);
        $this->assertInstanceOf(Page::class, $child);
    }
}
