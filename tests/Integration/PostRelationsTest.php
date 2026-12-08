<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

class PostRelationsTest extends IntegrationTestCase
{
    private Fixture $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($this->wp));
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-019
     */
    #[Group('TC-019')]
    public function test_relations_match_plain_sql(): void
    {
        $table = $this->wp->prefix().'posts';

        // A post that has revisions (the seed gives the featured post some).
        $revisionParent = (int) $this->column("SELECT post_parent FROM `$table` WHERE post_type = 'revision' AND post_parent > 0 LIMIT 1");
        $this->assertGreaterThan(0, $revisionParent, 'The fixture should hold a post with revisions.');

        $post = Post::query()->with(['revision', 'children'])->findOrFail($revisionParent);

        $this->assertNotEmpty($post->revision);
        $this->assertSame($this->ids($table, $revisionParent, 'revision'), $this->sorted($post->revision));
        $this->assertSame($this->ids($table, $revisionParent, null), $this->sorted($post->children));

        $revision = Post::query()->type('revision')->where('post_parent', $revisionParent)->firstOrFail();
        $this->assertSame($revisionParent, (int) $revision->parent?->ID);
    }

    /**
     * @group TC-019
     */
    #[Group('TC-019')]
    public function test_attachment_relation_matches_plain_sql(): void
    {
        $table = $this->wp->prefix().'posts';

        // The seed attaches its image to the featured post.
        $attachmentParent = (int) $this->column("SELECT post_parent FROM `$table` WHERE post_type = 'attachment' AND post_parent > 0 LIMIT 1");
        $this->assertGreaterThan(0, $attachmentParent, 'The fixture should hold an attachment with a parent post.');

        $post = Post::query()->with('attachment')->findOrFail($attachmentParent);

        $this->assertNotEmpty($post->attachment);
        $this->assertContainsOnlyInstancesOf(Attachment::class, $post->attachment);
        $this->assertSame($this->ids($table, $attachmentParent, 'attachment'), $this->sorted($post->attachment));
    }

    private function column(string $sql): mixed
    {
        $value = $this->wp->pdo()->query($sql)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @return list<int>
     */
    private function ids(string $table, int $parent, ?string $type): array
    {
        $sql = "SELECT ID FROM `$table` WHERE post_parent = ?".($type === null ? '' : ' AND post_type = ?').' ORDER BY ID';
        $stmt = $this->wp->pdo()->prepare($sql);
        $stmt->execute($type === null ? [$parent] : [$parent, $type]);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param  iterable<Post>  $posts
     * @return list<int>
     */
    private function sorted(iterable $posts): array
    {
        $ids = [];
        foreach ($posts as $post) {
            $ids[] = (int) $post->ID;
        }
        sort($ids);

        return $ids;
    }
}
