<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support;

use Illuminate\Database\Capsule\Manager as Capsule;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\SiteOptions;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class SiteOptionsTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    public function test_reads_option_and_missing_returns_null(): void
    {
        $this->capsule->getConnection('wordpress')->getPdo()
            ->exec("INSERT INTO wp_options (option_name, option_value) VALUES ('home', 'http://pressbridge.test')");

        $this->assertSame('http://pressbridge.test', SiteOptions::get(new Post, 'home'));
        $this->assertNull(SiteOptions::get(new Post, 'no_such_option'));
    }

    public function test_reads_the_posts_table_set(): void
    {
        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_options (option_name, option_value) VALUES ('home', 'http://main.test')");
        $pdo->exec("INSERT INTO wp_2_options (option_name, option_value) VALUES ('home', 'http://two.test')");

        $post = (new Post)->setTablePrefix('wp_2_');

        $this->assertSame('http://two.test', SiteOptions::get($post, 'home'));
        $this->assertSame('http://main.test', SiteOptions::get(new Post, 'home'));
    }

    public function test_many_reads_several_options_in_one_query(): void
    {
        $connection = $this->capsule->getConnection('wordpress');
        $connection->getPdo()->exec("INSERT INTO wp_options (option_name, option_value) VALUES ('a', 'one'), ('b', '2'), ('c', 'three')");
        $count = 0;
        $connection->listen(function () use (&$count): void {
            $count++;
        });

        $options = SiteOptions::many(new Post, ['a', 'b', 'missing']);

        $this->assertSame(['a' => 'one', 'b' => '2'], $options);
        $this->assertSame(1, $count);
    }

    public function test_many_reads_the_options_of_a_prefixed_site(): void
    {
        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_options (option_name, option_value) VALUES ('a', 'main')");
        $pdo->exec("INSERT INTO wp_2_options (option_name, option_value) VALUES ('a', 'two')");

        $this->assertSame(['a' => 'two'], SiteOptions::many((new Post)->setTablePrefix('wp_2_'), ['a']));
        $this->assertSame(['a' => 'main'], SiteOptions::many(new Post, ['a']));
    }

    public function test_many_with_no_names_returns_nothing(): void
    {
        $this->capsule->getConnection('wordpress')->getPdo()
            ->exec("INSERT INTO wp_options (option_name, option_value) VALUES ('a', 'one')");

        $this->assertSame([], SiteOptions::many(new Post, []));
    }
}
