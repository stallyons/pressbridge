<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostRecountTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        $db = $this->db();
        $db->table('posts')->insert([
            ['ID' => 1, 'post_type' => 'post', 'post_status' => 'draft', 'post_parent' => 0],
            ['ID' => 2, 'post_type' => 'post', 'post_status' => 'publish', 'post_parent' => 0],
            ['ID' => 3, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => 1],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 't', 'slug' => 't', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 11, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 12, 'term_order' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        Post::flushEventListeners();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function termCount(int $id): int
    {
        return (int) $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $id)->value('count');
    }

    private function setStoredCount(int $id, int $count): void
    {
        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $id)->update(['count' => $count]);
    }

    private function post(int $id): Post
    {
        /** @var Post $post */
        $post = Post::query()->findOrFail($id);

        return $post;
    }

    public function test_publishing_recounts_terms(): void
    {
        $post = $this->post(1);
        $post->post_status = 'publish';
        $post->save();

        $this->assertSame(1, $this->termCount(11));
    }

    public function test_unpublishing_recounts_terms(): void
    {
        $this->db()->table('term_relationships')->insert(['object_id' => 2, 'term_taxonomy_id' => 11, 'term_order' => 0]);
        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', 11)->update(['count' => 1]);

        $post = $this->post(2);
        $post->post_status = 'draft';
        $post->save();

        $this->assertSame(0, $this->termCount(11));
    }

    /**
     * Attachments never count towards a term, but their terms are recounted
     * when the parent's status changes, so a stale stored count is fixed.
     * Fails if the recount stops including attachment children.
     */
    public function test_publishing_parent_recounts_attachment_terms(): void
    {
        $this->setStoredCount(12, 5);

        $post = $this->post(1);
        $post->post_status = 'publish';
        $post->save();

        $this->assertSame(1, $this->termCount(11));
        $this->assertSame(0, $this->termCount(12), 'an attachment term does not count, and the stale 5 is replaced');
    }

    public function test_publishing_parent_recounts_terms_of_every_attachment(): void
    {
        $this->db()->table('posts')->insert(['ID' => 4, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => 1]);
        $this->db()->table('terms')->insert(['term_id' => 3, 'name' => 'u', 'slug' => 'u', 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 13, 'term_id' => 3, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0]);
        $this->db()->table('term_relationships')->insert(['object_id' => 4, 'term_taxonomy_id' => 13, 'term_order' => 0]);
        $this->setStoredCount(12, 5);
        $this->setStoredCount(13, 5);

        $post = $this->post(1);
        $post->post_status = 'publish';
        $post->save();

        // Two children: their links are read with object_id IN (...). Fails
        // if that read misses a child (its stale 5 would stay).
        $this->assertSame([1, 0, 0], [$this->termCount(11), $this->termCount(12), $this->termCount(13)]);
    }

    /**
     * Fails if a post_parent change stops triggering the recount.
     */
    public function test_attachment_parent_change_recounts(): void
    {
        $this->setStoredCount(12, 5);

        $attachment = $this->post(3);
        $attachment->post_parent = 2;
        $attachment->save();

        $this->assertSame(0, $this->termCount(12));
    }

    public function test_type_change_recounts(): void
    {
        $this->db()->table('posts')->where('ID', 1)->update(['post_status' => 'publish']);
        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', 11)->update(['count' => 1]);

        $post = $this->post(1);
        $post->post_type = 'page';
        $post->save();

        $this->assertSame(1, $this->termCount(11), 'a published page still counts');

        $post = $this->post(1);
        $post->post_status = 'trash';
        $post->post_type = 'post';
        $post->save();

        $this->assertSame(0, $this->termCount(11));
    }

    public function test_unrelated_update_runs_no_count_queries(): void
    {
        $post = $this->post(1);
        $this->db()->enableQueryLog();

        $post->post_title = 'New title';
        $post->save();

        $touched = array_filter(
            $this->db()->getQueryLog(),
            static fn (array $entry): bool => str_contains((string) $entry['query'], 'term_taxonomy')
        );
        $this->assertSame([], array_values($touched));
    }

    public function test_status_set_by_an_updating_observer_recounts(): void
    {
        Post::updating(static function (Post $post): void {
            $post->post_status = 'publish';
        });

        $post = $this->post(1);
        $post->post_title = 'Retitled';
        $post->save();

        // Post 1 is linked to category 11 itself. Fails if the recount
        // trigger goes back to isDirty() taken before the update, which
        // does not see the observer's status.
        $this->assertSame('publish', $post->post_status);
        $this->assertSame(1, $this->termCount(11));
    }
}
