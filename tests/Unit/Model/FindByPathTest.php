<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\PublishedPage;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class FindByPathTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec("INSERT INTO wp_posts (ID, post_name, post_type, post_status, post_parent) VALUES
            (10, 'about', 'page', 'publish', 0),
            (11, 'team', 'page', 'publish', 10)");

        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $second = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($second, 'wp_2_');
        $second->exec("INSERT INTO wp_2_posts (ID, post_name, post_type, post_status, post_parent) VALUES
            (20, 'about', 'page', 'publish', 0),
            (21, 'team', 'page', 'publish', 20),
            (22, 'about', 'page', 'draft', 21),
            (23, 'about', 'page', 'publish', 0),
            (30, 'shop', 'page', 'draft', 0),
            (31, 'cart', 'page', 'publish', 30),
            (32, 'cart', 'page', 'draft', 0),
            (33, 'cart', 'post', 'publish', 0),
            (34, 'Mixed', 'page', 'publish', 0),
            (35, 'cafe', 'page', 'publish', 0)");
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_uses_model_prefix(): void
    {
        $page = (new Page)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findByPath('about/team');

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame(21, (int) $page->ID);
        $this->assertSame('wp_2_', $page->getTablePrefix());
        $this->assertSame(11, (int) Page::findByPath('about/team')?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_runs_two_queries_and_walks_from_the_top(): void
    {
        $connection = $this->capsule->getConnection('second');
        $connection->enableQueryLog();

        $page = $this->siteTwo()->findByPath('about/team/about');

        $this->assertSame(22, (int) $page?->ID);
        $this->assertCount(2, $connection->getQueryLog());
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_scopes_apply_to_the_found_page_only(): void
    {
        $this->assertSame(31, (int) $this->siteTwo()->published()->findByPath('shop/cart')?->ID);
        $this->assertNull($this->siteTwo()->published()->findByPath('cart'));
        $this->assertSame(32, (int) $this->siteTwo()->findByPath('cart')?->ID);
        $this->assertNull($this->siteTwo()->published()->findByPath('about/team/about'));
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_columns_limit_offset_and_order_do_not_hide_the_page(): void
    {
        $this->assertSame(21, (int) $this->siteTwo()->offset(1)->findByPath('about/team')?->ID);
        $this->assertSame(21, (int) $this->siteTwo()->limit(1)->offset(5)->findByPath('about/team')?->ID);
        $page = $this->siteTwo()->select('ID', 'post_title')->findByPath('about/team');
        $this->assertSame(21, (int) $page?->ID);
        $this->assertSame(21, (int) $this->siteTwo()->limit(1)->findByPath('about/team')?->ID);
        $this->assertSame(21, (int) $this->siteTwo()->orderBy('post_title')->findByPath('about/team')?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_global_scopes_apply_to_the_found_page_only(): void
    {
        $this->assertSame(31, (int) $this->publishedPages()->findByPath('shop/cart')?->ID);
        $this->assertInstanceOf(PublishedPage::class, $this->publishedPages()->findByPath('shop/cart'));
        $this->assertNull($this->publishedPages()->findByPath('about/team/about'));
        $this->assertNull($this->publishedPages()->findByPath('cart'));
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_removed_global_scopes_stay_removed(): void
    {
        $this->assertSame(22, (int) $this->publishedPages()->withoutGlobalScope('pub')->findByPath('about/team/about')?->ID);
        $this->assertSame(32, (int) $this->publishedPages()->withoutGlobalScopes()->findByPath('cart')?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_ascii_case_is_ignored_and_accents_are_not(): void
    {
        $this->assertSame(21, (int) $this->siteTwo()->findByPath('ABOUT/Team')?->ID);
        $this->assertSame(34, (int) $this->siteTwo()->findByPath('Mixed')?->ID);
        $this->assertSame(35, (int) $this->siteTwo()->findByPath('CAFE')?->ID);
        $this->assertNull($this->siteTwo()->findByPath('café'));
        $this->assertNull($this->siteTwo()->findByPath('CAFÉ'));
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_more_than_64_segments_gives_null_without_a_query(): void
    {
        $connection = $this->capsule->getConnection('second');
        $connection->enableQueryLog();

        $this->assertNull($this->siteTwo()->findByPath(implode('/', array_fill(0, 65, 'about'))));
        $this->assertCount(0, $connection->getQueryLog());
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_a_type_other_than_the_class_type_throws(): void
    {
        $this->assertSame(11, (int) Page::findByPath('about/team', 'page')?->ID);
        $this->assertSame(11, (int) Page::findByPath('about/team', ['page'])?->ID);
        $this->assertSame(33, (int) $this->siteTwoPosts()->findByPath('cart', 'post')?->ID);

        $this->expectException(InvalidArgumentException::class);
        Page::findByPath('about', 'post');
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_a_type_list_with_another_type_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Page::findByPath('about', ['page', 'post']);
    }

    /**
     * @return PostBuilder<Page>
     */
    private function siteTwo()
    {
        return (new Page)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();
    }

    /**
     * @return PostBuilder<PublishedPage>
     */
    private function publishedPages()
    {
        return (new PublishedPage)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();
    }

    /**
     * @return PostBuilder<Post>
     */
    private function siteTwoPosts()
    {
        return (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_same_path_twice_gives_the_lowest_id(): void
    {
        $page = $this->siteTwo()->findByPath('about');

        $this->assertSame(20, (int) $page?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_empty_paths_give_null(): void
    {
        $this->assertNull(Page::findByPath(''));
        $this->assertNull(Page::findByPath('/'));
        $this->assertNull(Page::findByPath('about//team'));
    }
}
