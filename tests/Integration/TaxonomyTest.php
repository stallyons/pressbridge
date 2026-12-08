<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Tag;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\TermRelationship;

class TaxonomyTest extends IntegrationTestCase
{
    private bool $connected = false;

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
        $this->db()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    private function taxonomyBySlug(string $slug): Taxonomy
    {
        $taxonomy = Taxonomy::query()->slug($slug)->first();
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);

        return $taxonomy;
    }

    /**
     * @param  iterable<Post>  $posts
     * @return list<int>
     */
    private static function postIds(iterable $posts): array
    {
        $ids = [];

        foreach ($posts as $post) {
            $ids[] = (int) $post->ID;
        }

        sort($ids);

        return $ids;
    }

    /**
     * @group TC-042
     */
    #[Group('TC-042')]
    public function test_models_load_fixture_rows(): void
    {
        $term = Term::query()->where('slug', 'pb-news')->first();
        $this->assertInstanceOf(Term::class, $term);
        $this->assertSame('PB News', $term->name);
        $this->assertSame('pb term meta value', $term->getMeta('pb_term_note'));

        $news = $this->taxonomyBySlug('pb-news');
        $this->assertSame('category', $news->getAttribute('taxonomy'));
        $this->assertSame(0, (int) $news->parent);
        $this->assertSame((int) $term->term_id, (int) $news->term_id);
        $this->assertSame(['pb term meta value'], $news->meta->where('meta_key', 'pb_term_note')->pluck('meta_value')->values()->all());

        $local = $this->taxonomyBySlug('pb-local-news');
        $this->assertSame((int) $news->term_taxonomy_id, (int) $local->parent);
        $this->assertSame('pb-news', $local->parent()->first()?->slug);

        $tags = Tag::query()->get();
        $this->assertGreaterThanOrEqual(3, $tags->count());
        $this->assertContains('pb-tag-one', $tags->map(fn (Tag $tag) => $tag->slug)->all());
        $this->assertTrue($tags->every(fn (Tag $tag): bool => $tag->getAttribute('taxonomy') === 'post_tag'));

        $categories = Category::query()->get();
        $this->assertContains('pb-news', $categories->map(fn (Category $category) => $category->slug)->all());
        $this->assertNotContains('post_tag', $categories->map(fn (Category $category) => $category->getAttribute('taxonomy'))->all());
        $this->assertSame(0, Category::query()->where('taxonomy', 'post_tag')->count());

        $genres = Taxonomy::query()->name('genre')->get()->map(fn (Taxonomy $taxonomy) => $taxonomy->slug)->all();
        $this->assertContains('pb-fiction', $genres);
        $this->assertContains('pb-fantasy', $genres);
        $this->assertContains('pb-non-fiction', $genres);

        $featured = (int) $this->db()->table('posts')->where('post_name', 'pb-post-featured')->value('ID');
        $relationships = TermRelationship::query()->where('object_id', $featured)->get();
        $this->assertGreaterThanOrEqual(3, $relationships->count());
        $this->assertContains((int) $news->term_taxonomy_id, $relationships->map(fn (TermRelationship $row): int => (int) $row->term_taxonomy_id)->all());

        $post = Post::query()->find($featured);
        $this->assertInstanceOf(Post::class, $post);
        $this->assertTrue($post->hasTerm('category', 'pb-news'));
        $this->assertTrue($post->hasTerm('tag', 'pb-tag-one'));
        $this->assertTrue($post->hasTerm('post_tag', 'pb-tag-two'));
        $this->assertFalse($post->hasTerm('tag', 'pb-tag-three'));
        $this->assertSame('PB News', $post->terms['category']['pb-news']);
    }

    /**
     * @group TC-043
     */
    #[Group('TC-043')]
    public function test_category_posts(): void
    {
        $expected = array_map('intval', $this->db()->table('term_relationships')
            ->join('term_taxonomy', 'term_taxonomy.term_taxonomy_id', '=', 'term_relationships.term_taxonomy_id')
            ->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
            ->where('term_taxonomy.taxonomy', 'category')
            ->where('terms.slug', 'pb-news')
            ->pluck('term_relationships.object_id')
            ->all());
        sort($expected);
        $this->assertNotSame([], $expected);

        $category = Category::slug('pb-news')->first();
        $this->assertInstanceOf(Category::class, $category);
        $this->assertSame($expected, self::postIds($category->posts));

        $taxonomy = Taxonomy::category()->slug('pb-news')->first();
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);
        $this->assertSame($expected, self::postIds($taxonomy->posts));

        $featured = (int) $this->db()->table('posts')->where('post_name', 'pb-post-featured')->value('ID');
        $this->assertContains($featured, $expected);

        foreach ($category->posts as $post) {
            $this->assertTrue($post->hasTerm('category', 'pb-news'));
        }
    }
}
