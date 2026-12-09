<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Terms by meta and by one or more taxonomies. Term 5 is in two taxonomies,
 * so a join (rather than an exists test) would return it twice.
 */
class TermQueriesTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        $this->db()->table('terms')->insert([
            ['term_id' => 1, 'name' => 'Red', 'slug' => 'red'],
            ['term_id' => 2, 'name' => 'Blue', 'slug' => 'blue'],
            ['term_id' => 3, 'name' => 'Blue Tag', 'slug' => 'blue-tag'],
            ['term_id' => 4, 'name' => 'Genre', 'slug' => 'genre-term'],
            ['term_id' => 5, 'name' => 'Shared', 'slug' => 'shared'],
            ['term_id' => 6, 'name' => 'Orphan', 'slug' => 'orphan'],
        ]);
        $this->db()->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 13, 'term_id' => 3, 'taxonomy' => 'post_tag', 'parent' => 0],
            ['term_taxonomy_id' => 14, 'term_id' => 4, 'taxonomy' => 'genre', 'parent' => 0],
            ['term_taxonomy_id' => 15, 'term_id' => 5, 'taxonomy' => 'category', 'parent' => 0],
            ['term_taxonomy_id' => 16, 'term_id' => 5, 'taxonomy' => 'genre', 'parent' => 0],
        ]);
        $this->db()->table('termmeta')->insert([
            ['term_id' => 1, 'meta_key' => 'color', 'meta_value' => 'red'],
            ['term_id' => 2, 'meta_key' => 'color', 'meta_value' => 'blue'],
            ['term_id' => 3, 'meta_key' => 'color', 'meta_value' => 'blue'],
            ['term_id' => 5, 'meta_key' => 'color', 'meta_value' => 'blue'],
            ['term_id' => 6, 'meta_key' => 'color', 'meta_value' => 'blue'],
        ]);
        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'color', 'meta_value' => 'blue'],
            ['post_id' => 2, 'meta_key' => 'color', 'meta_value' => 'red'],
        ]);
        $this->db()->table('posts')->insert([
            ['ID' => 1, 'post_title' => 'one', 'post_type' => 'post', 'post_status' => 'publish'],
            ['ID' => 2, 'post_title' => 'two', 'post_type' => 'post', 'post_status' => 'publish'],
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

    /**
     * @param  iterable<Term>  $terms
     * @return list<int>
     */
    private function ids(iterable $terms): array
    {
        $ids = [];

        foreach ($terms as $term) {
            $ids[] = (int) $term->term_id;
        }

        sort($ids);

        return $ids;
    }

    public function test_term_where_meta(): void
    {
        $this->assertSame([2, 3, 5, 6], $this->ids(Term::whereMeta('color', 'blue')->get()));
        $this->assertSame([1], $this->ids(Term::whereMeta('color', 'red')->get()));
        $this->assertSame([1], $this->ids(Term::whereMeta('color', 'blue', '!=')->get()));
    }

    public function test_post_where_meta_matches_has_meta(): void
    {
        $this->assertSame(
            Post::hasMeta('color', 'blue')->pluck('ID')->all(),
            Post::whereMeta('color', 'blue')->pluck('ID')->all(),
        );
        $this->assertSame([1], Post::whereMeta('color', 'blue')->pluck('ID')->map(fn ($id) => (int) $id)->all());
    }

    public function test_in_taxonomy_single_and_list(): void
    {
        $this->assertSame([1, 2, 5], $this->ids(Term::inTaxonomy('category')->get()));
        $this->assertSame([1, 2, 3, 4, 5], $this->ids(Term::inTaxonomy(['category', 'post_tag', 'genre'])->get()));
        $this->assertSame([4, 5], $this->ids(Term::inTaxonomy(['genre'])->get()));
        $this->assertSame([], $this->ids(Term::inTaxonomy('nope')->get()));
    }

    public function test_in_taxonomy_combines_with_where_meta(): void
    {
        // Term 5 is in two listed taxonomies and appears once; term 6 has no taxonomy row.
        $this->assertSame([2, 5], $this->ids(Term::inTaxonomy(['category', 'genre'])->whereMeta('color', 'blue')->get()));
        $this->assertSame([2, 3, 5], $this->ids(Term::inTaxonomy(['category', 'post_tag'])->whereMeta('color', 'blue')->get()));
    }
}
