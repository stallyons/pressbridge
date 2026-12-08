<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use LogicException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Exceptions\TermNotFound;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostTermWritesTest extends TestCase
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
     * term_taxonomy_id = term_id + 10, so an int matched on the wrong column fails.
     */
    private static function seed(Connection $db): void
    {
        $db->table('posts')->insert([
            ['ID' => 1, 'post_type' => 'post', 'post_status' => 'publish'],
            ['ID' => 2, 'post_type' => 'post', 'post_status' => 'draft'],
            ['ID' => 3, 'post_type' => 'post', 'post_status' => 'publish'],
            ['ID' => 4, 'post_type' => 'page', 'post_status' => 'publish'],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'PHP', 'slug' => 'php', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'Laravel', 'slug' => 'laravel', 'term_group' => 0],
            ['term_id' => 4, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
            ['term_id' => 5, 'name' => 'Sport', 'slug' => 'sport', 'term_group' => 0],
            ['term_id' => 6, 'name' => 'Local News', 'slug' => 'local', 'term_group' => 0],
            ['term_id' => 7, 'name' => 'Local News', 'slug' => 'local-two', 'term_group' => 0],
            ['term_id' => 8, 'name' => 'Laravel News', 'slug' => 'laravel-news', 'term_group' => 0],
            ['term_id' => 9, 'name' => 'tech news', 'slug' => 'tech', 'term_group' => 0],
            ['term_id' => 10, 'name' => 'Tech News', 'slug' => 'tech-news', 'term_group' => 0],
            ['term_id' => 11, 'name' => 'école', 'slug' => 'ecole', 'term_group' => 0],
            ['term_id' => 12, 'name' => 'Year', 'slug' => '2024', 'term_group' => 0],
            ['term_id' => 13, 'name' => '5', 'slug' => 'five', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 2],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 2],
            ['term_taxonomy_id' => 13, 'term_id' => 3, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 14, 'term_id' => 4, 'taxonomy' => 'genre', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 15, 'term_id' => 5, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 16, 'term_id' => 6, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 17, 'term_id' => 7, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 18, 'term_id' => 8, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 19, 'term_id' => 9, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 20, 'term_id' => 10, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 21, 'term_id' => 11, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 22, 'term_id' => 12, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 23, 'term_id' => 13, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 11, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 12, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 11, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 12, 'term_order' => 0],
        ]);
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function addCategory(int $id, string $name, string $slug): void
    {
        $this->db()->table('terms')->insert(['term_id' => $id, 'name' => $name, 'slug' => $slug, 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert([
            'term_taxonomy_id' => $id, 'term_id' => $id, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0,
        ]);
    }

    private function post(int $id): Post
    {
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @return list<int>
     */
    private function links(int $objectId, string $connection = 'wordpress'): array
    {
        $ids = array_map('intval', $this->db($connection)->table('term_relationships')
            ->where('object_id', $objectId)
            ->pluck('term_taxonomy_id')
            ->all());
        sort($ids);

        return $ids;
    }

    private function storedCount(int $termTaxonomyId): int
    {
        return (int) $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $termTaxonomyId)->value('count');
    }

    /**
     * @return array<string, int>
     */
    private function snapshot(): array
    {
        return [
            'terms' => $this->db()->table('terms')->count(),
            'term_taxonomy' => $this->db()->table('term_taxonomy')->count(),
            'term_relationships' => $this->db()->table('term_relationships')->count(),
            'count_sum' => (int) $this->db()->table('term_taxonomy')->sum('count'),
        ];
    }

    /**
     * The new term_taxonomy row of a term created by name in a taxonomy.
     *
     * @return array{term_id: int, slug: string, term_taxonomy_id: int, count: int, description: string, parent: int}
     */
    private function created(string $name, string $taxonomy): array
    {
        $row = (array) $this->db()->table('terms')
            ->join('term_taxonomy', 'term_taxonomy.term_id', '=', 'terms.term_id')
            ->where('terms.name', $name)
            ->where('term_taxonomy.taxonomy', $taxonomy)
            ->first(['terms.term_id', 'terms.slug', 'term_taxonomy.term_taxonomy_id', 'term_taxonomy.count', 'term_taxonomy.description', 'term_taxonomy.parent']);
        $this->assertNotSame([], $row, "term {$name} was not created in {$taxonomy}");

        return [
            'term_id' => (int) $row['term_id'],
            'slug' => (string) $row['slug'],
            'term_taxonomy_id' => (int) $row['term_taxonomy_id'],
            'count' => (int) $row['count'],
            'description' => (string) $row['description'],
            'parent' => (int) $row['parent'],
        ];
    }

    public function test_attach_by_slug_name_id_and_models(): void
    {
        $post = $this->post(1);

        $returned = $post->attachTerms('category', ['sport', 'local news'])
            ->attachTerms('post_tag', 3)
            ->attachTerms('post_tag', [Term::query()->find(8)])
            ->attachTerms('category', Taxonomy::query()->find(17));

        $this->assertSame($post, $returned);
        // sport by slug; "local news" by name, case-insensitive, lowest term_id (6 -> 16);
        // int 3 is term_id 3 (-> 13); Term 8 -> 18; Taxonomy 17 as given.
        $this->assertSame([11, 12, 13, 15, 16, 17, 18], $this->links(1));

        foreach ([13, 15, 16, 17, 18] as $id) {
            $this->assertSame(1, $this->storedCount($id), "count of {$id}");
        }

        $this->assertSame(2, $this->storedCount(11));
    }

    public function test_attach_is_idempotent(): void
    {
        $this->post(1)->attachTerms('category', 'sport');
        $this->post(1)->attachTerms('category', ['sport', 'Sport', 5]);

        $this->assertSame(1, $this->db()->table('term_relationships')->where('object_id', 1)->where('term_taxonomy_id', 15)->count());
        $this->assertSame(1, $this->storedCount(15));
    }

    public function test_create_makes_terms_with_slugs(): void
    {
        $terms = $this->db()->table('terms')->count();

        $this->post(1)->attachTerms('category', ['Laravel News'], create: true);

        $first = $this->created('Laravel News', 'category');
        // A new terms row, although post_tag already has a "laravel-news" term.
        $this->assertNotSame(8, $first['term_id']);
        $this->assertSame('laravel-news', $first['slug']);
        $this->assertSame('', $first['description']);
        $this->assertSame(0, $first['parent']);
        $this->assertSame(1, $first['count']);
        $this->assertSame(0, (int) $this->db()->table('terms')->where('term_id', $first['term_id'])->value('term_group'));

        $this->post(1)->attachTerms('category', ['Laravel  News!'], create: true);
        $this->assertSame('laravel-news-2', $this->created('Laravel  News!', 'category')['slug']);

        $this->post(1)->attachTerms('category', ['خبر'], create: true);
        $this->assertSame(strtolower(rawurlencode('خبر')), $this->created('خبر', 'category')['slug']);

        // Duplicates collapse: "brand" matches the slug of the "Brand" just created.
        $this->post(1)->attachTerms('category', ['Brand', 'brand'], create: true);
        $this->assertSame('brand', $this->created('Brand', 'category')['slug']);

        $this->assertSame($terms + 4, $this->db()->table('terms')->count());
        $this->assertContains($first['term_taxonomy_id'], $this->links(1));
    }

    public function test_missing_term_writes_nothing(): void
    {
        $before = $this->snapshot();

        try {
            $this->post(2)->attachTerms('category', ['news', 'nope', 999, 'zip']);
            $this->fail('TermNotFound expected');
        } catch (TermNotFound $e) {
            $this->assertSame(['nope', 999, 'zip'], $e->missing());
            $this->assertSame('Terms not found in taxonomy [category]: nope, 999, zip.', $e->getMessage());
            $this->assertInstanceOf(InvalidArgumentException::class, $e);
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], $this->links(2));
    }

    public function test_int_cannot_be_created(): void
    {
        $before = $this->snapshot();

        try {
            $this->post(1)->attachTerms('category', [999, 'Fresh'], create: true);
            $this->fail('TermNotFound expected');
        } catch (TermNotFound $e) {
            $this->assertSame([999], $e->missing());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_term_without_row_in_taxonomy_throws_even_with_create(): void
    {
        $fiction = Term::query()->find(4);
        $this->assertInstanceOf(Term::class, $fiction);
        $before = $this->snapshot();

        try {
            $this->post(1)->attachTerms('category', $fiction, create: true);
            $this->fail('TermNotFound expected');
        } catch (TermNotFound $e) {
            $this->assertSame([4], $e->missing());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_detach_some_and_all(): void
    {
        $this->post(1)->attachTerms('post_tag', ['laravel']);

        $this->post(1)->detachTerms('category', 'news');
        $this->assertSame([12, 13], $this->links(1));
        $this->assertSame(1, $this->storedCount(11));

        $this->post(1)->detachTerms('post_tag');
        $this->assertSame([], $this->links(1));
        $this->assertSame(1, $this->storedCount(12));
        $this->assertSame(0, $this->storedCount(13));

        // The other post's links are untouched.
        $this->assertSame([11, 12], $this->links(3));
    }

    public function test_sync_replaces_and_counts(): void
    {
        $this->post(1)->syncTerms('post_tag', ['laravel', Term::query()->find(8)]);

        $this->assertSame([11, 13, 18], $this->links(1));
        $this->assertSame(1, $this->storedCount(12));
        $this->assertSame(1, $this->storedCount(13));
        $this->assertSame(1, $this->storedCount(18));

        $this->post(1)->syncTerms('post_tag', []);

        $this->assertSame([11], $this->links(1));
        $this->assertSame(0, $this->storedCount(13));
        $this->assertSame(0, $this->storedCount(18));

        // null is the same as [].
        $this->post(1)->syncTerms('category', null);
        $this->assertSame([], $this->links(1));
        $this->assertSame(1, $this->storedCount(11));
    }

    public function test_sync_leaves_other_taxonomies_alone(): void
    {
        $this->post(1)->syncTerms('category', ['sport'], create: true);

        $this->assertSame([12, 15], $this->links(1));
        $this->assertSame(1, $this->storedCount(11));
        $this->assertSame(1, $this->storedCount(15));
        $this->assertSame(2, $this->storedCount(12));
    }

    public function test_unpublished_post_links_without_counting(): void
    {
        $this->post(2)->attachTerms('category', ['news', 'sport']);

        $this->assertSame([11, 15], $this->links(2));
        $this->assertSame(2, $this->storedCount(11));
        $this->assertSame(0, $this->storedCount(15));
    }

    public function test_tag_alias(): void
    {
        $this->post(1)->attachTerms('tag', 'laravel');
        $this->assertSame([11, 12, 13], $this->links(1));

        $this->post(1)->detachTerms('tag', 'php');
        $this->assertSame([11, 13], $this->links(1));

        $this->post(1)->syncTerms('tag', ['Laravel News']);
        $this->assertSame([11, 18], $this->links(1));
    }

    public function test_no_change_makes_no_writes(): void
    {
        $post = $this->post(1);
        $this->db()->enableQueryLog();

        $post->attachTerms('category', 'news');
        $post->syncTerms('category', ['news']);
        $post->detachTerms('category', 'sport');
        $post->syncTerms('genre', []);

        $writes = array_filter(
            $this->db()->getQueryLog(),
            static fn (array $entry): bool => preg_match('/^\s*(insert|update|delete)\b/i', (string) $entry['query']) === 1
        );
        $this->assertSame([], array_values($writes));
    }

    public function test_unsaved_post_throws(): void
    {
        foreach (['attach', 'detach', 'sync'] as $method) {
            try {
                match ($method) {
                    'attach' => (new Post)->attachTerms('category', 'news'),
                    'detach' => (new Post)->detachTerms('category'),
                    'sync' => (new Post)->syncTerms('category', ['news']),
                };
                $this->fail("{$method}: LogicException expected");
            } catch (LogicException $e) {
                $this->assertStringContainsString('saved', $e->getMessage());
            }
        }
    }

    public function test_model_from_other_connection_throws(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        WordPressSchema::create($this->db('second')->getPdo());
        $this->db('second')->table('terms')->insert(['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0]);
        $this->db('second')->table('term_taxonomy')->insert(['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category']);
        $before = $this->snapshot();

        $term = (new Term)->setConnection('second')->newQuery()->find(1);
        $this->assertInstanceOf(Term::class, $term);
        $taxonomy = (new Taxonomy)->setConnection('second')->newQuery()->find(11);
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);

        foreach ([$term, $taxonomy] as $model) {
            try {
                $this->post(2)->attachTerms('category', $model);
                $this->fail('InvalidArgumentException expected');
            } catch (InvalidArgumentException $e) {
                $this->assertNotInstanceOf(TermNotFound::class, $e);
                $this->assertStringContainsString('connection', $e->getMessage());
            }
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_taxonomy_model_of_other_taxonomy_throws(): void
    {
        $php = Taxonomy::query()->find(12);
        $this->assertInstanceOf(Taxonomy::class, $php);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('post_tag');

        $this->post(2)->attachTerms('category', $php);
    }

    public function test_writes_use_the_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $second = $this->db('second');
        WordPressSchema::create($second->getPdo(), 'wp_');
        WordPressSchema::create($second->getPdo(), 'wp_2_');
        $second->getPdo()->exec("INSERT INTO wp_2_posts (ID, post_type, post_status) VALUES (5, 'post', 'publish')");
        $second->getPdo()->exec("INSERT INTO wp_2_terms (term_id, name, slug) VALUES (1, 'News', 'news')");
        $second->getPdo()->exec("INSERT INTO wp_2_term_taxonomy (term_taxonomy_id, term_id, taxonomy, count) VALUES (11, 1, 'category', 0)");

        $post = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(5);
        $this->assertInstanceOf(Post::class, $post);

        $post->attachTerms('category', ['news', 'Fresh'], create: true);

        $pdo = $second->getPdo();
        $this->assertSame('2', (string) $pdo->query('SELECT COUNT(*) FROM wp_2_term_relationships WHERE object_id = 5')?->fetchColumn());
        $this->assertSame('1', (string) $pdo->query('SELECT count FROM wp_2_term_taxonomy WHERE term_taxonomy_id = 11')?->fetchColumn());
        $this->assertSame('fresh', (string) $pdo->query("SELECT slug FROM wp_2_terms WHERE name = 'Fresh'")?->fetchColumn());

        foreach (['wp_terms', 'wp_term_taxonomy', 'wp_term_relationships'] as $table) {
            $this->assertSame('0', (string) $pdo->query("SELECT COUNT(*) FROM {$table}")?->fetchColumn(), $table);
        }

        // The default connection is untouched.
        $this->assertSame([], $this->links(5));
    }

    public function test_failure_rolls_back_everything(): void
    {
        $before = $this->snapshot();
        // The last step fails: the count UPDATE, after the new term, its
        // term_taxonomy row and the links have been inserted.
        $this->db()->getPdo()->exec(
            "CREATE TRIGGER pb_refuse_count BEFORE UPDATE ON wp_term_taxonomy BEGIN SELECT RAISE(ABORT, 'count update refused'); END"
        );
        $this->db()->enableQueryLog();

        try {
            $this->post(1)->attachTerms('category', ['Brand New', 'sport'], create: true);
            $this->fail('QueryException expected');
        } catch (QueryException $e) {
            $this->assertStringContainsString('count update refused', $e->getMessage());
            $this->assertMatchesRegularExpression('/^update "wp_term_taxonomy"/', $e->getSql());
        }

        $queries = array_map(static fn (array $entry): string => (string) $entry['query'], $this->db()->getQueryLog());
        $this->assertNotSame([], preg_grep('/^insert into "wp_terms"/', $queries), 'the term was inserted');
        $this->assertNotSame([], preg_grep('/^insert or ignore into "wp_term_relationships"/', $queries), 'the links were inserted');

        $this->assertSame($before, $this->snapshot());
        $this->assertSame([11, 12], $this->links(1));
        $this->assertSame(0, $this->db()->table('terms')->where('name', 'Brand New')->count());
        $this->assertSame(0, $this->db()->transactionLevel());
    }

    public function test_name_match_ignores_case_and_collation(): void
    {
        // "tech news" (term 9) and "Tech News" (term 10): the lowest term_id
        // wins whatever the input's case and the column's collation.
        $this->post(2)->attachTerms('category', 'Tech News');
        $this->assertSame([19], $this->links(2));

        $this->post(2)->syncTerms('category', 'TECH NEWS');
        $this->assertSame([19], $this->links(2));

        // Non-ASCII case variants match too.
        $this->post(2)->syncTerms('category', 'ÉCOLE');
        $this->assertSame([21], $this->links(2));
    }

    public function test_name_match_does_not_scan_the_taxonomy(): void
    {
        $this->db()->enableQueryLog();

        $this->post(2)->attachTerms('category', ['Brand New Name'], create: true);

        foreach ($this->db()->getQueryLog() as $entry) {
            $sql = (string) $entry['query'];

            if (preg_match('/^\s*select\b/i', $sql) === 1 && str_contains($sql, '"wp_terms"')) {
                $this->assertMatchesRegularExpression('/"slug"\s*(=|in)/i', $sql, 'every terms select is narrowed: '.$sql);
            }
        }
    }

    public function test_numeric_string_is_a_slug_or_name_not_an_id(): void
    {
        $this->post(2)->attachTerms('category', '2024');
        $this->assertSame([22], $this->links(2), '"2024" is the slug of term 12');

        $this->post(2)->syncTerms('category', '5');
        $this->assertSame([23], $this->links(2), '"5" is the name of term 13, not term_id 5');

        $this->post(2)->syncTerms('category', 5);
        $this->assertSame([15], $this->links(2), 'int 5 is term_id 5');

        $this->expectException(TermNotFound::class);
        $this->post(2)->attachTerms('category', 2024);
    }

    public function test_attach_on_a_page(): void
    {
        $page = Page::query()->find(4);
        $this->assertInstanceOf(Page::class, $page);

        $this->assertSame($page, $page->attachTerms('category', 'news'));

        $this->assertSame([11], $this->links(4));
        $this->assertSame(3, $this->storedCount(11));
    }

    public function test_long_non_latin_slug_fits_the_column(): void
    {
        $name = str_repeat('خبر ', 30).'عاجل';
        $this->post(1)->attachTerms('category', [$name], create: true);
        $this->post(1)->attachTerms('category', [$name.' جديد'], create: true);

        $first = $this->created($name, 'category')['slug'];
        $second = $this->created($name.' جديد', 'category')['slug'];

        foreach ([$first, $second] as $slug) {
            $this->assertLessThanOrEqual(200, strlen($slug), $slug);
            $this->assertMatchesRegularExpression('/^(%[0-9a-f]{2}|[a-z0-9-])+$/', $slug, 'cut at a %xx boundary');
            $this->assertTrue(mb_check_encoding(rawurldecode($slug), 'UTF-8'), 'cut at a character boundary');
        }

        $this->assertStringStartsWith(strtolower(rawurlencode('خبر')), $first);
        $this->assertStringEndsWith('-2', $second);
        // Both names cut to the same base, so the second one gets the suffix.
        $this->assertStringStartsWith(substr($second, 0, -2), $first);
        $this->assertNotSame($first, $second);
        $this->assertGreaterThan(150, strlen($first), 'the slug is cut, not dropped');
    }

    public function test_loaded_taxonomies_are_refreshed(): void
    {
        $post = $this->post(1);
        $this->assertCount(2, $post->taxonomies);
        $this->assertFalse($post->hasTerm('category', 'sport'));

        $post->attachTerms('category', 'sport');

        $this->assertFalse($post->relationLoaded('taxonomies'));
        $this->assertCount(3, $post->taxonomies);
        $this->assertTrue($post->hasTerm('category', 'sport'));

        $post->detachTerms('category');

        $this->assertTrue($post->hasTerm('tag', 'php'));
        $this->assertFalse($post->hasTerm('category', 'sport'));
    }

    public function test_links_are_inserted_ignoring_a_racing_duplicate(): void
    {
        $this->db()->enableQueryLog();

        $this->post(2)->attachTerms('category', ['news', 'sport']);

        $inserts = array_values(array_filter(
            array_map(static fn (array $entry): string => (string) $entry['query'], $this->db()->getQueryLog()),
            static fn (string $sql): bool => str_contains($sql, '"wp_term_relationships"') && preg_match('/^\s*insert\b/i', $sql) === 1
        ));
        $this->assertCount(1, $inserts);
        $this->assertMatchesRegularExpression('/^insert or ignore into "wp_term_relationships"/i', $inserts[0]);
        $this->assertSame([11, 15], $this->links(2));
    }

    public function test_name_matches_its_html_escaped_stored_form(): void
    {
        $this->db()->table('terms')->insert([
            ['term_id' => 20, 'name' => 'Arts &amp; Crafts', 'slug' => 'arts-crafts', 'term_group' => 0],
            ['term_id' => 21, 'name' => 'Arts &amp; Crafts', 'slug' => 'arts-crafts-2', 'term_group' => 0],
            ['term_id' => 22, 'name' => '&lt;Code&gt; Tips', 'slug' => 'code-tips', 'term_group' => 0],
        ]);
        $this->db()->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 30, 'term_id' => 20, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 31, 'term_id' => 21, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 32, 'term_id' => 22, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);
        $terms = $this->db()->table('terms')->count();

        // The lowest term_id wins; no duplicate is created.
        $this->post(2)->attachTerms('category', ['Arts & Crafts', 'arts & CRAFTS', '<code> tips'], create: true);

        $this->assertSame([30, 32], $this->links(2));
        $this->assertSame($terms, $this->db()->table('terms')->count());
    }

    public function test_new_name_is_stored_without_tags_and_with_escaped_ampersands(): void
    {
        $terms = $this->db()->table('terms')->count();

        $this->post(1)->attachTerms('category', ['Arts & Crafts <b>bold</b>'], create: true);

        $created = $this->created('Arts &amp; Crafts bold', 'category');
        $this->assertSame('arts-crafts-bold', $created['slug']);

        // The stored form, and the name as typed again, find the same term.
        $this->post(2)->attachTerms('category', ['Arts &amp; Crafts bold', 'ARTS & crafts <i>bold</i>'], create: true);
        $this->assertSame([$created['term_taxonomy_id']], $this->links(2));

        // An &amp; already in the name is not escaped twice.
        $this->post(1)->attachTerms('category', ['Salt &amp; Pepper'], create: true);
        $this->assertSame('salt-pepper', $this->created('Salt &amp; Pepper', 'category')['slug']);

        $this->assertSame($terms + 2, $this->db()->table('terms')->count());
    }

    public function test_stray_angle_brackets_are_stored_as_typed(): void
    {
        $this->post(1)->attachTerms('category', ['1 < 2 > 0'], create: true);

        $this->assertSame('1-2-0', $this->created('1 < 2 > 0', 'category')['slug']);
    }

    public function test_angle_bracket_that_starts_no_tag_is_kept(): void
    {
        $this->post(1)->attachTerms('category', ['Size<10', 'a<b', 'x <'], create: true);

        $this->assertSame('size10', $this->created('Size<10', 'category')['slug']);
        $this->assertSame('ab', $this->created('a<b', 'category')['slug']);
        $this->assertSame('x', $this->created('x <', 'category')['slug']);
    }

    public function test_angle_bracket_name_does_not_match_the_name_before_it(): void
    {
        $this->addCategory(90, 'Size', 'size');
        $before = $this->snapshot();

        try {
            $this->post(1)->attachTerms('category', ['Size<10']);
            $this->fail('TermNotFound expected');
        } catch (TermNotFound $e) {
            $this->assertSame(['Size<10'], $e->missing());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_name_left_empty_by_removing_tags_matches_no_empty_name(): void
    {
        $this->addCategory(91, '', 'empty-name');
        $before = $this->snapshot();

        try {
            $this->post(1)->attachTerms('category', ['<b></b>']);
            $this->fail('TermNotFound expected');
        } catch (TermNotFound $e) {
            $this->assertSame(['<b></b>'], $e->missing());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_name_left_empty_by_removing_tags_throws(): void
    {
        $before = $this->snapshot();

        try {
            $this->post(1)->attachTerms('category', ['news', '<b></b>'], create: true);
            $this->fail('InvalidArgumentException expected');
        } catch (InvalidArgumentException $e) {
            $this->assertNotInstanceOf(TermNotFound::class, $e);
            $this->assertStringContainsString('<b></b>', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_name_length_is_checked_on_the_stored_name(): void
    {
        $before = $this->snapshot();

        // 200 characters typed, 204 stored: "&" is stored as "&amp;".
        try {
            $this->post(1)->attachTerms('category', [str_repeat('a', 196).' & b'], create: true);
            $this->fail('InvalidArgumentException expected');
        } catch (InvalidArgumentException $e) {
            $this->assertNotInstanceOf(TermNotFound::class, $e);
            $this->assertStringContainsString('200', $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot());

        // 207 characters typed, 200 stored once the tags are removed.
        $this->post(1)->attachTerms('category', [str_repeat('a', 200).'<b></b>'], create: true);
        $this->assertSame(1, $this->db()->table('terms')->where('name', str_repeat('a', 200))->count());
    }

    public function test_at_sign_is_dropped_from_a_new_slug(): void
    {
        $this->post(1)->attachTerms('category', ['Email @ Work', 'me@home'], create: true);

        $this->assertSame('email-work', $this->created('Email @ Work', 'category')['slug']);
        $this->assertSame('mehome', $this->created('me@home', 'category')['slug']);
    }

    public function test_new_name_longer_than_the_column_throws_before_writing(): void
    {
        $post = $this->post(1);
        $before = $this->snapshot();
        $this->db()->enableQueryLog();

        try {
            $post->attachTerms('category', ['news', str_repeat('é', 201)], create: true);
            $this->fail('InvalidArgumentException expected');
        } catch (InvalidArgumentException $e) {
            $this->assertNotInstanceOf(TermNotFound::class, $e);
            $this->assertStringContainsString('200', $e->getMessage());
        }

        $this->assertSame([], $this->db()->getQueryLog(), 'no query ran, no transaction opened');
        $this->assertSame($before, $this->snapshot());

        // 200 characters fit.
        $this->post(1)->attachTerms('category', [str_repeat('é', 200)], create: true);
        $this->assertSame(1, $this->db()->table('terms')->where('name', str_repeat('é', 200))->count());
    }
}
