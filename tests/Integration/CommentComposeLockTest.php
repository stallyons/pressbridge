<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;

/**
 * Two composes on one post from two connections: the second waits on the
 * post row instead of inserting its comment and deadlocking in the recount.
 *
 * @group TC-057
 */
#[Group('TC-057')]
class CommentComposeLockTest extends IntegrationTestCase
{
    private const FIXTURE = '7.1';

    private const CONTENT_A = 'PB lock test A';

    private const CONTENT_B = 'PB lock test B';

    private bool $connected = false;

    private ?int $post = null;

    protected function tearDown(): void
    {
        if ($this->connected) {
            foreach (['wordpress', 'second'] as $name) {
                while ($this->db($name)->transactionLevel() > 0) {
                    $this->db($name)->rollBack();
                }
            }

            // Only B's compose could have committed; take it away again.
            $deleted = $this->db('wordpress')->table('comments')
                ->whereIn('comment_content', [self::CONTENT_A, self::CONTENT_B])
                ->delete();

            if ($deleted > 0 && $this->post !== null) {
                Post::findOrFail($this->post)->recountComments();
            }
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    public function test_concurrent_composes_on_one_post_queue_instead_of_deadlocking(): void
    {
        $params = $this->connectionParams($this->fixture(self::FIXTURE));
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($params);
        Database::connect($params, 'second');
        $this->connected = true;

        $a = $this->db('wordpress');
        $b = $this->db('second');
        $this->post = (int) $a->table('posts')->where('post_type', 'post')->where('post_status', 'publish')->orderBy('ID')->value('ID');
        $this->assertGreaterThan(0, $this->post, 'the fixture has a published post');
        $before = (int) $a->table('posts')->where('ID', $this->post)->value('comment_count');

        $a->beginTransaction();
        Comment::compose()->on(Post::findOrFail($this->post))->content(self::CONTENT_A)->approved()->save();

        $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        /** @var Post $onB */
        $onB = (new Post)->setConnection('second')->newQuery()->findOrFail($this->post);

        try {
            Comment::compose()->on($onB)->content(self::CONTENT_B)->approved()->save();
            $this->fail('The second compose did not wait for the first.');
        } catch (QueryException $e) {
            $info = $e->errorInfo;
            $this->assertSame('HY000', $info[0] ?? null, $e->getMessage());
            $this->assertSame(1205, (int) ($info[1] ?? 0), 'a lock-wait timeout, not a deadlock (1213): '.$e->getMessage());
            // B waited on the post row, before it inserted anything.
            $this->assertMatchesRegularExpression('/^select `ID` from `\w*posts` where `ID` = \? limit 1 for update$/', $e->getSql());
        }

        $a->rollBack();

        $this->assertSame(0, $a->table('comments')->whereIn('comment_content', [self::CONTENT_A, self::CONTENT_B])->count());
        $this->assertSame($before, (int) $a->table('posts')->where('ID', $this->post)->value('comment_count'));
    }

    private function db(string $name): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection($name);

        return $connection;
    }
}
