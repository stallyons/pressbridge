<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;

/**
 * The comments the seed wrote with wp_insert_comment on the featured post:
 * an approved comment with a meta row, an approved reply to it, one comment
 * waiting for moderation and one marked as spam.
 */
class CommentReadTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        $dirs = glob(dirname(__DIR__).'/fixtures/wp/*', GLOB_ONLYDIR);
        $cases = [];

        foreach ($dirs === false ? [] : $dirs as $dir) {
            $cases[basename($dir)] = [basename($dir)];
        }

        ksort($cases);

        return $cases;
    }

    /**
     * @group TC-057
     *
     * @dataProvider labels
     */
    #[Group('TC-057')]
    #[DataProvider('labels')]
    public function test_reads_the_comments_wordpress_wrote(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $post = Post::query()->slug('pb-post-featured')->first();
        $this->assertInstanceOf(Post::class, $post, "{$label}: the featured post exists");

        $approved = $post->comments()->approved()->orderBy('comment_ID')->get();
        $this->assertSame(['An approved comment.', 'An approved reply.'], $approved->pluck('comment_content')->all(), "{$label}: approved comments");
        $this->assertSame(1, $post->comments()->pending()->count(), "{$label}: pending comments");
        $this->assertSame(1, $post->comments()->spam()->count(), "{$label}: spam comments");

        $first = $approved->first();
        $reply = $approved->last();
        $this->assertInstanceOf(Comment::class, $first);
        $this->assertInstanceOf(Comment::class, $reply);
        $this->assertTrue($reply->isReply(), "{$label}: the reply is a reply");
        $this->assertSame('An approved comment.', $reply->parent?->comment_content, "{$label}: the reply's parent");
        $this->assertTrue($first->hasReplies(), "{$label}: the first comment has replies");
        $this->assertSame('pb comment meta value', $first->meta->pb_comment_note, "{$label}: comment meta");

        $this->assertSame((int) $post->comment_count, $post->comments()->approved()->count(), "{$label}: comment_count counts the approved comments");
    }
}
