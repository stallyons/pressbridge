<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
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
            (23, 'about', 'page', 'publish', 0)");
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
    public function test_runs_one_query_and_walks_from_the_top(): void
    {
        $connection = $this->capsule->getConnection('second');
        $connection->enableQueryLog();

        $page = (new Page)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findByPath('about/team/about');

        $this->assertSame(22, (int) $page?->ID);
        $this->assertCount(1, $connection->getQueryLog());
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_same_path_twice_gives_the_lowest_id(): void
    {
        $page = (new Page)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findByPath('about');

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
