<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\CommentComposer;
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
class CommentComposerTest extends TestCase
{
    private Capsule $capsule;

    private ?string $timezone = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Karachi');
        Carbon::setTestNow('2026-03-01 12:00:00');

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        $this->db()->table('posts')->insert([
            ['ID' => 10, 'post_title' => 'Ten', 'post_status' => 'publish', 'comment_count' => 0],
            ['ID' => 11, 'post_title' => 'Eleven', 'post_status' => 'publish', 'comment_count' => 0],
        ]);
        $this->db()->table('users')->insert([
            ['ID' => 1, 'user_login' => 'ada', 'display_name' => 'Ada Lovelace', 'user_email' => 'ada@example.test', 'user_url' => 'https://ada.example.test'],
            ['ID' => 2, 'user_login' => 'nameless', 'display_name' => '', 'user_email' => 'nameless@example.test', 'user_url' => ''],
        ]);
    }

    protected function tearDown(): void
    {
        Comment::flushEventListeners();
        CommentMeta::flushEventListeners();
        Carbon::setTestNow();
        if ($this->timezone !== null) {
            date_default_timezone_set($this->timezone);
        }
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

    private function dbVersion(string $version): void
    {
        $this->db()->table('options')->insert(['option_name' => 'db_version', 'option_value' => $version, 'autoload' => 'yes']);
    }

    /**
     * The stored row, with its integer columns as ints: PDO returns them as
     * strings on PHP 8.0.
     *
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = (array) $this->db()->table('comments')->where('comment_ID', $id)->first();

        foreach (['comment_ID', 'comment_post_ID', 'comment_karma', 'comment_parent', 'user_id'] as $column) {
            if (isset($row[$column])) {
                $row[$column] = (int) $row[$column];
            }
        }

        return $row;
    }

    private function storedCount(int $post): int
    {
        return (int) $this->db()->table('posts')->where('ID', $post)->value('comment_count');
    }

    public function test_compose_returns_a_composer(): void
    {
        $this->assertInstanceOf(CommentComposer::class, Comment::compose());
    }

    public function test_minimal_compose_fills_wordpress_columns(): void
    {
        $comment = Comment::compose()->on(10)->content('Hello')->save();

        $this->assertTrue($comment->exists);
        $this->assertSame([
            'comment_ID' => (int) $comment->getKey(),
            'comment_post_ID' => 10,
            'comment_author' => '',
            'comment_author_email' => '',
            'comment_author_url' => '',
            'comment_author_IP' => '',
            'comment_date' => '2026-03-01 12:00:00',
            'comment_date_gmt' => '2026-03-01 07:00:00',
            'comment_content' => 'Hello',
            'comment_karma' => 0,
            'comment_approved' => '0',
            'comment_agent' => '',
            'comment_type' => 'comment',
            'comment_parent' => 0,
            'user_id' => 0,
        ], $this->row((int) $comment->getKey()));
    }

    public function test_default_status_is_pending(): void
    {
        $comment = Comment::compose()->on(10)->content('Hello')->save();

        $this->assertSame('0', $this->row((int) $comment->getKey())['comment_approved']);
        $this->assertFalse($comment->isApproved());
        $this->assertSame(0, $this->storedCount(10));
    }

    public function test_status_setters(): void
    {
        $approved = Comment::compose()->on(10)->content('a')->approved()->save();
        $spam = Comment::compose()->on(10)->content('b')->spam()->save();
        $trash = Comment::compose()->on(10)->content('c')->status('trash')->save();
        $pending = Comment::compose()->on(10)->content('d')->approved()->pending()->save();

        $this->assertSame('1', $this->row((int) $approved->getKey())['comment_approved']);
        $this->assertSame('spam', $this->row((int) $spam->getKey())['comment_approved']);
        $this->assertSame('trash', $this->row((int) $trash->getKey())['comment_approved']);
        $this->assertSame('0', $this->row((int) $pending->getKey())['comment_approved']);
    }

    public function test_with_status_is_kept_unless_a_status_setter_is_used(): void
    {
        $kept = Comment::compose()->on(10)->content('a')->with(['comment_approved' => 'post-trashed'])->save();
        $named = Comment::compose()->on(10)->content('b')->with(['comment_approved' => 'spam'])->approved()->save();

        $this->assertSame('post-trashed', $this->row((int) $kept->getKey())['comment_approved']);
        $this->assertSame('1', $this->row((int) $named->getKey())['comment_approved']);
    }

    public function test_saving_twice_throws(): void
    {
        $composer = Comment::compose()->on(10)->content('x');
        $composer->save();

        try {
            $composer->save();
            $this->fail('A second save() was allowed.');
        } catch (LogicException $e) {
            $this->assertSame(1, $this->db()->table('comments')->count());
        }
    }

    public function test_unknown_status_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->status('approve');
    }

    public function test_named_setters_and_date_pair(): void
    {
        $comment = Comment::compose()
            ->on(Post::findOrFail(10))
            ->author('Grace', 'grace@example.test', 'https://grace.example.test')
            ->content('<p>Hi</p>')
            ->at('2026-02-01 10:00:00')
            ->ip('203.0.113.7')
            ->agent('Mozilla/5.0')
            ->type('pingback')
            ->save();

        $row = $this->row((int) $comment->getKey());
        $this->assertSame('Grace', $row['comment_author']);
        $this->assertSame('grace@example.test', $row['comment_author_email']);
        $this->assertSame('https://grace.example.test', $row['comment_author_url']);
        $this->assertSame('<p>Hi</p>', $row['comment_content']);
        $this->assertSame('2026-02-01 10:00:00', $row['comment_date']);
        $this->assertSame('2026-02-01 05:00:00', $row['comment_date_gmt']);
        $this->assertSame('203.0.113.7', $row['comment_author_IP']);
        $this->assertSame('Mozilla/5.0', $row['comment_agent']);
        $this->assertSame('pingback', $row['comment_type']);
    }

    public function test_at_converts_a_date_object_to_the_app_timezone(): void
    {
        $comment = Comment::compose()->on(10)->content('x')
            ->at(Carbon::parse('2026-02-01 10:00:00', 'UTC'))
            ->save();

        $row = $this->row((int) $comment->getKey());
        $this->assertSame('2026-02-01 15:00:00', $row['comment_date']);
        $this->assertSame('2026-02-01 10:00:00', $row['comment_date_gmt']);
    }

    public function test_with_sets_columns_and_named_setters_win(): void
    {
        $comment = Comment::compose()->on(10)->content('x')
            ->with(['comment_karma' => 3, 'comment_agent' => 'from with', 'comment_type' => 'review'])
            ->agent('named')
            ->save();

        $row = $this->row((int) $comment->getKey());
        $this->assertSame(3, $row['comment_karma']);
        $this->assertSame('named', $row['comment_agent']);
        $this->assertSame('review', $row['comment_type']);
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function typeDefaults(): array
    {
        return [
            'no db_version' => [null, 'comment'],
            'not numeric' => ['abc', 'comment'],
            '5.0 (43764)' => ['43764', ''],
            'just before 5.5' => ['48120', ''],
            '5.5 (48121)' => ['48121', 'comment'],
            '5.6 (49752)' => ['49752', 'comment'],
        ];
    }

    /**
     * @dataProvider typeDefaults
     */
    #[DataProvider('typeDefaults')]
    public function test_default_type_follows_db_version(?string $version, string $type): void
    {
        if ($version !== null) {
            $this->dbVersion($version);
        }

        $comment = Comment::compose()->on(10)->content('x')->save();

        $this->assertSame($type, $this->row((int) $comment->getKey())['comment_type']);
    }

    public function test_explicit_type_wins_over_db_version(): void
    {
        $this->dbVersion('43764');

        $comment = Comment::compose()->on(10)->content('x')->type('comment')->save();

        $this->assertSame('comment', $this->row((int) $comment->getKey())['comment_type']);
    }

    public function test_by_user_fills_author_fields(): void
    {
        $filled = Comment::compose()->on(10)->content('x')->by(User::findOrFail(1))->save();
        $kept = Comment::compose()->on(10)->content('y')->by(1)->author('Countess', '', 'https://own.example.test')->save();
        $nameless = Comment::compose()->on(10)->content('z')->by(2)->save();

        $row = $this->row((int) $filled->getKey());
        $this->assertSame(1, $row['user_id']);
        $this->assertSame('Ada Lovelace', $row['comment_author']);
        $this->assertSame('ada@example.test', $row['comment_author_email']);
        $this->assertSame('https://ada.example.test', $row['comment_author_url']);

        $row = $this->row((int) $kept->getKey());
        $this->assertSame(1, $row['user_id']);
        $this->assertSame('Countess', $row['comment_author']);
        $this->assertSame('ada@example.test', $row['comment_author_email']);
        $this->assertSame('https://own.example.test', $row['comment_author_url']);

        $row = $this->row((int) $nameless->getKey());
        $this->assertSame(2, $row['user_id']);
        $this->assertSame('', $row['comment_author']);
        $this->assertSame('nameless@example.test', $row['comment_author_email']);
        $this->assertSame('', $row['comment_author_url']);
    }

    public function test_by_a_missing_user_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->on(10)->content('x')->by(99)->save();
    }

    public function test_by_an_unsaved_user_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->by(new User);
    }

    public function test_reply_to_a_comment_on_the_same_post(): void
    {
        $parent = Comment::compose()->on(10)->content('first')->approved()->save();
        $reply = Comment::compose()->on(10)->content('reply')->replyTo($parent)->save();
        $byId = Comment::compose()->on(10)->content('reply 2')->replyTo((int) $parent->getKey())->save();

        $this->assertSame((int) $parent->getKey(), $this->row((int) $reply->getKey())['comment_parent']);
        $this->assertSame((int) $parent->getKey(), $this->row((int) $byId->getKey())['comment_parent']);
    }

    public function test_reply_to_a_comment_on_another_post_throws(): void
    {
        $other = Comment::compose()->on(11)->content('elsewhere')->save();

        try {
            Comment::compose()->on(10)->content('reply')->replyTo($other)->save();
            $this->fail('A reply to a comment on another post was saved.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(1, $this->db()->table('comments')->count());
        }
    }

    public function test_reply_to_a_missing_comment_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->on(10)->content('reply')->replyTo(99)->save();
    }

    public function test_missing_post_throws(): void
    {
        try {
            Comment::compose()->content('x')->save();
            $this->fail('A comment without a post was saved.');
        } catch (InvalidArgumentException $e) {
        }

        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->on(99)->content('x')->save();
    }

    public function test_a_post_deleted_before_save_throws(): void
    {
        $post = Post::findOrFail(10);
        $composer = Comment::compose()->on($post)->content('x')->approved();
        $this->db()->table('posts')->where('ID', 10)->delete();

        try {
            $composer->save();
            $this->fail('A comment on a deleted post was saved.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('[10] does not exist', $e->getMessage());
        }

        $this->assertSame(0, $this->db()->table('comments')->count());
    }

    public function test_save_locks_the_post_row_first(): void
    {
        $post = Post::findOrFail(10);
        $statements = [];
        $this->db()->listen(static function ($query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        Comment::compose()->on($post)->content('x')->save();

        $writes = array_values(array_filter(
            $statements,
            static fn (string $sql): bool => preg_match('/^(insert|update)/i', $sql) === 1 || stripos($sql, 'from "wp_posts"') !== false
        ));
        $this->assertMatchesRegularExpression('/^select "ID" from "wp_posts" where "ID" = \?/i', $writes[0]);
        $this->assertMatchesRegularExpression('/^insert into "wp_comments"/i', $writes[1]);
    }

    public function test_an_unsaved_post_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->on(new Post);
    }

    public function test_empty_content_throws(): void
    {
        try {
            Comment::compose()->on(10)->save();
            $this->fail('A comment without content was saved.');
        } catch (InvalidArgumentException $e) {
        }

        $this->expectException(InvalidArgumentException::class);

        Comment::compose()->on(10)->content(" \n ")->save();
    }

    public function test_recount_counts_only_approved(): void
    {
        $post = Post::findOrFail(10);

        $first = Comment::compose()->on($post)->content('approved')->approved()->save();
        Comment::compose()->on($post)->content('pending')->save();
        Comment::compose()->on($post)->content('spam')->spam()->save();
        Comment::compose()->on($post)->content('trash')->status('trash')->save();
        Comment::compose()->on($post)->content('reply')->approved()->replyTo($first)->save();
        Comment::compose()->on(11)->content('other post')->approved()->save();

        $this->assertSame(2, $this->storedCount(10));
        $this->assertSame(2, $post->comment_count);
        $this->assertSame(1, $this->storedCount(11));
    }

    public function test_recount_comments_returns_and_stores_the_count(): void
    {
        $this->db()->table('comments')->insert([
            ['comment_post_ID' => 10, 'comment_approved' => '1', 'comment_type' => 'comment'],
            ['comment_post_ID' => 10, 'comment_approved' => '1', 'comment_type' => 'pingback'],
            ['comment_post_ID' => 10, 'comment_approved' => '0', 'comment_type' => 'comment'],
            ['comment_post_ID' => 11, 'comment_approved' => '1', 'comment_type' => 'comment'],
        ]);
        $this->db()->table('posts')->where('ID', 10)->update(['comment_count' => 7]);
        $post = Post::findOrFail(10);

        $this->assertSame(2, $post->recountComments());
        $this->assertSame(2, $this->storedCount(10));
        $this->assertSame(2, $post->comment_count);
        $this->assertFalse($post->isDirty('comment_count'));
        $this->assertSame(0, $this->storedCount(11));
    }

    public function test_recount_is_one_update_statement(): void
    {
        $post = Post::findOrFail(10);
        $statements = [];
        $this->db()->listen(static function ($query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $post->recountComments();

        $updates = array_values(array_filter($statements, static fn (string $sql): bool => stripos($sql, 'update') === 0));
        $this->assertCount(1, $updates);
        $this->assertMatchesRegularExpression('/^update "wp_posts" set "comment_count" = \(select count\(\*\) .*from "wp_comments" where/i', $updates[0]);
    }

    public function test_recount_comments_needs_a_saved_post(): void
    {
        $this->expectException(LogicException::class);

        (new Post)->recountComments();
    }

    /**
     * @return array<string, array{0: string|null, 1: int}>
     */
    public static function noteRules(): array
    {
        return [
            'no db_version' => [null, 2],
            'not numeric' => ['abc', 2],
            '6.8 (60421)' => ['60421', 3],
            'just before 6.9' => ['60716', 3],
            '6.9 (60717)' => ['60717', 2],
        ];
    }

    /**
     * @dataProvider noteRules
     */
    #[DataProvider('noteRules')]
    public function test_recount_excludes_notes_from_6_9(?string $version, int $count): void
    {
        if ($version !== null) {
            $this->dbVersion($version);
        }

        $this->db()->table('comments')->insert([
            ['comment_post_ID' => 10, 'comment_approved' => '1', 'comment_type' => 'comment'],
            ['comment_post_ID' => 10, 'comment_approved' => '1', 'comment_type' => 'pingback'],
            ['comment_post_ID' => 10, 'comment_approved' => '1', 'comment_type' => 'note'],
            ['comment_post_ID' => 10, 'comment_approved' => '0', 'comment_type' => 'note'],
        ]);

        $this->assertSame($count, Post::findOrFail(10)->recountComments());
        $this->assertSame($count, $this->storedCount(10));
    }

    public function test_meta_is_written(): void
    {
        $comment = Comment::compose()->on(10)->content('x')
            ->meta(['rating' => '5', 'tags' => ['a', 'b']])
            ->save();

        $this->assertSame(
            [['rating', '5'], ['tags', serialize(['a', 'b'])]],
            array_map(
                static fn ($row): array => [$row->meta_key, $row->meta_value],
                $this->db()->table('commentmeta')->where('comment_id', $comment->getKey())->orderBy('meta_id')->get()->all()
            )
        );
    }

    public function test_failed_meta_write_rolls_back(): void
    {
        CommentMeta::creating(static fn (): bool => false);
        $composer = Comment::compose()->on(10)->content('x')->approved()->meta(['rating' => '5']);

        $thrown = null;

        try {
            $composer->save();
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'save() did not report the cancelled meta write.');

        $this->assertSame(0, $this->db()->table('comments')->count());
        $this->assertSame(0, $this->db()->table('commentmeta')->count());
        $this->assertSame(0, $this->storedCount(10));

        CommentMeta::flushEventListeners();
        $comment = $composer->save();

        $this->assertTrue($comment->exists);
        $this->assertSame(1, $this->db()->table('comments')->count());
        $this->assertSame(1, $this->storedCount(10));
    }

    public function test_cancelled_comment_save_throws(): void
    {
        Comment::creating(static fn (): bool => false);

        $thrown = null;

        try {
            Comment::compose()->on(10)->content('x')->approved()->save();
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'save() did not report the cancelled save.');

        $this->assertSame(0, $this->db()->table('comments')->count());
        $this->assertSame(0, $this->storedCount(10));
    }

    public function test_uses_the_post_connection_and_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'shop_');
        $pdo->exec("INSERT INTO shop_posts (ID, post_title, post_status) VALUES (5, 'Shop', 'publish')");
        $pdo->exec("INSERT INTO shop_users (ID, user_login, display_name) VALUES (3, 'shopper', 'Shopper')");
        $pdo->exec("INSERT INTO shop_options (option_name, option_value) VALUES ('db_version', '43764')");

        /** @var Post $post */
        $post = (new Post)->setConnection('second')->setTablePrefix('shop_')->newQuery()->findOrFail(5);
        $first = Comment::compose()->on($post)->content('x')->approved()->by(3)->meta(['k' => 'v'])->save();
        Comment::compose()->on($post)->content('y')->approved()->replyTo((int) $first->getKey())->save();

        $this->assertSame('second', $first->getConnectionName());
        $this->assertSame(
            [['5', 'Shopper', '3', '', '0'], ['5', '', '0', '', (string) $first->getKey()]],
            array_map(
                static fn (array $row): array => array_map('strval', $row),
                $pdo->query('SELECT comment_post_ID, comment_author, user_id, comment_type, comment_parent FROM shop_comments ORDER BY comment_ID')->fetchAll(PDO::FETCH_NUM)
            )
        );
        $this->assertSame([['k', 'v']], $pdo->query('SELECT meta_key, meta_value FROM shop_commentmeta')->fetchAll(PDO::FETCH_NUM));
        $this->assertSame('2', (string) $pdo->query('SELECT comment_count FROM shop_posts WHERE ID = 5')->fetchColumn());
        $this->assertSame(0, $this->db()->table('comments')->count());
    }
}
