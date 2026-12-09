<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\TermCounter;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class TermCounterTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        self::seed($this->db());
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private static function seed(Connection $db): void
    {
        $db->table('posts')->insert([
            ['ID' => 1, 'post_type' => 'post', 'post_status' => 'publish', 'post_parent' => 0],
            ['ID' => 2, 'post_type' => 'post', 'post_status' => 'draft', 'post_parent' => 0],
            ['ID' => 3, 'post_type' => 'post', 'post_status' => 'private', 'post_parent' => 0],
            ['ID' => 4, 'post_type' => 'post', 'post_status' => 'future', 'post_parent' => 0],
            ['ID' => 5, 'post_type' => 'post', 'post_status' => 'trash', 'post_parent' => 0],
            ['ID' => 6, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => 1],
            ['ID' => 7, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => 2],
            ['ID' => 8, 'post_type' => 'nav_menu_item', 'post_status' => 'publish', 'post_parent' => 0],
            ['ID' => 9, 'post_type' => 'nav_menu_item', 'post_status' => 'draft', 'post_parent' => 0],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Photos', 'slug' => 'photos', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'Main menu', 'slug' => 'main-menu', 'term_group' => 0],
            ['term_id' => 4, 'name' => 'Stale', 'slug' => 'stale', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 1, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 2, 'term_id' => 2, 'taxonomy' => 'media_tag', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 3, 'term_id' => 3, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 4, 'term_id' => 4, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 42],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 2, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 4, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 5, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 6, 'term_taxonomy_id' => 2, 'term_order' => 0],
            ['object_id' => 7, 'term_taxonomy_id' => 2, 'term_order' => 0],
            ['object_id' => 8, 'term_taxonomy_id' => 3, 'term_order' => 0],
            ['object_id' => 9, 'term_taxonomy_id' => 3, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 4, 'term_order' => 0],
        ]);
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function storedCount(int $termTaxonomyId, string $connection = 'wordpress', string $table = 'wp_term_taxonomy'): int
    {
        $stmt = $this->db($connection)->getPdo()->prepare("SELECT count FROM {$table} WHERE term_taxonomy_id = ?");
        $stmt->execute([$termTaxonomyId]);

        return (int) $stmt->fetchColumn();
    }

    public function test_counts_published_posts_only(): void
    {
        $this->assertSame(1, TermCounter::count(new Post, 1));

        TermCounter::recount(new Post, [1]);

        $this->assertSame(1, $this->storedCount(1));
    }

    public function test_attachments_do_not_count(): void
    {
        // Attachment 6 hangs under published post 1; attachment 7 under draft
        // post 2. WordPress counted neither for post_tag in any fixture.
        $this->assertSame(0, TermCounter::count(new Post, 2));
    }

    public function test_nav_menu_counts_published_items_only(): void
    {
        // Item 8 is published, item 9 a draft: WordPress counted 1.
        $this->assertNotContains('nav_menu', TermCounter::GENERIC_TAXONOMIES);

        $this->assertSame(1, TermCounter::count(new Post, 3));

        TermCounter::recount(new Post, [3]);

        $this->assertSame(1, $this->storedCount(3));
    }

    public function test_generic_taxonomy_counts_every_link(): void
    {
        $this->assertSame(['link_category'], TermCounter::GENERIC_TAXONOMIES);

        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', 3)->update(['taxonomy' => 'link_category']);

        $this->assertSame(2, TermCounter::count(new Post, 3));
    }

    public function test_recount_updates_only_given_rows(): void
    {
        TermCounter::recount(new Post, [1, 2, 3]);

        $this->assertSame(1, $this->storedCount(1));
        $this->assertSame(0, $this->storedCount(2));
        $this->assertSame(1, $this->storedCount(3));
        $this->assertSame(42, $this->storedCount(4), 'an unlisted row keeps its stale count');
    }

    public function test_empty_list_makes_no_query(): void
    {
        $this->db()->enableQueryLog();

        TermCounter::recount(new Post, []);

        $this->assertSame([], $this->db()->getQueryLog());
        $this->assertSame(42, $this->storedCount(4));
    }

    public function test_recount_uses_the_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $second = $this->db('second');
        WordPressSchema::create($second->getPdo(), 'wp_');
        WordPressSchema::create($second->getPdo(), 'wp_2_');
        $second->getPdo()->exec("INSERT INTO wp_2_posts (ID, post_type, post_status) VALUES (1, 'post', 'publish'), (2, 'post', 'publish')");
        $second->getPdo()->exec("INSERT INTO wp_2_term_taxonomy (term_taxonomy_id, term_id, taxonomy, count) VALUES (1, 1, 'category', 0)");
        $second->getPdo()->exec('INSERT INTO wp_2_term_relationships (object_id, term_taxonomy_id) VALUES (1, 1), (2, 1)');
        // The unprefixed site's tables say otherwise: a recount there would give 0.
        $second->getPdo()->exec("INSERT INTO wp_term_taxonomy (term_taxonomy_id, term_id, taxonomy, count) VALUES (1, 1, 'category', 7)");

        $context = (new Post)->setConnection('second')->setTablePrefix('wp_2_');

        $this->assertSame(2, TermCounter::count($context, 1));

        TermCounter::recount($context, [1]);

        $this->assertSame(2, $this->storedCount(1, 'second', 'wp_2_term_taxonomy'));
        $this->assertSame(7, $this->storedCount(1, 'second', 'wp_term_taxonomy'));
    }
}
