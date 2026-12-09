<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostTaxonomiesTest extends TestCase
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
            ['ID' => 1, 'post_title' => 'Post one', 'post_type' => 'post'],
            ['ID' => 2, 'post_title' => 'A page', 'post_type' => 'page'],
            ['ID' => 3, 'post_title' => 'Post three', 'post_type' => 'post'],
            ['ID' => 4, 'post_title' => 'Post four', 'post_type' => 'post'],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Local news', 'slug' => 'local-news', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'PHP', 'slug' => 'php', 'term_group' => 0],
            ['term_id' => 4, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 1, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 2],
            ['term_taxonomy_id' => 2, 'term_id' => 2, 'taxonomy' => 'category', 'description' => '', 'parent' => 1, 'count' => 1],
            ['term_taxonomy_id' => 3, 'term_id' => 3, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 1],
            ['term_taxonomy_id' => 4, 'term_id' => 4, 'taxonomy' => 'genre', 'description' => '', 'parent' => 0, 'count' => 1],
            // Orphan: its term (77) does not exist.
            ['term_taxonomy_id' => 10, 'term_id' => 77, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 1],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 3, 'term_order' => 2],
            ['object_id' => 1, 'term_taxonomy_id' => 10, 'term_order' => 0],
            ['object_id' => 2, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 2, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 4, 'term_order' => 0],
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
     * @param  iterable<Taxonomy>  $taxonomies
     * @return list<int>
     */
    private static function ids(iterable $taxonomies): array
    {
        $ids = [];

        foreach ($taxonomies as $taxonomy) {
            $ids[] = (int) $taxonomy->term_taxonomy_id;
        }

        sort($ids);

        return $ids;
    }

    public function test_taxonomies_relation(): void
    {
        $taxonomies = $this->post(1)->taxonomies;

        $this->assertSame([1, 3, 10], self::ids($taxonomies));
        $this->assertContainsOnlyInstancesOf(Taxonomy::class, $taxonomies);

        $tag = $taxonomies->firstWhere('term_taxonomy_id', 3);
        $this->assertInstanceOf(Taxonomy::class, $tag);
        $this->assertSame('PHP', $tag->name);
        $this->assertSame(2, (int) $tag->getRelation('pivot')->getAttribute('term_order'));

        $this->assertSame([2, 4], self::ids($this->post(3)->taxonomies));
    }

    public function test_terms_groups_by_taxonomy_with_tag_key(): void
    {
        $this->assertEquals(['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']], $this->post(1)->terms);
        $this->assertEquals(['category' => ['local-news' => 'Local news'], 'genre' => ['fiction' => 'Fiction']], $this->post(3)->terms);
        $this->assertSame([], $this->post(4)->terms);
    }

    public function test_has_term_accepts_an_integer_like_slug_as_int_or_string(): void
    {
        $this->db()->table('terms')->insert(['term_id' => 20, 'name' => 'Year', 'slug' => '2024', 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 20, 'term_id' => 20, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 1]);
        $this->db()->table('term_relationships')->insert(['object_id' => 4, 'term_taxonomy_id' => 20]);

        $post = $this->post(4);
        $this->assertTrue($post->hasTerm('category', 2024));
        $this->assertTrue($post->hasTerm('category', '2024'));
        $this->assertFalse($post->hasTerm('category', 2025));
    }

    public function test_has_term_accepts_tag_and_post_tag(): void
    {
        $post = $this->post(1);

        $this->assertTrue($post->hasTerm('tag', 'php'));
        $this->assertTrue($post->hasTerm('post_tag', 'php'));
        $this->assertTrue($post->hasTerm('category', 'news'));
        $this->assertFalse($post->hasTerm('category', 'php'));
        $this->assertFalse($post->hasTerm('category', 'local-news'));
        $this->assertFalse($post->hasTerm('genre', 'fiction'));
        $this->assertTrue($this->post(3)->hasTerm('genre', 'fiction'));
    }

    public function test_keywords_and_keywords_str(): void
    {
        $post = $this->post(1);

        $keywords = $post->keywords;
        sort($keywords);
        $this->assertSame(['News', 'PHP'], $keywords);

        $str = explode(',', $post->keywords_str);
        sort($str);
        $this->assertSame(['News', 'PHP'], $str);
        $this->assertSame(implode(',', $post->keywords), $post->keywords_str);

        $this->assertSame([], $this->post(4)->keywords);
        $this->assertSame('', $this->post(4)->keywords_str);
    }

    public function test_taxonomies_scopes_through_relation(): void
    {
        $post = $this->post(1);

        $this->assertSame([1, 10], self::ids($post->taxonomies()->category()->get()));
        $this->assertSame([1], self::ids($post->taxonomies()->slug('news')->get()));
        $this->assertSame([3], self::ids($post->taxonomies()->name('post_tag')->get()));
        $this->assertSame([4], self::ids($this->post(3)->taxonomies()->name('genre')->get()));
    }

    /**
     * @group TC-050
     */
    #[Group('TC-050')]
    public function test_orphan_taxonomy_never_throws(): void
    {
        $post = $this->post(1);

        $orphan = $post->taxonomies->firstWhere('term_taxonomy_id', 10);
        $this->assertInstanceOf(Taxonomy::class, $orphan);
        $this->assertNull($orphan->term);
        $this->assertNull($orphan->name);
        $this->assertNull($orphan->slug);

        $this->assertSame(['news' => 'News'], $post->terms['category']);
        $this->assertNotContains(null, $post->keywords);
        $this->assertCount(2, $post->keywords);
        $this->assertFalse($post->hasTerm('category', ''));

        $this->assertNotContains(10, self::ids(Taxonomy::query()->slug('news')->get()));
        $this->assertSame([], self::ids(Taxonomy::query()->slug('missing')->get()));

        $eager = Post::query()->with('taxonomies')->find(1);
        $this->assertInstanceOf(Post::class, $eager);
        $this->assertEquals(['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']], $eager->terms);
    }

    public function test_relations_keep_the_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        WordPressSchema::create($this->db('second')->getPdo(), 'wp_2_');
        $second = $this->db('second');
        $second->setTablePrefix('wp_2_');
        self::seed($second);
        $second->table('terms')->where('term_id', 1)->update(['name' => 'News two']);
        $second->table('term_relationships')->where('object_id', 1)->where('term_taxonomy_id', 3)->delete();
        $second->setTablePrefix('wp_');

        $post = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(1);
        $this->assertInstanceOf(Post::class, $post);

        $this->assertSame([1, 10], self::ids($post->taxonomies));
        $this->assertSame('wp_2_', $post->taxonomies->first()?->getTablePrefix());
        $this->assertSame(['category' => ['news' => 'News two']], $post->terms);
        $this->assertSame([1, 10], self::ids($post->taxonomies()->category()->get()));

        $eager = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->with('taxonomies')->find(1);
        $this->assertSame(['News two'], $eager?->keywords);
    }

    public function test_eager_taxonomies_cost_constant_queries(): void
    {
        $this->seedTaggedPosts(5, 5);
        [$few, $fewPosts] = $this->eagerTaxonomyQueries();

        $this->seedTaggedPosts(6, 20);
        [$many, $manyPosts] = $this->eagerTaxonomyQueries();

        $this->assertSame(5, $fewPosts);
        $this->assertSame(20, $manyPosts);
        $this->assertSame($few, $many);
        // posts, taxonomies (joined with the pivot) and their terms.
        $this->assertSame(3, $few);
    }

    /**
     * Posts $from to $to, each filed under "news" and tagged "php".
     */
    private function seedTaggedPosts(int $from, int $to): void
    {
        foreach (range($from, $to) as $id) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => 'Post '.$id, 'post_type' => 'post']);
            $this->db()->table('term_relationships')->insert([
                ['object_id' => $id, 'term_taxonomy_id' => 1, 'term_order' => 0],
                ['object_id' => $id, 'term_taxonomy_id' => 3, 'term_order' => 0],
            ]);
        }
    }

    /**
     * Loads posts 1 to 20 with their taxonomies and reads terms, keywords and
     * hasTerm() on each.
     *
     * @return array{int, int} the queries run, and the number of posts loaded
     */
    private function eagerTaxonomyQueries(): array
    {
        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();

        $posts = Post::query()->with('taxonomies')->whereBetween('ID', [1, 20])->orderBy('ID')->get();

        foreach ($posts as $post) {
            $this->assertIsArray($post->terms);
            $this->assertIsArray($post->keywords);
            $this->assertIsString($post->keywords_str);
            $post->hasTerm('tag', 'php');
        }

        $this->assertTrue($posts->last()?->hasTerm('category', 'news'));
        $queries = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        return [$queries, $posts->count()];
    }

    public function test_terms_are_not_appended(): void
    {
        $post = $this->post(1);

        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();
        $array = $post->toArray();

        $this->assertSame([], $this->db()->getQueryLog());
        $this->assertArrayNotHasKey('terms', $array);
        $this->assertArrayNotHasKey('keywords', $array);
        $this->assertArrayNotHasKey('keywords_str', $array);
        $this->assertArrayNotHasKey('taxonomies', $array);

        $appended = $post->append(['terms', 'keywords', 'keywords_str'])->toArray();
        $this->assertEquals(['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']], $appended['terms']);
        $this->assertCount(2, $appended['keywords']);
        $this->assertIsString($appended['keywords_str']);
    }
}
