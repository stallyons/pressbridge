<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

class PostCategoryFiltersTest extends IntegrationTestCase
{
    private Fixture $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($this->wp));
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-049
     */
    #[Group('TC-049')]
    public function test_category_and_author_filters_match_raw_sql(): void
    {
        $p = $this->wp->prefix();
        $editor = (int) $this->column("SELECT ID FROM {$p}users WHERE user_login = 'editor1'")[0];
        $this->assertGreaterThan(0, $editor);

        // Posts linked to the pb-news category or to a category whose parent is pb-news.
        // The ground truth assumes the fixture's two-level tree (pb-news > pb-local-news).
        $inTree = "SELECT tr.object_id FROM {$p}term_relationships tr
            JOIN {$p}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            JOIN {$p}terms t ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'category'
              AND (t.slug = 'pb-news' OR tt.parent = (
                  SELECT n.term_id FROM {$p}terms n
                  JOIN {$p}term_taxonomy ntt ON ntt.term_id = n.term_id AND ntt.taxonomy = 'category'
                  WHERE n.slug = 'pb-news'))";

        $expectedIn = $this->column("SELECT ID FROM {$p}posts WHERE ID IN ({$inTree}) ORDER BY ID");
        $expectedInNotEditor = $this->column("SELECT ID FROM {$p}posts WHERE ID IN ({$inTree}) AND post_author <> {$editor} ORDER BY ID");
        $expectedInByEditor = $this->column("SELECT ID FROM {$p}posts WHERE ID IN ({$inTree}) AND post_author = {$editor} ORDER BY ID");
        $expectedNotIn = $this->column("SELECT ID FROM {$p}posts WHERE ID NOT IN ({$inTree}) ORDER BY ID");

        // The tree has posts in both levels, so children are really included.
        $this->assertGreaterThanOrEqual(2, count($expectedIn));
        $this->assertNotSame([], $expectedNotIn);

        $this->assertSame($expectedIn, $this->ids(Post::query()->inCategories(['pb-news'], includeChildren: true)));
        $this->assertSame($expectedInNotEditor, $this->ids(Post::query()->inCategories(['pb-news'], includeChildren: true)->notByAuthors([$editor])));
        $this->assertSame($expectedInByEditor, $this->ids(Post::query()->inCategories(['pb-news'], includeChildren: true)->byAuthors($editor)));
        $this->assertSame($expectedNotIn, $this->ids(Post::query()->notInCategories(['pb-news'], includeChildren: true)));

        // All three scopes in one query: in the pb-news tree, not directly in
        // pb-local-news, and not by editor1.
        $inLocal = "SELECT tr.object_id FROM {$p}term_relationships tr
            JOIN {$p}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            JOIN {$p}terms t ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'category' AND t.slug = 'pb-local-news'";
        $expectedChained = $this->column("SELECT ID FROM {$p}posts
            WHERE ID IN ({$inTree}) AND ID NOT IN ({$inLocal}) AND post_author <> {$editor} ORDER BY ID");
        $this->assertSame($expectedChained, $this->ids(
            Post::query()->inCategories(['pb-news'], includeChildren: true)->notInCategories('pb-local-news')->notByAuthors([$editor])
        ));
        $expectedChainedAll = $this->column("SELECT ID FROM {$p}posts
            WHERE ID IN ({$inTree}) AND ID NOT IN ({$inLocal}) ORDER BY ID");
        $this->assertNotSame([], $expectedChainedAll);
        $this->assertSame($expectedChainedAll, $this->ids(
            Post::query()->inCategories(['pb-news'], includeChildren: true)->notInCategories('pb-local-news')
        ));

        // Without children, only the posts filed directly under pb-news.
        $direct = $this->column("SELECT tr.object_id FROM {$p}term_relationships tr
            JOIN {$p}term_taxonomy tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            JOIN {$p}terms t ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'category' AND t.slug = 'pb-news' ORDER BY tr.object_id");
        $this->assertSame($direct, $this->ids(Post::query()->inCategories('pb-news')));
        $this->assertNotSame($expectedIn, $direct);
    }

    /**
     * @return list<int>
     */
    private function column(string $sql): array
    {
        $pdo = $this->wp->pdo();
        $statement = $pdo->query($sql);
        $this->assertNotFalse($statement);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param  PostBuilder<Post>  $query
     * @return list<int>
     */
    private function ids(PostBuilder $query): array
    {
        $ids = array_map('intval', $query->orderBy('ID')->pluck('ID')->all());

        return array_values($ids);
    }
}
