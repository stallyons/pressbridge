<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

/**
 * Post scopes against a real WordPress 7.1 database, checked against plain SQL.
 */
class PostScopesTest extends IntegrationTestCase
{
    private Fixture $wp;

    private PDO $sql;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        Database::reset();
        Database::connect($this->connectionParams($this->wp));

        $this->sql = $this->pdo();
        $this->sql->exec('USE `'.$this->wp->database().'`');
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-014
     */
    #[Group('TC-014')]
    public function test_scopes_match_plain_sql(): void
    {
        $slug = (string) $this->sql->query("SELECT post_name FROM wp_posts WHERE post_status = 'publish' AND post_type = 'post' ORDER BY ID LIMIT 1")->fetchColumn();
        $category = (string) $this->sql->query("SELECT t.slug FROM wp_terms t JOIN wp_term_taxonomy tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'category' AND tt.count > 0 ORDER BY t.term_id LIMIT 1")->fetchColumn();
        $this->assertNotSame('', $slug);
        $this->assertNotSame('', $category);

        $cases = [
            'published' => [Post::query()->published(), "post_status = 'publish'"],
            'status draft' => [Post::query()->status('draft'), "post_status = 'draft'"],
            'status private' => [Post::query()->status('private'), "post_status = 'private'"],
            'type page' => [Post::query()->type('page'), "post_type = 'page'"],
            'typeIn' => [Post::query()->typeIn(['post', 'page']), "post_type IN ('post', 'page')"],
            'slug' => [Post::query()->slug($slug), 'post_name = '.$this->sql->quote($slug)],
            'published posts' => [Post::query()->published()->type('post'), "post_status = 'publish' AND post_type = 'post'"],
            'taxonomy' => [
                Post::query()->taxonomy('category', $category),
                'ID IN (SELECT tr.object_id FROM wp_term_relationships tr JOIN wp_term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN wp_terms t ON t.term_id = tt.term_id WHERE tt.taxonomy = \'category\' AND t.slug = '.$this->sql->quote($category).')',
            ],
        ];

        foreach ($cases as $name => [$query, $where]) {
            $expected = array_map('intval', $this->sql->query("SELECT ID FROM wp_posts WHERE {$where} ORDER BY ID")->fetchAll(PDO::FETCH_COLUMN));
            $actual = array_map('intval', $query->orderBy('ID')->pluck('ID')->all());

            $this->assertNotSame([], $expected, "{$name}: the fixture should have matching rows");
            $this->assertSame($expected, $actual, $name);
        }
    }

    /**
     * @group TC-014
     */
    #[Group('TC-014')]
    public function test_aliases_read_a_real_post(): void
    {
        $row = $this->sql->query("SELECT * FROM wp_posts WHERE post_status = 'publish' AND post_type = 'post' ORDER BY ID LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($row);

        $post = Post::query()->findOrFail($row['ID']);

        $this->assertSame($row['post_title'], $post->title);
        $this->assertSame($row['post_content'], $post->content);
        $this->assertSame($row['post_name'], $post->slug);
        $this->assertSame($row['guid'], $post->url);
        $this->assertEquals($row['post_author'], $post->author_id);
        $this->assertSame($row['post_date'], $post->created_at->format('Y-m-d H:i:s'));
    }

    /**
     * @group TC-015
     */
    #[Group('TC-015')]
    public function test_newest_paginates_published_posts(): void
    {
        $total = (int) $this->wp->manifest()['counts']['posts_by_type_status']['post']['publish'];
        $dates = $this->sql->query("SELECT post_date FROM wp_posts WHERE post_status = 'publish' AND post_type = 'post' ORDER BY post_date DESC")->fetchAll(PDO::FETCH_COLUMN);

        $page = Post::query()->published()->type('post')->newest()->paginate(2);

        $this->assertSame($total, $page->total());
        $this->assertSame((int) ceil($total / 2), $page->lastPage());
        $this->assertCount(2, $page->items());
        $this->assertSame(
            array_slice($dates, 0, 2),
            $page->getCollection()->map(fn (Post $post): string => $post->created_at->format('Y-m-d H:i:s'))->all()
        );

        $oldest = Post::query()->published()->type('post')->oldest()->firstOrFail();
        $this->assertSame(end($dates), $oldest->created_at->format('Y-m-d H:i:s'));
    }

    /**
     * @group TC-016
     */
    #[Group('TC-016')]
    public function test_published_leaves_out_overdue_scheduled_posts(): void
    {
        $connection = Database::connect($this->connectionParams($this->wp))->getConnection('wordpress');
        $connection->beginTransaction();

        try {
            $id = $connection->table('posts')->insertGetId([
                'post_author' => 1, 'post_date' => '2001-01-01 00:00:00', 'post_date_gmt' => '2001-01-01 00:00:00',
                'post_content' => '', 'post_title' => 'Overdue', 'post_excerpt' => '', 'post_status' => 'future',
                'post_name' => 'overdue', 'to_ping' => '', 'pinged' => '', 'post_modified' => '2001-01-01 00:00:00',
                'post_modified_gmt' => '2001-01-01 00:00:00', 'post_content_filtered' => '', 'post_type' => 'post',
            ]);

            $this->assertNotContains($id, Post::query()->published()->pluck('ID')->map('intval')->all());
            $this->assertContains($id, Post::query()->publishedIncludingOverdue()->pluck('ID')->map('intval')->all());

            $scheduled = array_map('intval', $this->sql->query("SELECT ID FROM wp_posts WHERE post_status = 'future'")->fetchAll(PDO::FETCH_COLUMN));
            $this->assertNotSame([], $scheduled, 'The fixture has a post scheduled in the future.');
            $this->assertSame([], array_values(array_intersect($scheduled, Post::query()->publishedIncludingOverdue()->pluck('ID')->map('intval')->all())));
        } finally {
            $connection->rollBack();
        }

        $this->assertSame(0, Post::query()->where('ID', $id)->count());

        $query = Post::query()->type('post')->published();
        $plan = $connection->select('EXPLAIN '.$query->toSql(), $query->getBindings());
        $this->assertStringContainsString('type_status_date', (string) ((array) $plan[0])['possible_keys']);
    }
}
