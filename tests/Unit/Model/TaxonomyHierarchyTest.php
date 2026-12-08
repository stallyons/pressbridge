<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Taxonomy trees: term_taxonomy.parent holds the parent term's term_id. The
 * rows here have term ids that differ from their term_taxonomy ids, so a
 * join on the wrong key shows.
 */
class TaxonomyHierarchyTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        // category tree (term ids): 11 -> (12 -> 17), (14 -> 13)
        // Decoys: category rows whose term_taxonomy ids (11, 12) equal those term ids.
        // Shared term 20 has a category row and a genre row, each with a child.
        // A two-row cycle in the "loop" taxonomy: 40 -> 41 -> 40.
        $this->db()->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 1, 'term_id' => 11, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 2, 'term_id' => 12, 'taxonomy' => 'category', 'parent' => 11],
            ['term_taxonomy_id' => 3, 'term_id' => 13, 'taxonomy' => 'category', 'parent' => 14],
            ['term_taxonomy_id' => 4, 'term_id' => 14, 'taxonomy' => 'category', 'parent' => 11],
            ['term_taxonomy_id' => 7, 'term_id' => 17, 'taxonomy' => 'category', 'parent' => 12],
            ['term_taxonomy_id' => 11, 'term_id' => 21, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 22, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 10, 'term_id' => 20, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 20, 'term_id' => 20, 'taxonomy' => 'genre', 'parent' => 0],
            ['term_taxonomy_id' => 8, 'term_id' => 18, 'taxonomy' => 'category', 'parent' => 20],
            ['term_taxonomy_id' => 9, 'term_id' => 19, 'taxonomy' => 'genre', 'parent' => 20],
            ['term_taxonomy_id' => 30, 'term_id' => 40, 'taxonomy' => 'loop', 'parent' => 41],
            ['term_taxonomy_id' => 31, 'term_id' => 41, 'taxonomy' => 'loop', 'parent' => 40],
        ]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function taxonomy(int $id): Taxonomy
    {
        $taxonomy = Taxonomy::query()->find($id);
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);

        return $taxonomy;
    }

    /**
     * @param  iterable<Taxonomy>  $models
     * @return list<int>
     */
    private function ids(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = (int) $model->term_taxonomy_id;
        }

        return $ids;
    }

    /**
     * @param  iterable<Taxonomy>  $models
     * @return list<int>
     */
    private function sortedIds(iterable $models): array
    {
        $ids = $this->ids($models);
        sort($ids);

        return $ids;
    }

    public function test_parent_uses_term_id_when_ids_differ(): void
    {
        $parent = $this->taxonomy(2)->parent()->first();
        $this->assertInstanceOf(Taxonomy::class, $parent);
        $this->assertSame(1, (int) $parent->term_taxonomy_id);

        $this->assertNull($this->taxonomy(1)->parent()->first());

        $eager = Taxonomy::query()->with('parent')->find(7);
        $loaded = $eager?->getRelation('parent');
        $this->assertInstanceOf(Taxonomy::class, $loaded);
        $this->assertSame(2, (int) $loaded->term_taxonomy_id);
    }

    public function test_children_use_term_id_when_ids_differ(): void
    {
        $this->assertSame([2, 4], $this->sortedIds($this->taxonomy(1)->children));
        $this->assertSame([], $this->sortedIds($this->taxonomy(11)->children));
        $this->assertInstanceOf(HasMany::class, $this->taxonomy(1)->children());

        $eager = Taxonomy::query()->with('children')->whereIn('term_taxonomy_id', [1, 2, 11])->orderBy('term_taxonomy_id')->get();
        $this->assertSame([2, 4], $this->sortedIds($eager[0]->children));
        $this->assertSame([7], $this->sortedIds($eager[1]->children));
        $this->assertSame([], $this->sortedIds($eager[2]->children));
    }

    public function test_eager_parent_stays_in_its_taxonomy(): void
    {
        $this->assertSame(10, (int) $this->taxonomy(8)->parent()->first()?->term_taxonomy_id);
        $this->assertSame(20, (int) $this->taxonomy(9)->parent()->first()?->term_taxonomy_id);

        $children = Taxonomy::query()->with('parent')->whereIn('term_taxonomy_id', [8, 9])->orderBy('term_taxonomy_id')->get();

        $category = $children[0]->getRelation('parent');
        $this->assertInstanceOf(Taxonomy::class, $category);
        $this->assertSame(10, (int) $category->term_taxonomy_id);
        $this->assertSame('category', $category->getAttribute('taxonomy'));

        $genre = $children[1]->getRelation('parent');
        $this->assertInstanceOf(Taxonomy::class, $genre);
        $this->assertSame(20, (int) $genre->term_taxonomy_id);
        $this->assertSame('genre', $genre->getAttribute('taxonomy'));
    }

    public function test_eager_children_stay_in_their_taxonomy(): void
    {
        $this->assertSame([8], $this->sortedIds($this->taxonomy(10)->children));
        $this->assertSame([9], $this->sortedIds($this->taxonomy(20)->children));

        $parents = Taxonomy::query()->with('children')->whereIn('term_taxonomy_id', [10, 20])->orderBy('term_taxonomy_id')->get();

        $this->assertSame([8], $this->sortedIds($parents[0]->children));
        $this->assertSame([9], $this->sortedIds($parents[1]->children));
    }

    public function test_has_queries_stay_in_the_taxonomy(): void
    {
        $withChildren = Taxonomy::query()->has('children')->orderBy('term_taxonomy_id')->get();
        $this->assertSame([1, 2, 4, 10, 20, 30, 31], $this->ids($withChildren));

        $withParent = Taxonomy::query()->has('parent')->orderBy('term_taxonomy_id')->get();
        $this->assertSame([2, 3, 4, 7, 8, 9, 30, 31], $this->ids($withParent));

        // A genre child of a term that only has a category row has no parent.
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 50, 'term_id' => 50, 'taxonomy' => 'genre', 'parent' => 11]);
        $this->assertNull($this->taxonomy(50)->parent()->first());
        $this->assertFalse(Taxonomy::query()->has('parent')->where('term_taxonomy_id', 50)->exists());
        $this->assertNotContains(50, $this->ids($this->taxonomy(1)->children));
    }

    public function test_a_row_without_a_term_id_has_no_descendants_or_children(): void
    {
        $partial = Taxonomy::query()->select('term_taxonomy_id', 'taxonomy', 'parent')->find(1);
        $this->assertInstanceOf(Taxonomy::class, $partial);
        $this->assertNull($partial->getAttributes()['term_id'] ?? null);

        $this->assertSame([], $this->ids($partial->descendants()));
        $this->assertSame([], $this->ids($partial->children));
        $this->assertSame([], $this->ids(((new Taxonomy)->forceFill(['taxonomy' => 'category']))->descendants()));
    }

    public function test_children_of_a_row_without_a_term_id_match_nothing(): void
    {
        $unsaved = (new Taxonomy)->forceFill(['taxonomy' => 'category']);

        $this->assertSame([], $this->sortedIds(Taxonomy::query()->childrenOf($unsaved)->get()));
    }

    public function test_ancestors_order_and_root(): void
    {
        $this->assertSame([4, 1], $this->ids($this->taxonomy(3)->ancestors()));
        $this->assertSame([2, 1], $this->ids($this->taxonomy(7)->ancestors()));
        $this->assertSame([], $this->ids($this->taxonomy(1)->ancestors()));

        // A parent that does not exist ends the walk.
        $this->db()->table('term_taxonomy')->where('term_taxonomy_id', 1)->update(['parent' => 999]);
        $this->assertSame([2, 1], $this->ids($this->taxonomy(7)->ancestors()));
    }

    public function test_descendants_breadth_first(): void
    {
        // Level by level, and inside a level in the order of the parents: 17 (child of 12) before 13 (child of 14).
        $this->assertSame([2, 4, 7, 3], $this->ids($this->taxonomy(1)->descendants()));
        $this->assertSame([7], $this->ids($this->taxonomy(2)->descendants()));
        $this->assertSame([], $this->ids($this->taxonomy(7)->descendants()));
        $this->assertSame([8], $this->ids($this->taxonomy(10)->descendants()));
    }

    public function test_ancestors_stop_on_a_cycle(): void
    {
        $this->assertSame([31], $this->ids($this->taxonomy(30)->ancestors()));
        $this->assertSame([30], $this->ids($this->taxonomy(31)->ancestors()));
    }

    public function test_descendants_stop_on_a_cycle(): void
    {
        $this->assertSame([31], $this->ids($this->taxonomy(30)->descendants()));
        $this->assertSame([30], $this->ids($this->taxonomy(31)->descendants()));
    }

    public function test_walks_stop_after_100_levels(): void
    {
        $rows = [];
        for ($i = 0; $i <= 120; $i++) {
            $rows[] = ['term_taxonomy_id' => 1000 + $i, 'term_id' => 2000 + $i, 'taxonomy' => 'deep', 'parent' => $i === 0 ? 0 : 1999 + $i];
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            $this->db()->table('term_taxonomy')->insert($chunk);
        }

        $ancestors = $this->taxonomy(1120)->ancestors();
        $this->assertCount(100, $ancestors);
        $this->assertSame(1119, (int) $ancestors->first()?->term_taxonomy_id);
        $this->assertSame(1020, (int) $ancestors->last()?->term_taxonomy_id);

        $descendants = $this->taxonomy(1000)->descendants();
        $this->assertCount(100, $descendants);
        $this->assertSame(1100, (int) $descendants->last()?->term_taxonomy_id);
    }

    public function test_category_relations_return_category_models(): void
    {
        $category = Category::query()->find(3);
        $this->assertInstanceOf(Category::class, $category);

        $this->assertInstanceOf(Category::class, $category->parent()->first());
        $this->assertContainsOnlyInstancesOf(Category::class, $category->ancestors());
        $this->assertSame([4, 1], $this->ids($category->ancestors()));

        $root = Category::query()->with(['parent', 'children'])->find(1);
        $this->assertInstanceOf(Category::class, $root);
        $this->assertContainsOnlyInstancesOf(Category::class, $root->children);
        $this->assertContainsOnlyInstancesOf(Category::class, $root->descendants());
        $this->assertSame([2, 4, 7, 3], $this->ids($root->descendants()));
        $this->assertInstanceOf(Category::class, Category::query()->with('parent')->find(2)?->getRelation('parent'));
    }

    public function test_children_of_scope(): void
    {
        $this->assertSame([2, 4], $this->sortedIds(Taxonomy::query()->childrenOf(11)->get()));
        $this->assertSame([2, 4], $this->sortedIds(Taxonomy::query()->childrenOf($this->taxonomy(1))->get()));
        $this->assertSame([2, 4], $this->sortedIds(Taxonomy::childrenOf(11)->get()));
        $this->assertSame([], $this->sortedIds(Taxonomy::query()->childrenOf(1)->get()));

        // An id matches every taxonomy; a model keeps to its own.
        $this->assertSame([8, 9], $this->sortedIds(Taxonomy::query()->childrenOf(20)->get()));
        $this->assertSame([8], $this->sortedIds(Taxonomy::query()->childrenOf($this->taxonomy(10))->get()));
        $this->assertSame([9], $this->sortedIds(Taxonomy::query()->childrenOf($this->taxonomy(20))->get()));
        $this->assertSame([8], $this->sortedIds(Category::query()->childrenOf(20)->get()));
    }

    public function test_name_accepts_a_list(): void
    {
        $this->assertSame([9, 20, 30, 31], $this->sortedIds(Taxonomy::query()->name(['genre', 'loop'])->get()));
        $this->assertSame([9, 20], $this->sortedIds(Taxonomy::query()->name('genre')->get()));
        $this->assertSame([9, 20], $this->sortedIds(Taxonomy::name(['genre'])->get()));
        $this->assertSame([], $this->sortedIds(Taxonomy::query()->name([])->get()));
    }

    public function test_parent_column_is_still_the_raw_value(): void
    {
        $child = $this->taxonomy(2);
        $this->assertSame(11, (int) $child->parent);
        $this->assertInstanceOf(BelongsTo::class, $child->parent());
        $this->assertSame('term_id', Taxonomy::PARENT_KEY);

        $eager = Taxonomy::query()->with('parent')->find(2);
        $this->assertInstanceOf(Taxonomy::class, $eager);
        $this->assertSame(11, (int) $eager->parent);
        $this->assertInstanceOf(Taxonomy::class, $eager->getRelation('parent'));
    }
}
