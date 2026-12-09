<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostEventsTest extends TestCase
{
    protected function tearDown(): void
    {
        Post::flushEventListeners();
        Post::unsetEventDispatcher();
        Database::reset();
        parent::tearDown();
    }

    private function connect(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec("INSERT INTO wp_posts (ID, post_title, post_type) VALUES (1, 'A post', 'post')");
    }

    /**
     * @group TC-026
     */
    #[Group('TC-026')]
    public function test_retrieved_fires_once_per_model(): void
    {
        Database::reset();
        $this->connect();

        $count = 0;
        Post::retrieved(function () use (&$count): void {
            $count++;
        });

        Post::query()->first();

        $this->assertSame(1, $count);
    }

    public function test_connect_keeps_an_existing_dispatcher(): void
    {
        Database::reset();
        $dispatcher = new Dispatcher;
        Post::setEventDispatcher($dispatcher);

        $this->connect();

        $this->assertSame($dispatcher, Post::getEventDispatcher());
    }

    public function test_reset_removes_only_the_dispatcher_it_set(): void
    {
        Database::reset();
        $this->connect();
        $this->assertNotNull(Post::getEventDispatcher());

        Database::reset();

        $this->assertNull(Post::getEventDispatcher());
    }

    public function test_reset_keeps_a_dispatcher_the_caller_set(): void
    {
        Database::reset();
        $dispatcher = new Dispatcher;
        Post::setEventDispatcher($dispatcher);
        $this->connect();

        Database::reset();

        $this->assertSame($dispatcher, Post::getEventDispatcher());
    }
}
