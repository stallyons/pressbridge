<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Model\Post;

/**
 * Reading a repeater with an image and a relationship per row runs a fixed
 * number of queries per post, however many rows it has: the attachments,
 * their meta and the related posts, each loaded once for all rows.
 *
 * @group TC-132
 */
#[Group('TC-132')]
class QueryBudgetTest extends AcfProTestCase
{
    public function test_repeater_budget_is_independent_of_rows_and_posts(): void
    {
        $this->assertSame(20 * 3, $this->queriesToRead(20));
        $this->assertSame(5 * 3, $this->queriesToRead(5));
    }

    /**
     * The queries run to read every pbp_team row's photo URL and link
     * count on the first $count budget posts, loaded with their meta and
     * with the field definitions already read.
     */
    private function queriesToRead(int $count): int
    {
        $slugs = [];

        for ($i = 1; $i <= $count; $i++) {
            $slugs[] = sprintf('pbp-budget-%02d', $i);
        }

        $posts = Post::query()->whereIn('post_name', $slugs)->with('meta')->get();
        $this->assertCount($count, $posts);

        // Warm-up: the definitions are read once per process and connection.
        Acf::flush();
        $first = $posts->first();
        $this->assertInstanceOf(Post::class, $first);
        $this->assertNotNull($first->acf->definition('pbp_team'));

        $connection = $first->getConnection();
        $this->assertInstanceOf(Connection::class, $connection);
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $rows = 0;

        foreach ($posts as $post) {
            $team = $post->acf->pbp_team;
            $this->assertInstanceOf(Collection::class, $team);
            $this->assertCount(25, $team);

            foreach ($team as $row) {
                $this->assertInstanceOf(Row::class, $row);
                $this->assertInstanceOf(Image::class, $row->photo);
                $this->assertNotSame('', (string) $row->photo->url);
                $this->assertSame(1, $row->links->count());
                $rows++;
            }
        }

        $queries = count($connection->getQueryLog());
        $connection->disableQueryLog();
        $connection->flushQueryLog();
        $this->assertSame($count * 25, $rows);

        return $queries;
    }
}
