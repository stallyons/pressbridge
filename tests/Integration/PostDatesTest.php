<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

class PostDatesTest extends IntegrationTestCase
{
    private Fixture $wp;

    private Connection $connection;

    private ?string $timezone = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Karachi');
        Carbon::setTestNow('2026-03-01 12:00:00');

        $this->wp = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->connection = Database::connect($this->connectionParams($this->wp))->getConnection('wordpress');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if ($this->timezone !== null) {
            date_default_timezone_set($this->timezone);
        }
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-020
     */
    #[Group('TC-020')]
    public function test_saving_through_the_model_writes_wordpress_gmt_dates(): void
    {
        $this->assertFalse($this->connection->getConfig('strict'), 'Database::connect() turns strict mode off.');

        $this->connection->beginTransaction();

        try {
            $published = $this->newPost('publish');
            $published->post_date = '2026-03-01 09:30:00';
            $published->save();

            $draft = $this->newPost('draft');
            $draft->save();

            $row = $this->row((int) $published->ID);
            $this->assertSame('2026-03-01 09:30:00', $row['post_date']);
            $this->assertSame('2026-03-01 04:30:00', $row['post_date_gmt']);
            $this->assertSame('2026-03-01 12:00:00', $row['post_modified']);
            $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);

            $row = $this->row((int) $draft->ID);
            $this->assertSame('2026-03-01 12:00:00', $row['post_date']);
            $this->assertSame(Post::ZERO_DATE, $row['post_date_gmt']);
            $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);

            $this->assertNull(Post::query()->findOrFail($draft->ID)->post_date_gmt);

            // Reading the GMT columns before an update must not undo the sync.
            $reloaded = Post::query()->findOrFail($published->ID);
            $this->assertNotNull($reloaded->post_date_gmt);
            $this->assertNotNull($reloaded->post_modified_gmt);
            Carbon::setTestNow('2026-03-02 12:00:00');
            $reloaded->post_date = '2026-02-10 10:00:00';
            $reloaded->save();

            $row = $this->row((int) $published->ID);
            $this->assertSame('2026-02-10 05:00:00', $row['post_date_gmt']);
            $this->assertSame('2026-03-02 07:00:00', $row['post_modified_gmt']);
        } finally {
            $this->connection->rollBack();
        }

        $this->assertSame(0, Post::query()->whereIn('ID', [$published->ID, $draft->ID])->count());
    }

    private function newPost(string $status): Post
    {
        $post = new Post;
        $post->post_title = 'Dates '.$status;
        $post->post_status = $status;
        $post->post_type = 'post';
        $post->post_author = 1;
        $post->post_content = '';
        $post->post_excerpt = '';
        $post->setAttribute('to_ping', '');
        $post->setAttribute('pinged', '');
        $post->setAttribute('post_content_filtered', '');

        return $post;
    }

    /**
     * Read back with plain SQL, on the same connection (the transaction is not committed).
     *
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $table = $this->wp->prefix().'posts';

        return (array) $this->connection->selectOne(
            "SELECT post_date, post_date_gmt, post_modified, post_modified_gmt FROM `$table` WHERE ID = ?",
            [$id]
        );
    }
}
