<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\PostWithSiteThreeRelation;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class RelatedPrefixTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
        $this->capsule->getConnection('wordpress')->table('posts')->insert([
            ['ID' => 10, 'post_title' => 'wrong', 'post_type' => 'page', 'post_parent' => 0],
            ['ID' => 11, 'post_title' => 'wrong', 'post_type' => 'page', 'post_parent' => 10],
        ]);

        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        WordPressSchema::create($pdo, 'wp_3_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type, post_parent) VALUES (10, 'Parent two', 'page', 0), (11, 'Child two', 'page', 10)");
        $pdo->exec("INSERT INTO wp_3_posts (ID, post_title, post_type, post_parent) VALUES (12, 'Child three', 'page', 10)");
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function siteTwo(): Post
    {
        return (new Post)->setConnection('second')->setTablePrefix('wp_2_');
    }

    public function test_relations_keep_the_parents_table_prefix(): void
    {
        $parent = $this->siteTwo()->newQuery()->find(10);

        $this->assertSame(['Child two'], $parent->children->pluck('post_title')->all());
        $child = $parent->children->first();
        $this->assertSame('wp_2_', $child->getTablePrefix());
        $this->assertSame('Parent two', $child->parent->post_title);
    }

    public function test_eager_loaded_relations_keep_the_parents_table_prefix(): void
    {
        $parent = $this->siteTwo()->newQuery()->with('children')->find(10);

        $this->assertSame(['Child two'], $parent->children->pluck('post_title')->all());
        $this->assertSame('wp_2_', $parent->children->first()->getTablePrefix());
    }

    public function test_class_declared_prefix_wins(): void
    {
        $parent = (new PostWithSiteThreeRelation)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(10);

        $related = $parent->siteThree;

        $this->assertSame(['Child three'], $related->pluck('post_title')->all());
        $this->assertSame('wp_3_', $related->first()->getTablePrefix());
    }
}
