<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\TaxonomyBuilder;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Tag;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\TermRelationship;
use Stallyons\PressBridge\Tests\Support\Models\Genre;
use Stallyons\PressBridge\Tests\Support\Models\PostWithCategories;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class TaxonomyTest extends TestCase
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
        if (method_exists(Model::class, 'preventAccessingMissingAttributes')) {
            Model::preventAccessingMissingAttributes(false);
        }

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
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Local news', 'slug' => 'local-news', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'Tag one', 'slug' => 'tag-one', 'term_group' => 0],
            ['term_id' => 4, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
            ['term_id' => 5, 'name' => 'Main menu', 'slug' => 'main-menu', 'term_group' => 0],
            ['term_id' => 9, 'name' => 'Nine', 'slug' => 'nine', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 1, 'term_id' => 1, 'taxonomy' => 'category', 'description' => 'All news', 'parent' => 0, 'count' => 2],
            ['term_taxonomy_id' => 2, 'term_id' => 2, 'taxonomy' => 'category', 'description' => '', 'parent' => 1, 'count' => 1],
            ['term_taxonomy_id' => 3, 'term_id' => 3, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 1],
            ['term_taxonomy_id' => 4, 'term_id' => 4, 'taxonomy' => 'genre', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 9, 'term_id' => 5, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
            // Orphan: its term (77) does not exist.
            ['term_taxonomy_id' => 10, 'term_id' => 77, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 1],
        ]);
        $db->table('term_relationships')->insert([
            ['object_id' => 1, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 2, 'term_taxonomy_id' => 1, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 3, 'term_order' => 0],
            ['object_id' => 3, 'term_taxonomy_id' => 2, 'term_order' => 0],
            ['object_id' => 1, 'term_taxonomy_id' => 10, 'term_order' => 0],
        ]);
        $db->table('termmeta')->insert([
            ['term_id' => 5, 'meta_key' => 'color', 'meta_value' => 'blue'],
            ['term_id' => 9, 'meta_key' => 'color', 'meta_value' => 'red'],
            ['term_id' => 1, 'meta_key' => 'pb_term_note', 'meta_value' => 'Note'],
        ]);
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function taxonomy(int $id): Taxonomy
    {
        $taxonomy = Taxonomy::query()->find($id);
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);

        return $taxonomy;
    }

    /**
     * @param  mixed  $query
     * @return list<int>
     */
    private function ids($query, string $key = 'term_taxonomy_id'): array
    {
        $ids = array_map('intval', $query->pluck($key)->all());
        sort($ids);

        return $ids;
    }

    public function test_term_and_taxonomy_relations(): void
    {
        $term = Term::query()->find(1);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertInstanceOf(Taxonomy::class, $term->taxonomy);
        $this->assertSame(1, (int) $term->taxonomy->term_taxonomy_id);

        $taxonomy = $this->taxonomy(1);
        $this->assertInstanceOf(Term::class, $taxonomy->term);
        $this->assertSame('News', $taxonomy->term->name);
        $this->assertSame([1, 2], $this->ids($taxonomy->posts, 'ID'));

        $relationship = TermRelationship::query()->where('object_id', 1)->where('term_taxonomy_id', 3)->first();
        $this->assertInstanceOf(TermRelationship::class, $relationship);
        $this->assertSame('object_id', $relationship->getKeyName());
        $this->assertInstanceOf(Post::class, $relationship->post);
        $this->assertSame('Post one', $relationship->post->post_title);
        $this->assertInstanceOf(Taxonomy::class, $relationship->taxonomy);
        $this->assertSame('post_tag', $relationship->taxonomy->getAttribute('taxonomy'));
    }

    public function test_taxonomy_forwards_term_attributes(): void
    {
        $taxonomy = $this->taxonomy(1);

        $this->assertSame('News', $taxonomy->name);
        $this->assertSame('news', $taxonomy->slug);
        $this->assertSame(0, (int) $taxonomy->term_group);
        $this->assertTrue(isset($taxonomy->name));
        $this->assertFalse(isset($taxonomy->nothing_here));
        $this->assertNull($taxonomy->nothing_here);

        // A term_taxonomy column always wins over a term attribute of the same name.
        $term = new Term;
        $term->forceFill(['name' => 'Forced', 'description' => 'Term side', 'count' => 99, 'taxonomy' => 'nope']);
        $taxonomy->setRelation('term', $term);

        $this->assertSame('Forced', $taxonomy->name);
        $this->assertSame('All news', $taxonomy->description);
        $this->assertSame(2, (int) $taxonomy->count);
        $this->assertSame('category', $taxonomy->taxonomy);

        // A column left out of the select is still the taxonomy's, never the term's.
        $partial = Taxonomy::query()->select(['term_taxonomy_id', 'term_id'])->find(1);
        $this->assertInstanceOf(Taxonomy::class, $partial);
        $partial->setRelation('term', $term);
        $this->assertNull($partial->description);
    }

    public function test_scopes(): void
    {
        $this->assertInstanceOf(TaxonomyBuilder::class, Taxonomy::query());
        $this->assertInstanceOf(TaxonomyBuilder::class, Taxonomy::query()->category());

        $this->assertSame([1, 2, 10], $this->ids(Taxonomy::query()->category()));
        $this->assertSame([9], $this->ids(Taxonomy::query()->menu()));
        $this->assertSame([4], $this->ids(Taxonomy::query()->name('genre')));
        $this->assertSame([1], $this->ids(Taxonomy::query()->slug('news')));
        $this->assertSame([2], $this->ids(Taxonomy::query()->category()->slug('local-news')));
        $this->assertSame([], $this->ids(Taxonomy::query()->menu()->slug('news')));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Taxonomy::query()->slug(null)));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Taxonomy::query()->slug('')));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Taxonomy::query()->slug()));

        // term() on the builder is the slug() scope; on a model it is the relation.
        // (Taxonomy::term() cannot be called statically: PHP finds the instance method first.)
        $this->assertSame([3], $this->ids(Taxonomy::query()->term('tag-one')));
        $this->assertSame([1], $this->ids(Taxonomy::query()->category()->term('news')));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Taxonomy::query()->term()));
        $this->assertInstanceOf(BelongsTo::class, $this->taxonomy(3)->term());
        $this->assertSame([3], $this->ids(Taxonomy::query()->whereHas('term', function ($query): void {
            $query->where('slug', 'tag-one');
        })));

        // Static calls reach the scopes too.
        $this->assertSame([1, 2, 10], $this->ids(Taxonomy::category()));
        $this->assertSame([1], $this->ids(Taxonomy::slug('news')));
    }

    public function test_category_and_tag_are_constrained(): void
    {
        $this->assertSame([1, 2, 10], $this->ids(Category::query()));
        $this->assertSame([3], $this->ids(Tag::query()));
        $this->assertNull(Category::query()->find(3));
        $this->assertNull(Tag::query()->find(1));
        $this->assertInstanceOf(Category::class, Category::query()->find(1));
        $this->assertInstanceOf(Tag::class, Tag::query()->find(3));
        $this->assertSame([1], $this->ids(Category::query()->slug('news')));
        $this->assertSame([], $this->ids(Tag::query()->slug('news')));

        // Rows read through Taxonomy stay plain Taxonomy models.
        $this->assertSame(Taxonomy::class, get_class($this->taxonomy(1)));
    }

    public function test_subclass_constraint_applies_through_relations(): void
    {
        $post = PostWithCategories::query()->find(1);
        $this->assertInstanceOf(PostWithCategories::class, $post);
        $this->assertSame([1, 10], $this->ids($post->categories));
        $this->assertSame([1, 10], $this->ids($post->categories(), 'term_taxonomy.term_taxonomy_id'));
        $this->assertContainsOnlyInstancesOf(Category::class, $post->categories);

        // Builder scopes chain through the relation.
        $this->assertSame([1], $this->ids($post->categories()->slug('news'), 'term_taxonomy.term_taxonomy_id'));
        $this->assertSame([1, 10], $this->ids($post->categories()->category(), 'term_taxonomy.term_taxonomy_id'));
        $this->assertSame([], $this->ids($post->categories()->menu(), 'term_taxonomy.term_taxonomy_id'));

        $posts = PostWithCategories::query()->with('categories')->orderBy('ID')->get();
        $this->assertSame([1, 10], $this->ids($posts[0]->categories));
        $this->assertSame([1], $this->ids($posts[1]->categories));
        $this->assertSame([2], $this->ids($posts[2]->categories));

        $term = Term::query()->find(3);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertNull($term->hasOne(Category::class, 'term_id')->first());
        $this->assertInstanceOf(Tag::class, $term->hasOne(Tag::class, 'term_id')->first());
    }

    public function test_subclass_overriding_booted_keeps_its_constraint(): void
    {
        $this->assertSame([4], $this->ids(Genre::query()));
        $this->assertTrue(Genre::$bootedRan);
        $this->assertNull(Genre::query()->find(1));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Genre::query()->withoutGlobalScope('taxonomy')));
    }

    public function test_where_has_through_a_constrained_subclass(): void
    {
        $this->db()->table('posts')->insert(['ID' => 4, 'post_title' => 'Tag only', 'post_type' => 'post']);
        $this->db()->table('term_relationships')->insert(['object_id' => 4, 'term_taxonomy_id' => 3, 'term_order' => 0]);

        $this->assertSame([1, 2, 3], $this->ids(PostWithCategories::query()->whereHas('categories'), 'ID'));
    }

    public function test_without_global_scope_removes_the_constraint(): void
    {
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Category::query()->withoutGlobalScope('taxonomy')));
        $this->assertSame([1, 2, 3, 4, 9, 10], $this->ids(Tag::query()->withoutGlobalScopes()));
    }

    public function test_new_taxonomy_has_defaults_for_columns_without_a_database_default(): void
    {
        $genre = new Genre;
        $this->assertSame(['description' => '', 'parent' => 0, 'count' => 0], $genre->getAttributes());

        $genre->term_id = 4;
        $genre->save();
        $row = (array) $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $genre->getKey())->first();
        $this->assertSame('', $row['description']);
        $this->assertEquals(0, $row['parent']);
        $this->assertEquals(0, $row['count']);
    }

    public function test_insert_fills_the_taxonomy_column(): void
    {
        $category = new Category;
        $category->term_id = 4;
        $this->assertTrue($category->save());
        $this->assertSame('category', $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $category->getKey())->value('taxonomy'));
        $this->assertSame('category', $category->getAttribute('taxonomy'));

        $tag = new Tag;
        $tag->term_id = 4;
        $tag->save();
        $this->assertSame('post_tag', $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $tag->getKey())->value('taxonomy'));

        $explicit = new Category;
        $explicit->term_id = 4;
        $explicit->taxonomy = 'custom';
        $explicit->save();
        $this->assertSame('custom', $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $explicit->getKey())->value('taxonomy'));

        $plain = new Taxonomy;
        $plain->term_id = 4;
        $plain->taxonomy = 'genre';
        $plain->save();
        $this->assertSame('genre', $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $plain->getKey())->value('taxonomy'));
    }

    public function test_parent_is_the_id_and_parent_relation_is_the_model(): void
    {
        $child = $this->taxonomy(2);
        $this->assertSame(1, (int) $child->parent);

        $parent = $child->parent()->first();
        $this->assertInstanceOf(Taxonomy::class, $parent);
        $this->assertSame(1, (int) $parent->term_taxonomy_id);
        $this->assertSame('News', $parent->name);

        $eager = Taxonomy::query()->with('parent')->find(2);
        $this->assertInstanceOf(Taxonomy::class, $eager);
        $this->assertSame(1, (int) $eager->parent);
        $loaded = $eager->getRelation('parent');
        $this->assertInstanceOf(Taxonomy::class, $loaded);
        $this->assertSame(1, (int) $loaded->term_taxonomy_id);

        // A top-level taxonomy, and a parent that does not exist, read as no parent.
        $this->assertNull($this->taxonomy(1)->parent()->first());
        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', 4)->update(['parent' => 404]);
        $this->assertNull($this->taxonomy(4)->parent()->first());
        $this->assertNull(Taxonomy::query()->with('parent')->find(4)?->getRelation('parent'));
    }

    public function test_meta_joins_on_term_id(): void
    {
        $taxonomy = $this->taxonomy(9);
        $this->assertSame(5, (int) $taxonomy->term_id);

        $this->assertSame(['blue'], $taxonomy->meta->pluck('meta_value')->all());
        $this->assertSame(['blue'], Taxonomy::query()->with('meta')->find(9)?->meta->pluck('meta_value')->all());

        $term = Term::query()->find(5);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertSame(['blue'], $term->meta->pluck('meta_value')->all());
    }

    public function test_term_meta_read_and_save(): void
    {
        $term = Term::query()->find(1);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertSame('Note', $term->meta->pb_term_note);
        $this->assertSame('Note', $term->fields->pb_term_note);
        $this->assertSame('Note', $term->getMeta('pb_term_note'));

        $this->assertTrue($term->saveMeta('pb_new', 'value'));
        $this->assertSame('value', $this->db()->table('termmeta')->where('term_id', 1)->where('meta_key', 'pb_new')->value('meta_value'));
        $this->assertSame('value', $term->getMeta('pb_new'));
    }

    public function test_posts_relation_maps_post_types(): void
    {
        Post::registerPostType('page', Page::class);

        $posts = $this->taxonomy(1)->posts()->orderBy('ID')->get();

        $this->assertSame([Post::class, Page::class], $posts->map(fn (Post $post): string => get_class($post))->all());
        $this->assertSame('A page', $posts[1]->post_title);
    }

    public function test_term_relationship_delete_touches_one_row(): void
    {
        $relationship = TermRelationship::query()->where('object_id', 1)->where('term_taxonomy_id', 3)->first();
        $this->assertInstanceOf(TermRelationship::class, $relationship);

        $relationship->term_order = 5;
        $relationship->save();
        $this->assertSame([0, 5, 0], array_map('intval', $this->db()->table('term_relationships')->where('object_id', 1)->orderBy('term_taxonomy_id')->pluck('term_order')->all()));

        $relationship->delete();

        $this->assertSame([1, 10], $this->ids($this->db()->table('term_relationships')->where('object_id', 1)));
        $this->assertSame(4, $this->db()->table('term_relationships')->count());
    }

    public function test_orphan_taxonomy_reads_null(): void
    {
        $orphan = $this->taxonomy(10);

        $this->assertNull($orphan->term);
        $this->assertNull($orphan->name);
        $this->assertNull($orphan->slug);
        $this->assertFalse(isset($orphan->name));
        $this->assertSame('category', $orphan->taxonomy);
        $this->assertNotContains(10, $this->ids(Taxonomy::query()->slug('news')));
        $this->assertSame([], $this->ids(Taxonomy::query()->where('term_taxonomy_id', 10)->slug('news')));
        $this->assertCount(3, Taxonomy::query()->category()->get());

        if (method_exists(Model::class, 'preventAccessingMissingAttributes')) {
            Model::preventAccessingMissingAttributes(true);
            $strict = $this->taxonomy(10);
            $this->assertNull($strict->name);
            $this->assertFalse(isset($strict->slug));
        }
    }

    public function test_taxonomy_eager_loads_term(): void
    {
        $this->db()->enableQueryLog();
        $this->db()->flushQueryLog();

        $taxonomies = Taxonomy::query()->get();

        $this->assertCount(2, $this->db()->getQueryLog());
        $this->assertTrue($taxonomies->every(fn (Taxonomy $taxonomy): bool => $taxonomy->relationLoaded('term')));
        $this->assertSame(['News', 'Local news', 'Tag one', 'Fiction', 'Main menu', null], $taxonomies->map(fn (Taxonomy $taxonomy) => $taxonomy->name)->all());
        $this->assertCount(2, $this->db()->getQueryLog());
    }

    public function test_relations_keep_the_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        WordPressSchema::create($this->db('second')->getPdo(), 'wp_2_');
        $second = $this->db('second');
        $second->setTablePrefix('wp_2_');
        self::seed($second);
        $second->table('terms')->where('term_id', 1)->update(['name' => 'News two']);
        $second->table('posts')->where('ID', 2)->update(['post_title' => 'Page two']);
        $second->table('termmeta')->where('term_id', 5)->update(['meta_value' => 'green']);
        $second->setTablePrefix('wp_');

        $site = (new Taxonomy)->setConnection('second')->setTablePrefix('wp_2_');
        $taxonomy = $site->newQuery()->find(1);
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);
        $this->assertSame('News two', $taxonomy->name);
        $this->assertSame(['Post one', 'Page two'], $taxonomy->posts()->orderBy('ID')->pluck('post_title')->all());
        $this->assertSame('wp_2_', $taxonomy->posts->first()?->getTablePrefix());

        $child = $site->newQuery()->find(2);
        $this->assertSame('News two', $child?->parent()->first()?->name);
        $this->assertSame(['green'], $site->newQuery()->find(9)?->meta->pluck('meta_value')->all());
        $this->assertSame([1], $this->ids($site->newQuery()->slug('news')));

        $term = (new Term)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(5);
        $this->assertSame(9, (int) $term?->taxonomy?->term_taxonomy_id);
        $this->assertSame('green', $term?->getMeta('color'));

        $relationship = (new TermRelationship)->setConnection('second')->setTablePrefix('wp_2_')
            ->newQuery()->where('object_id', 2)->first();
        $this->assertSame('Page two', $relationship?->post?->post_title);
        $this->assertSame('News two', $relationship?->taxonomy?->name);
    }
}
