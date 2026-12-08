<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MetaOrderTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        for ($id = 1; $id <= 6; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
        }

        $rows = [
            [1, 'price', '5'],
            [2, 'price', '50'],
            [3, 'price', '500'],
            [4, 'price', '19.99'],
            [4, 'price', '7'],
            [5, 'color', 'red'],
            [6, 'date', '2024-03-01'],
            [1, 'priority', '2'], [2, 'priority', '1'], [3, 'priority', '2'], [4, 'priority', '1'],
            [1, 'title', 'b'], [2, 'title', 'a'], [3, 'title', 'a'], [4, 'title', 'b'],
        ];

        foreach ($rows as [$postId, $key, $value]) {
            $this->db()->table('postmeta')->insert(['post_id' => $postId, 'meta_key' => $key, 'meta_value' => $value]);
        }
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
     * @return list<int>
     */
    private function order(mixed $query): array
    {
        return $query->pluck('ID')->map(fn ($id): int => (int) $id)->all();
    }

    public function test_order_by_one_key_numeric(): void
    {
        $ids = $this->order(Post::orderByMeta('price', 'asc', 'NUMERIC')->orderBy('ID'));

        $this->assertSame([1, 4, 2, 3], array_slice($ids, 0, 4));
        $this->assertSame([5, 6], array_slice($ids, 4));
    }

    public function test_order_by_desc_keeps_missing_last(): void
    {
        $ids = $this->order(Post::orderByMeta('price', 'DESC', 'NUMERIC')->orderBy('ID'));

        $this->assertSame([3, 2, 4, 1], array_slice($ids, 0, 4));
        $this->assertSame([5, 6], array_slice($ids, 4));
    }

    public function test_two_level_order(): void
    {
        $query = Post::query()->whereIn('ID', [1, 2, 3, 4])
            ->orderByMeta('priority', 'desc', 'NUMERIC')->orderByMeta('title');

        $this->assertSame([3, 1, 2, 4], $this->order($query));

        $sql = $query->toSql();
        $this->assertStringContainsString('pb_m1', $sql);
        $this->assertStringContainsString('pb_m3', $sql);
        $this->assertStringNotContainsString('pb_m2', $sql);
    }

    public function test_multi_valued_keys_do_not_duplicate_rows(): void
    {
        $query = fn () => Post::orderByMeta('price', 'asc', 'NUMERIC');

        $this->assertCount(6, array_unique($this->order($query())));
        $this->assertSame(6, $query()->count());
        $this->assertSame(6, $query()->toBase()->getCountForPagination());
    }

    public function test_order_after_existing_orders(): void
    {
        $ids = $this->order(Post::query()->orderBy('ID', 'desc')->orderByMeta('price'));

        $this->assertSame([6, 5, 4, 3, 2, 1], $ids);
    }

    public function test_invalid_direction_throws(): void
    {
        $query = Post::query();

        try {
            $query->orderByMeta('price', 'sideways');
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('sideways', $e->getMessage());
            $this->assertSame([], $query->getQuery()->orders ?? []);
        }
    }

    public function test_invalid_cast_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::orderByMeta('price', 'asc', 'BANANA');
    }

    public function test_meta_queries_use_the_models_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type) VALUES (1, 'A', 'post'), (2, 'B', 'post'), (3, 'C', 'post')");
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (1, 'price', '30'), (2, 'price', '4'), (3, 'color', 'red')");

        $site = fn () => (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery();

        $has = $site()->hasMeta('price', 10, '>', 'NUMERIC');
        $this->assertSame([1], $this->order($has));
        $this->assertStringContainsString('wp_2_postmeta', $has->toSql());

        $ordered = $site()->orderByMeta('price', 'asc', 'NUMERIC');
        $this->assertSame([2, 1, 3], $this->order($ordered));
        $this->assertStringContainsString('wp_2_postmeta', $ordered->toSql());
        $this->assertStringContainsString('wp_2_pb_m1', $ordered->toSql());
    }
}
