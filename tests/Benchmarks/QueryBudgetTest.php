<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Benchmarks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Model\Menu;
use Stallyons\PressBridge\Model\MenuNode;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\WooCommerce\Model\Order;

/**
 * Query budgets: the number of queries the common read paths cost, counted
 * on a real fixture database. Counts are deterministic, so a budget that is
 * exceeded is a regression (an N+1), never noise.
 */
class QueryBudgetTest extends BenchmarkTestCase
{
    /**
     * Queries for withDetails() plus items and the customer's meta, whatever the
     * number of orders (measured on the committed fixtures). HPOS reads two
     * more tables than posts storage: operational data and addresses.
     * Measured on the MySQL 8.4 / Laravel 13 cell; measure again before
     * running the benchmarks on more cells.
     */
    private const ORDER_QUERIES = [
        'woo-hpos' => 8,
        'woo-posts' => 6,
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function orderLabels(): array
    {
        return [
            'woo-hpos' => ['woo-hpos'],
            'woo-posts' => ['woo-posts'],
        ];
    }

    /**
     * @group TC-114
     */
    #[Group('TC-114')]
    public function test_100_posts_with_meta_take_at_most_3_queries(): void
    {
        $this->connectTo('7.1');
        $this->db()->beginTransaction();

        $ids = [];

        for ($i = 1; $i <= 100; $i++) {
            $post = $this->newPost('Benchmark post '.$i);
            $this->assertTrue($post->save());
            $this->assertTrue($post->saveMeta([
                'pb_bench_one' => 'one '.$i,
                'pb_bench_two' => ['n' => $i, 'tags' => ['a', 'b']],
                'pb_bench_three' => (string) $i,
            ]));
            $ids[] = (int) $post->getKey();
        }

        $values = [];
        $queries = $this->countQueries(function () use ($ids, &$values): void {
            $posts = Post::with('meta')->whereIn('ID', $ids)->get();

            foreach ($posts as $post) {
                $meta = $post->meta;
                $values[(int) $post->getKey()] = [$meta->__get('pb_bench_one'), $meta->__get('pb_bench_two'), $meta->__get('pb_bench_three')];
            }
        });

        $this->assertCount(100, $values);
        $this->assertSame(['one 7', ['n' => 7, 'tags' => ['a', 'b']], '7'], $values[$ids[6]]);
        $this->assertLessThanOrEqual(3, $queries, "100 posts with meta took {$queries} queries");
    }

    /**
     * @group TC-114
     */
    #[Group('TC-114')]
    public function test_a_menu_tree_takes_at_most_4_queries_cold_and_2_warm(): void
    {
        $this->connectTo('7.1');
        $menu = Menu::slug('main')->first();
        $this->assertInstanceOf(Menu::class, $menu);

        // Items not loaded yet: items, meta, linked posts, linked terms.
        $cold = Menu::without('items')->whereKey($menu->getKey())->first();
        $this->assertInstanceOf(Menu::class, $cold);
        $nodes = 0;
        $queries = $this->countQueries(function () use ($cold, &$nodes): void {
            $nodes = $this->countNodes($cold->tree()->all());
        });

        $this->assertGreaterThan(0, $nodes);
        $this->assertLessThanOrEqual(4, $queries, "cold menu tree took {$queries} queries");

        // Items and meta loaded with the menu: linked posts and terms only.
        $warm = Menu::whereKey($menu->getKey())->first();
        $this->assertInstanceOf(Menu::class, $warm);
        $warmNodes = 0;
        $queries = $this->countQueries(function () use ($warm, &$warmNodes): void {
            $warmNodes = $this->countNodes($warm->tree()->all());
        });

        $this->assertSame($nodes, $warmNodes);
        $this->assertLessThanOrEqual(2, $queries, "warm menu tree took {$queries} queries");
    }

    /**
     * @group TC-114
     *
     * @dataProvider orderLabels
     */
    #[Group('TC-114')]
    #[DataProvider('orderLabels')]
    public function test_order_details_query_count_does_not_grow_with_orders(string $label): void
    {
        $this->connectTo($label);

        // Warm up once, so one-off lookups (the storage detection) are not counted.
        $all = Order::withDetails()->with(['items', 'customer.meta'])->get();
        $this->assertGreaterThan(1, $all->count(), "{$label}: the fixture has several orders");

        $one = $this->countQueries(static function (): void {
            Order::withDetails()->with(['items', 'customer.meta'])->limit(1)->get()->toArray();
        });
        $every = $this->countQueries(static function (): void {
            Order::withDetails()->with(['items', 'customer.meta'])->get()->toArray();
        });

        $this->assertSame($one, $every, "{$label}: 1 order took {$one} queries, {$all->count()} orders took {$every}");
        $this->assertArrayHasKey($label, self::ORDER_QUERIES, "{$label}: measured {$every} queries");
        $this->assertSame(self::ORDER_QUERIES[$label], $every, "{$label}: query count");
    }

    private function newPost(string $title): Post
    {
        $post = new Post;
        $post->post_title = $title;
        $post->post_status = 'publish';
        $post->post_type = 'post';
        $post->post_author = 1;
        $post->post_content = '';
        $post->post_excerpt = '';
        $post->setAttribute('to_ping', '');
        $post->setAttribute('pinged', '');
        $post->setAttribute('post_content_filtered', '');

        return $post;
    }

    /**
     * Every node in a tree, touching what a template reads.
     *
     * @param  array<int, MenuNode>  $nodes
     */
    private function countNodes(array $nodes): int
    {
        $count = 0;

        foreach ($nodes as $node) {
            $node->item->instance();
            $node->item->label();
            $count += 1 + $this->countNodes($node->children->all());
        }

        return $count;
    }
}
