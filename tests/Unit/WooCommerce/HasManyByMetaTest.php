<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\MetaLinkedPost;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Item;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

/**
 * The meta-keyed relation behind Product::items() (corcel/woocommerce #34:
 * has() and doesntHave() on it must build a clean existence query).
 */
class HasManyByMetaTest extends TestCase
{
    private const ALIAS = 'pressbridge_meta_key';

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo);
        OrderStorageTest::createOrderTables($pdo);
        ItemTest::createItemTables($pdo);
        ItemTest::seedStore($this->db());
    }

    protected function tearDown(): void
    {
        Eloquent::preventLazyLoading(false);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    private function product(int $id): Product
    {
        $product = Product::find($id);
        $this->assertInstanceOf(Product::class, $product);

        return $product;
    }

    /**
     * @param  iterable<Eloquent>  $models
     * @return list<int>
     */
    private static function ids(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = (int) $model->getKey();
        }

        sort($ids);

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function sql(callable $callback): array
    {
        $sql = [];
        $this->db()->listen(function ($query) use (&$sql): void {
            $sql[] = $query->sql;
        });
        $callback();

        return $sql;
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_items_is_a_meta_keyed_relation(): void
    {
        $this->assertInstanceOf(HasManyByMeta::class, $this->product(44)->items());
        $this->assertInstanceOf(HasManyByMeta::class, (new ProductVariation)->items());
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_lazy_load_reads_the_items_that_sold_the_product(): void
    {
        $this->assertSame([2, 7], self::ids($this->product(44)->items));
        $this->assertSame([1], self::ids($this->product(43)->items));
        $this->assertSame([], self::ids($this->product(50)->items));
        $this->assertInstanceOf(Item::class, $this->product(43)->items->first());
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_variation_reads_the_items_that_sold_it(): void
    {
        $variation = ProductVariation::find(46);
        $this->assertInstanceOf(ProductVariation::class, $variation);

        $this->assertSame([7], self::ids($variation->items));
        $this->assertSame([2], self::ids(ProductVariation::with('items')->find(45)?->items ?? []));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_an_unsaved_parent_has_no_items_without_a_query(): void
    {
        $sql = $this->sql(function (): void {
            $this->assertCount(0, (new Product)->items);
        });

        $this->assertSame([], $sql);
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_eager_load_matches_each_parent_in_one_query(): void
    {
        $products = null;
        $sql = $this->sql(function () use (&$products): void {
            $products = Product::with('items')->whereIn('ID', [43, 44, 50])->orderBy('ID')->get();
        });

        // Products, items (with their meta key), the items' meta.
        $this->assertCount(3, $sql);
        $this->assertNotNull($products);
        $byId = $products->keyBy('ID');
        $this->assertSame([1], self::ids($byId[43]->items));
        $this->assertSame([2, 7], self::ids($byId[44]->items));
        $this->assertTrue($byId[50]->relationLoaded('items'));
        $this->assertInstanceOf(Collection::class, $byId[50]->items);
        $this->assertCount(0, $byId[50]->items);
    }

    /**
     * Another meta value of an item that equals a parent key in the same
     * eager load (here item 6's _qty is 43) never matches it to that parent.
     *
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_eager_load_matches_on_the_relations_meta_key_only(): void
    {
        $this->db()->table('woocommerce_order_itemmeta')
            ->where('order_item_id', 6)->where('meta_key', '_qty')
            ->update(['meta_value' => '43']);

        $products = Product::with('items')->find([43, 47]);
        $byId = $products->keyBy('ID');

        $this->assertSame([1], self::ids($byId[43]->items));
        $this->assertSame([6], self::ids($byId[47]->items));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_the_eager_meta_key_does_not_leak_into_the_items(): void
    {
        $products = Product::with('items')->whereIn('ID', [43, 44])->get();

        foreach ($products as $product) {
            foreach ($product->items as $item) {
                $this->assertArrayNotHasKey(self::ALIAS, $item->getAttributes());
                $this->assertArrayNotHasKey(self::ALIAS, $item->getOriginal());
                $this->assertArrayNotHasKey(self::ALIAS, $item->toArray());
                $this->assertFalse($item->isDirty());
            }
        }
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_string_and_integer_keys_match(): void
    {
        $product = (new Product)->newFromBuilder(['ID' => '44', 'post_type' => 'product']);

        $this->assertSame([2, 7], self::ids($product->items));

        $collection = new Collection([(new Product)->newFromBuilder(['ID' => '44', 'post_type' => 'product'])]);
        $collection->load('items');
        $loaded = $collection->first();
        $this->assertInstanceOf(Product::class, $loaded);
        $this->assertSame([2, 7], self::ids($loaded->items));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_has_and_doesnt_have_read_the_sold_products(): void
    {
        $this->assertSame([43, 44, 47, 48], self::ids(Product::has('items')->get()));
        $this->assertSame([50], self::ids(Product::doesntHave('items')->get()));
    }

    /**
     * corcel/woocommerce #34: the existence query has no join and no stray
     * select or constraint from the relation.
     *
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_doesnt_have_builds_a_clean_existence_query(): void
    {
        $sql = strtolower(Product::doesntHave('items')->toSql());

        $this->assertStringContainsString('not exists', $sql);
        $this->assertStringNotContainsString('join', $sql);
        $this->assertStringNotContainsString(self::ALIAS, $sql);
        $this->assertSame(1, substr_count($sql, '"wp_woocommerce_order_itemmeta"."meta_key" = ?'));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_where_has_applies_the_callback_to_the_items(): void
    {
        $products = Product::whereHas('items', static function (Builder $query): void {
            $query->where('order_id', 61);
        })->get();

        $this->assertSame([44], self::ids($products));
        $this->assertSame([43, 47, 48, 50], self::ids(Product::whereDoesntHave('items', static function (Builder $query): void {
            $query->where('order_id', 61);
        })->get()));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_with_count_counts_the_items(): void
    {
        $counts = Product::withCount('items')->orderBy('ID')->get()->pluck('items_count', 'ID')->all();

        $this->assertSame([43 => 1, 44 => 2, 47 => 1, 48 => 1, 50 => 0], array_map('intval', $counts));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_has_on_a_variation_uses_the_variation_key(): void
    {
        $this->assertSame([45, 46], self::ids(ProductVariation::has('items')->get()));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_multisite_prefix_reads_its_own_tables(): void
    {
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        ItemTest::createItemTables($pdo, 'wp_2_');
        $this->db()->table('2_posts')->insert(['ID' => 50, 'post_type' => 'product', 'post_status' => 'publish']);
        $this->db()->table('2_posts')->insert(['ID' => 43, 'post_type' => 'product', 'post_status' => 'publish']);
        $this->db()->table('2_woocommerce_order_items')->insert(['order_item_id' => 30, 'order_item_name' => 'Site two', 'order_item_type' => 'line_item', 'order_id' => 1]);
        $this->db()->table('2_woocommerce_order_itemmeta')->insert(['order_item_id' => 30, 'meta_key' => '_product_id', 'meta_value' => '50']);

        $query = static fn () => (new Product)->setTablePrefix('wp_2_')->newQuery();
        $product = $query()->find(50);
        $this->assertInstanceOf(Product::class, $product);

        $this->assertSame([30], self::ids($product->items));
        $this->assertSame([30], self::ids($query()->with('items')->find(50)?->items ?? []));
        $this->assertSame([50], self::ids($query()->has('items')->get()));
        $this->assertSame([43], self::ids($query()->doesntHave('items')->get()));
    }

    /**
     * @group TC-106
     */
    #[Group('TC-106')]
    public function test_a_relation_from_a_table_to_itself(): void
    {
        foreach ([80, 81, 82, 83] as $id) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_type' => 'post', 'post_status' => 'publish']);
        }

        $this->db()->table('postmeta')->insert(['post_id' => 81, 'meta_key' => '_pb_linked_to', 'meta_value' => '80']);
        $this->db()->table('postmeta')->insert(['post_id' => 82, 'meta_key' => '_pb_linked_to', 'meta_value' => '80']);

        $parent = MetaLinkedPost::find(80);
        $this->assertInstanceOf(MetaLinkedPost::class, $parent);

        $this->assertSame([81, 82], self::ids($parent->linked));
        $this->assertSame([80], self::ids(MetaLinkedPost::whereIn('ID', [80, 81, 82, 83])->has('linked')->get()));
        $this->assertSame([0, 2], array_values(array_map('intval', MetaLinkedPost::whereIn('ID', [81, 80])->withCount('linked')->orderBy('ID', 'desc')->get()->pluck('linked_count')->all())));
    }
}
