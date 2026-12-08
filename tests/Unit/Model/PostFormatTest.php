<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostFormatTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function seed(\PDO $pdo, string $prefix, string $slug): void
    {
        $pdo->exec("INSERT INTO {$prefix}posts (ID, post_title, post_type) VALUES (1, 'With format', 'post'), (2, 'Plain', 'post')");
        $pdo->exec("INSERT INTO {$prefix}terms (term_id, name, slug) VALUES (5, 'Format', '{$slug}'), (6, 'News', 'news')");
        $pdo->exec("INSERT INTO {$prefix}term_taxonomy (term_taxonomy_id, term_id, taxonomy) VALUES (5, 5, 'post_format'), (6, 6, 'category')");
        $pdo->exec("INSERT INTO {$prefix}term_relationships (object_id, term_taxonomy_id) VALUES (1, 5), (1, 6), (2, 6)");
    }

    /**
     * @group TC-023
     */
    #[Group('TC-023')]
    public function test_get_format_returns_the_format_slug(): void
    {
        $this->seed($this->capsule->getConnection('wordpress')->getPdo(), 'wp_', 'post-format-video');

        $this->assertSame('video', Post::query()->findOrFail(1)->getFormat());
        $this->assertFalse(Post::query()->findOrFail(2)->getFormat());
    }

    public function test_get_format_uses_the_models_connection_and_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $this->seed($pdo, 'wp_2_', 'post-format-gallery');

        $post = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->find(1);

        $this->assertSame('gallery', $post?->getFormat());
    }
}
