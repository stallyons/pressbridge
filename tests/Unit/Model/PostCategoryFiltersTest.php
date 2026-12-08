<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostCategoryFiltersTest extends TestCase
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

    /**
     * Categories news > local-news > street and sports; a php tag; a genre row
     * whose parent column is news's term_id. Every term_taxonomy_id differs
     * from its term_id.
     */
    private static function seed(Connection $db): void
    {
        $db->table('posts')->insert([
            ['ID' => 1, 'post_title' => 'News post', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 1],
            ['ID' => 2, 'post_title' => 'Local post', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 2],
            ['ID' => 3, 'post_title' => 'Street post', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 1],
            ['ID' => 4, 'post_title' => 'Sports post', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 3],
            ['ID' => 5, 'post_title' => 'Genre post', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 2],
            ['ID' => 6, 'post_title' => 'News page', 'post_type' => 'page', 'post_status' => 'publish', 'post_author' => 1],
            ['ID' => 7, 'post_title' => 'News draft', 'post_type' => 'post', 'post_status' => 'draft', 'post_author' => 1],
            ['ID' => 8, 'post_title' => 'No terms', 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => 3],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Local news', 'slug' => 'local-news', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'Street', 'slug' => 'street', 'term_group' => 0],
            ['term_id' => 4, 'name' => 'PHP', 'slug' => 'php', 'term_group' => 0],
            ['term_id' => 5, 'name' => 'Sports', 'slug' => 'sports', 'term_group' => 0],
            ['term_id' => 7, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'category', 'description' => '', 'parent' => 1, 'count' => 0],
            ['term_taxonomy_id' => 13, 'term_id' => 3, 'taxonomy' => 'category', 'description' => '', 'parent' => 2, 'count' => 0],
            ['term_taxonomy_id' => 14, 'term_id' => 4, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 15, 'term_id' => 5, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 17, 'term_id' => 7, 'taxonomy' => 'genre', 'description' => '', 'parent' => 1, 'count' => 0],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 14, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 11, 'term_order' => 1],
            ['object_id' => 2, 'term_taxonomy_id' => 12, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 13, 'term_order' => 0],
            ['object_id' => 4, 'term_taxonomy_id' => 15, 'term_order' => 0],
            ['object_id' => 5, 'term_taxonomy_id' => 17, 'term_order' => 0],
            ['object_id' => 6, 'term_taxonomy_id' => 11, 'term_order' => 0],
            ['object_id' => 7, 'term_taxonomy_id' => 11, 'term_order' => 0],
        ]);
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function post(int $id): Post
    {
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @param  PostBuilder<Post>  $query
     * @return list<int>
     */
    private static function ids(PostBuilder $query): array
    {
        $ids = array_map('intval', $query->pluck('ID')->all());
        sort($ids);

        return $ids;
    }

    /**
     * @group TC-048
     */
    #[Group('TC-048')]
    public function test_main_category_skips_tags(): void
    {
        $this->assertSame('News', $this->post(1)->main_category);
        $this->assertSame('Local news', $this->post(2)->main_category);
    }

    public function test_main_category_orders_by_term_order_then_id(): void
    {
        $this->db()->table('term_relationships')->insert([
            ['object_id' => 8, 'term_taxonomy_id' => 15, 'term_order' => 0],
            ['object_id' => 8, 'term_taxonomy_id' => 11, 'term_order' => 0],
            ['object_id' => 4, 'term_taxonomy_id' => 11, 'term_order' => 2],
        ]);
        $this->db()->table('term_relationships')->where('object_id', 4)->where('term_taxonomy_id', 15)->update(['term_order' => 1]);

        $this->assertSame('News', $this->post(8)->main_category);
        $this->assertSame('Sports', $this->post(4)->main_category);
    }

    public function test_main_category_falls_back_to_uncategorized(): void
    {
        $this->assertSame('Uncategorized', $this->post(8)->main_category);
        $this->assertSame('Uncategorized', $this->post(5)->main_category);
    }

    public function test_main_category_uses_loaded_taxonomies(): void
    {
        $post = Post::query()->with('taxonomies')->find(1);
        $this->assertInstanceOf(Post::class, $post);

        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();
        $category = $post->main_category;
        $queries = $this->db()->getQueryLog();
        $this->db()->disableQueryLog();

        $this->assertSame('News', $category);
        $this->assertSame([], $queries);
    }

    public function test_in_categories_by_id_and_slug(): void
    {
        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();
        $query = Post::query()->inCategories(['news', 5]);
        $this->assertSame([], $this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        $this->assertSame([1, 4, 6, 7], self::ids($query));
        $this->assertSame([1, 6, 7], self::ids(Post::query()->inCategories('news')));
        $this->assertSame([1, 6, 7], self::ids(Post::query()->inCategories(1)));
        $this->assertSame([2], self::ids(Post::query()->inCategories(['local-news'])));
        // A tag is never a category, by id or by slug.
        $this->assertSame([], self::ids(Post::query()->inCategories([4, 'php'])));
    }

    public function test_in_categories_include_children(): void
    {
        $this->assertSame([1, 2, 3, 6, 7], self::ids(Post::query()->inCategories('news', true)));
        $this->assertSame([1, 2, 3, 6, 7], self::ids(Post::query()->inCategories([1], includeChildren: true)));
        $this->assertSame([2, 3], self::ids(Post::query()->inCategories('local-news', true)));
        $this->assertSame([2, 3, 4], self::ids(Post::query()->inCategories([2, 'sports'], true)));
    }

    public function test_include_children_reads_one_query_per_level(): void
    {
        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();
        // Overlapping roots: local-news is already below news.
        $query = Post::query()->inCategories(['news', 2], true);
        $queries = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        // Resolve the roots, read the level below them (street), then the empty level below street.
        $this->assertSame(3, $queries);
        $this->assertSame([1, 2, 3, 6, 7], self::ids($query));
    }

    public function test_not_in_categories(): void
    {
        $this->assertSame([2, 3, 4, 5, 8], self::ids(Post::query()->notInCategories('news')));
        $this->assertSame([4, 5, 8], self::ids(Post::query()->notInCategories('news', true)));
        $this->assertSame([1, 4, 5, 6, 7, 8], self::ids(Post::query()->notInCategories([2], true)));
        $this->assertSame([1, 2, 3, 5, 6, 7, 8], self::ids(Post::query()->notInCategories(5)));
    }

    public function test_unknown_categories(): void
    {
        $all = [1, 2, 3, 4, 5, 6, 7, 8];

        $this->assertSame([], self::ids(Post::query()->inCategories(['nope'])));
        $this->assertSame([], self::ids(Post::query()->inCategories(['nope'], true)));
        $this->assertSame([], self::ids(Post::query()->inCategories([])));
        $this->assertSame([], self::ids(Post::query()->inCategories([], true)));
        $this->assertSame($all, self::ids(Post::query()->notInCategories(['nope'])));
        $this->assertSame($all, self::ids(Post::query()->notInCategories(['nope'], true)));
        $this->assertSame([2, 3, 4, 5, 8], self::ids(Post::query()->notInCategories(['nope', 'news'])));
    }

    public function test_by_and_not_by_authors(): void
    {
        $this->assertSame([1, 3, 6, 7], self::ids(Post::query()->byAuthors(1)));
        $this->assertSame([1, 2, 3, 5, 6, 7], self::ids(Post::query()->byAuthors([1, 2])));
        $this->assertSame([2, 4, 5, 8], self::ids(Post::query()->notByAuthors(1)));
        $this->assertSame([4, 8], self::ids(Post::query()->notByAuthors([1, 2])));
    }

    public function test_scopes_compose_with_type_and_status(): void
    {
        $this->assertSame([1, 3], self::ids(Post::query()->type('post')->published()->inCategories('news', true)->byAuthors(1)));
        $this->assertSame([2], self::ids(Post::query()->published()->inCategories('news', true)->notByAuthors(1)));
        $this->assertSame([5, 8], self::ids(Post::query()->type('post')->notInCategories('news', true)->notInCategories('sports')));
    }

    public function test_include_children_reads_the_post_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        WordPressSchema::create($this->db('second')->getPdo(), 'wp_2_');
        $second = $this->db('second');
        $second->setTablePrefix('wp_2_');
        self::seed($second);
        // On the second site, street hangs under sports instead of local-news.
        $second->table('term_taxonomy')->where('term_taxonomy_id', 13)->update(['parent' => 5]);
        $second->setTablePrefix('wp_');

        $query = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();

        $this->assertSame([1, 2, 6, 7], self::ids((clone $query)->inCategories('news', true)));
        $this->assertSame([3, 4], self::ids((clone $query)->inCategories('sports', true)));
        $this->assertSame('Local news', (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(2)?->main_category);
    }

    public function test_categories_without_children_read_the_post_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        WordPressSchema::create($this->db('second')->getPdo(), 'wp_2_');
        $second = $this->db('second');
        $second->setTablePrefix('wp_2_');
        self::seed($second);
        $second->setTablePrefix('wp_');

        $query = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();

        $this->assertSame([1, 6, 7], self::ids((clone $query)->inCategories('news')));
        $this->assertSame([4], self::ids((clone $query)->inCategories('sports')));
        $this->assertSame([2, 3, 5, 8], self::ids((clone $query)->notInCategories('news')->notInCategories('sports')));
    }
}
