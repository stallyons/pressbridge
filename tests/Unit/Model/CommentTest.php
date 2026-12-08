<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\CommentBuilder;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Meta\CommentMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * @group TC-057
 */
#[Group('TC-057')]
class CommentTest extends TestCase
{
    private Capsule $capsule;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
        $this->connection = $this->capsule->getConnection('wordpress');

        $this->connection->table('users')->insert([
            ['ID' => 1, 'user_login' => 'ada'],
            ['ID' => 2, 'user_login' => 'bob'],
        ]);
        $this->connection->table('posts')->insert([
            ['ID' => 10, 'post_title' => 'Ten'],
            ['ID' => 11, 'post_title' => 'Eleven'],
        ]);
        $this->connection->table('comments')->insert([
            ['comment_ID' => 1, 'comment_post_ID' => 10, 'comment_content' => 'approved', 'comment_approved' => '1', 'comment_parent' => 0, 'user_id' => 1, 'comment_type' => 'comment', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 2, 'comment_post_ID' => 10, 'comment_content' => 'pending', 'comment_approved' => '0', 'comment_parent' => 0, 'user_id' => 0, 'comment_type' => 'comment', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 3, 'comment_post_ID' => 10, 'comment_content' => 'spam', 'comment_approved' => 'spam', 'comment_parent' => 0, 'user_id' => 0, 'comment_type' => 'comment', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 4, 'comment_post_ID' => 11, 'comment_content' => 'trash', 'comment_approved' => 'trash', 'comment_parent' => 0, 'user_id' => 0, 'comment_type' => 'pingback', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 5, 'comment_post_ID' => 11, 'comment_content' => 'post-trashed', 'comment_approved' => 'post-trashed', 'comment_parent' => 0, 'user_id' => 0, 'comment_type' => 'trackback', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 6, 'comment_post_ID' => 10, 'comment_content' => 'reply', 'comment_approved' => '1', 'comment_parent' => 1, 'user_id' => 2, 'comment_type' => 'comment', 'comment_date' => '2026-01-02 03:04:05'],
            ['comment_ID' => 7, 'comment_post_ID' => 99, 'comment_content' => 'orphan', 'comment_approved' => '1', 'comment_parent' => 0, 'user_id' => 0, 'comment_type' => 'comment', 'comment_date' => '2026-01-02 03:04:05'],
        ]);
        $this->connection->table('commentmeta')->insert([
            ['comment_id' => 1, 'meta_key' => 'note', 'meta_value' => 'first note'],
        ]);
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @param  CommentBuilder<Comment>  $query
     * @return list<string>
     */
    private function contents(CommentBuilder $query): array
    {
        /** @var list<string> $contents */
        $contents = $query->orderBy('comment_ID')->pluck('comment_content')->all();

        return $contents;
    }

    public function test_table_key_and_timestamps(): void
    {
        $comment = new Comment;

        $this->assertSame('comments', $comment->getTable());
        $this->assertSame('comment_ID', $comment->getKeyName());
        $this->assertSame('comment_date', Comment::CREATED_AT);
        $this->assertNull(Comment::UPDATED_AT);
        $this->assertInstanceOf(CommentBuilder::class, Comment::query());

        $date = Comment::findOrFail(1)->comment_date;
        $this->assertInstanceOf(Carbon::class, $date);
        $this->assertSame('2026-01-02 03:04:05', $date->format('Y-m-d H:i:s'));
    }

    public function test_scopes_filter_by_status_string(): void
    {
        $this->assertSame(['approved', 'reply', 'orphan'], $this->contents(Comment::query()->approved()));
        $this->assertSame(['pending'], $this->contents(Comment::query()->pending()));
        $this->assertSame(['spam'], $this->contents(Comment::query()->spam()));
        $this->assertSame(['trash'], $this->contents(Comment::query()->inTrash()));

        $sql = Comment::query()->approved()->toSql();
        $this->assertStringContainsString('comment_approved', $sql);
        $this->assertSame(['1'], Comment::query()->approved()->getBindings());
    }

    public function test_of_type_and_top_level(): void
    {
        $this->assertSame(['trash'], $this->contents(Comment::query()->ofType('pingback')));
        $this->assertSame(['trash', 'post-trashed'], $this->contents(Comment::query()->ofType(['pingback', 'trackback'])));
        $this->assertSame(['approved', 'pending', 'spam'], $this->contents(Comment::query()->ofType('comment')->where('comment_post_ID', 10)->topLevel()));
    }

    public function test_parent_original_and_replies(): void
    {
        $reply = Comment::findOrFail(6);
        $first = Comment::findOrFail(1);

        $this->assertSame('approved', $reply->parent?->comment_content);
        $this->assertSame('approved', $reply->original?->comment_content);
        $this->assertNull($first->parent);
        $this->assertSame(['reply'], $first->replies->pluck('comment_content')->all());
    }

    public function test_is_approved_is_reply_has_replies(): void
    {
        $first = Comment::findOrFail(1);
        $reply = Comment::findOrFail(6);
        $pending = Comment::findOrFail(2);

        $this->assertTrue($first->isApproved());
        $this->assertFalse($pending->isApproved());
        $this->assertFalse(Comment::findOrFail(3)->isApproved());
        $this->assertTrue($reply->isReply());
        $this->assertFalse($first->isReply());
        $this->assertTrue($first->hasReplies());
        $this->assertFalse($reply->hasReplies());
    }

    public function test_find_by_post_id(): void
    {
        $comments = Comment::findByPostId(11);

        $this->assertInstanceOf(Collection::class, $comments);
        $this->assertSame([4, 5], $comments->pluck('comment_ID')->map(fn ($id) => (int) $id)->sort()->values()->all());
        $this->assertCount(0, Comment::findByPostId(12345));
    }

    public function test_post_and_user_relations(): void
    {
        $first = Comment::findOrFail(1);

        $this->assertSame('Ten', $first->post?->post_title);
        $this->assertSame('ada', $first->user?->user_login);
        $this->assertNull(Comment::findOrFail(2)->user);

        $this->assertSame([1, 2, 3, 6], Post::findOrFail(10)->comments->pluck('comment_ID')->map(fn ($id) => (int) $id)->sort()->values()->all());
        $this->assertSame(['approved', 'reply'], $this->contents(Post::findOrFail(10)->comments()->approved()->getQuery()));
        $this->assertSame(['reply'], User::findOrFail(2)->comments->pluck('comment_content')->all());
    }

    public function test_relations_keep_the_parents_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $second = $this->capsule->getConnection('second');
        WordPressSchema::create($second->getPdo(), 'wp_2_');
        $second->getPdo()->exec("INSERT INTO wp_2_posts (ID, post_title) VALUES (10, 'Site two')");
        $second->getPdo()->exec("INSERT INTO wp_2_users (ID, user_login) VALUES (1, 'site-two-ada')");
        $second->getPdo()->exec("INSERT INTO wp_2_comments (comment_ID, comment_post_ID, comment_content, user_id) VALUES (1, 10, 'site two comment', 1)");

        $post = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findOrFail(10);
        $user = (new User)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findOrFail(1);

        $this->assertSame(['site two comment'], $post->comments->pluck('comment_content')->all());
        $this->assertSame(['site two comment'], $user->comments->pluck('comment_content')->all());
        $comment = $post->comments->firstOrFail();
        $this->assertSame('wp_2_', $comment->getTablePrefix());
        $this->assertSame('Site two', $comment->post?->post_title);
    }

    public function test_comment_meta(): void
    {
        $first = Comment::findOrFail(1);

        $this->assertSame('first note', $first->meta->note);
        $this->assertInstanceOf(CommentMeta::class, $first->meta->first());

        $this->assertTrue($first->saveMeta('added', 'added value'));
        $this->assertSame('added value', $this->connection->table('commentmeta')->where('comment_id', 1)->where('meta_key', 'added')->value('meta_value'));
        $this->assertSame('added value', Comment::findOrFail(1)->meta->added);
    }

    public function test_orphan_comment_has_no_post(): void
    {
        $this->assertNull(Comment::findOrFail(7)->post);
    }

    public function test_in_trash_does_not_clash_with_soft_delete_names(): void
    {
        $this->assertFalse(method_exists(Comment::class, 'trashed'));
        $this->assertFalse(method_exists(CommentBuilder::class, 'trashed'));
    }
}
