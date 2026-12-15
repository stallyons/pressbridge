<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Object targets are read from the owner's table prefix (multisite), and
 * empty values give the type's empty result without a query.
 */
class ObjectTypesTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();
        Acf::resetTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
    }

    protected function tearDown(): void
    {
        Database::reset();
        Acf::resetTypes();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function cast(Post $owner, string $type, mixed $raw): mixed
    {
        return Types::cast($type, $raw, ['type' => $type], $owner, new AdvancedCustomFields($owner));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_targets_use_the_owner_table_prefix(): void
    {
        $owner = (new Post)->setTablePrefix('wp_2_');

        $queries = $this->db()->pretend(function () use ($owner): void {
            $this->cast($owner, 'relationship', ['5']);
            $this->cast($owner, 'taxonomy', ['2']);
            $this->cast($owner, 'user', '3');
            $this->cast($owner, 'image', '7');
        });

        $sql = array_column($queries, 'query');
        $this->assertCount(4, $sql);
        $this->assertStringContainsString('"wp_2_posts"', $sql[0]);
        $this->assertStringContainsString('"wp_2_terms"', $sql[1]);
        $this->assertStringContainsString('"wp_2_users"', $sql[2]);
        $this->assertStringContainsString('"wp_2_posts"', $sql[3]);
    }

    /**
     * A relationship of more IDs than a query may bind (SQLite: 32,766)
     * reads them 1,000 per query, in stored order, duplicates kept.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_huge_relationship_is_read_in_chunks(): void
    {
        $count = 40500;
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo);
        $pdo->beginTransaction();
        $insert = $pdo->prepare("INSERT INTO wp_posts (ID, post_type) VALUES (?, 'post')");
        for ($id = 1; $id <= $count; $id++) {
            $insert->execute([$id]);
        }
        $pdo->commit();

        $ids = array_map('strval', array_merge(range($count, 1), [7]));
        $this->db()->enableQueryLog();

        $posts = $this->cast(new Post, 'relationship', $ids);

        $this->assertInstanceOf(EloquentCollection::class, $posts);
        $this->assertCount($count + 1, $posts);
        $this->assertSame($count, (int) $posts->first()->ID);
        $this->assertSame(7, (int) $posts->last()->ID);
        $this->assertCount((int) ceil($count / 1000), $this->db()->getQueryLog());
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_empty_values_run_no_query(): void
    {
        $owner = new Post;

        $queries = $this->db()->pretend(function () use ($owner): void {
            $this->assertNull($this->cast($owner, 'post_object', ''));
            $this->assertCount(0, $this->cast($owner, 'relationship', ''));
            $this->assertCount(0, $this->cast($owner, 'relationship', null));
            $this->assertCount(0, $this->cast($owner, 'taxonomy', []));
            $this->assertNull($this->cast($owner, 'user', null));
            $this->assertNull($this->cast($owner, 'image', ''));
            $this->assertNull($this->cast($owner, 'file', 'not-an-id'));
            $this->assertNull($this->cast($owner, 'page_link', null));
            $this->assertNull($this->cast($owner, 'page_link', ''));
        });

        $this->assertSame([], $queries);
    }
}
