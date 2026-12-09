<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WakeupProbe;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Builder\ProductBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductAttribute;
use Stallyons\PressBridge\WooCommerce\Model\ProductCategory;
use Stallyons\PressBridge\WooCommerce\Model\ProductTag;
use Stallyons\PressBridge\WooCommerce\Model\ProductType;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;

class ProductTest extends TestCase
{
    /** A fixed "now" between the past and the future sale windows. */
    private const NOW = 1765000000;

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        self::createAttributeTable($this->db()->getPdo());
        Carbon::setTestNow(Carbon::createFromTimestamp(self::NOW));
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Model::preventLazyLoading(false);
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    public static function createAttributeTable(\PDO $pdo, string $prefix = 'wp_'): void
    {
        $pdo->exec("CREATE TABLE {$prefix}woocommerce_attribute_taxonomies (attribute_id INTEGER PRIMARY KEY AUTOINCREMENT, attribute_name TEXT NOT NULL DEFAULT '', attribute_label TEXT NULL, attribute_type TEXT NOT NULL DEFAULT 'select', attribute_orderby TEXT NOT NULL DEFAULT 'menu_order', attribute_public INTEGER NOT NULL DEFAULT 1)");
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function seed(): void
    {
        $db = $this->db();
        $db->table('woocommerce_attribute_taxonomies')->insert([
            'attribute_id' => 1, 'attribute_name' => 'color', 'attribute_label' => 'Color',
            'attribute_type' => 'select', 'attribute_orderby' => 'menu_order', 'attribute_public' => 0,
        ]);

        $terms = [
            1 => ['simple', 'product_type'], 2 => ['variable', 'product_type'], 3 => ['grouped', 'product_type'],
            4 => ['external', 'product_type'], 5 => ['pb-shop-shirts', 'product_cat'], 6 => ['cotton', 'product_tag'],
            7 => ['red', 'pa_color'], 8 => ['blue', 'pa_color'], 9 => ['news', 'category'], 10 => ['large', 'pa_size'],
        ];

        foreach ($terms as $id => [$slug, $taxonomy]) {
            $db->table('terms')->insert(['term_id' => $id, 'name' => ucfirst($slug), 'slug' => $slug, 'term_group' => 0]);
            // term_taxonomy_id differs from term_id, so a lookup by the wrong key finds nothing.
            $db->table('term_taxonomy')->insert([
                'term_taxonomy_id' => $id + 100, 'term_id' => $id, 'taxonomy' => $taxonomy,
                'description' => '', 'parent' => 0, 'count' => 0,
            ]);
        }

        $this->product(10, 'simple', [
            '_price' => '15.00', '_regular_price' => '20.00', '_sale_price' => '15.00', '_sku' => 'PB-SIMPLE',
            '_tax_status' => 'taxable', '_weight' => '0.5', '_length' => '10', '_width' => '5', '_height' => '2',
            '_virtual' => 'no', '_downloadable' => 'yes', '_stock' => '7', '_stock_status' => 'instock',
            '_thumbnail_id' => '50', '_product_image_gallery' => '52,51',
            '_upsell_ids' => serialize([12, 11]), '_crosssell_ids' => serialize([13]),
            '_product_attributes' => serialize([
                'pa_color' => ['name' => 'pa_color', 'value' => '', 'position' => 0, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 1],
                'size' => ['name' => 'Size', 'value' => 'S | M', 'position' => 1, 'is_visible' => 0, 'is_variation' => 0, 'is_taxonomy' => 0],
            ]),
        ], [5, 6, 7, 8]);
        $this->product(11, 'variable', ['_price' => '25.00', '_sku' => 'PB-VARIABLE', '_stock_status' => 'instock']);
        $this->variation(21, 11, 2, 'publish', ['_regular_price' => '25.00', '_sale_price' => '', '_price' => '25.00', 'attribute_pa_color' => 'red']);
        $this->variation(22, 11, 1, 'publish', ['_regular_price' => '27.00', '_sale_price' => '', '_price' => '27.00', 'attribute_pa_color' => 'blue']);
        // A disabled (private) variation on sale does not put the product on sale.
        $this->variation(23, 11, 3, 'private', ['_regular_price' => '30.00', '_sale_price' => '20.00', '_price' => '20.00']);
        $this->product(12, 'grouped', ['_children' => serialize([16, 15])]);
        $this->product(13, 'external', [
            '_product_url' => 'https://example.com/pb-external-jacket', '_button_text' => 'Buy at PB Partner',
        ]);
        $this->product(14, 'variable', ['_price' => '45.00']);
        $this->variation(24, 14, 1, 'publish', ['_regular_price' => '50.00', '_sale_price' => '45.00', '_price' => '45.00']);
        $this->variation(25, 14, 2, 'publish', ['_regular_price' => '50.00', '_sale_price' => '', '_price' => '50.00']);
        $this->product(15, 'simple', ['_sku' => 'PB-CHILD-1']);
        $this->product(16, 'simple', ['_sku' => 'PB-CHILD-2']);
        // An imported stub: no meta, no terms.
        $db->table('posts')->insert(['ID' => 17, 'post_title' => 'Stub', 'post_type' => 'product', 'post_status' => 'publish']);

        // A blog post filed under the "simple" product type term.
        $db->table('posts')->insert(['ID' => 30, 'post_title' => 'Not a product', 'post_type' => 'post', 'post_status' => 'publish']);
        $db->table('term_relationships')->insert(['object_id' => 30, 'term_taxonomy_id' => 101, 'term_order' => 0]);

        foreach ([50, 51, 52] as $id) {
            $db->table('posts')->insert(['ID' => $id, 'post_title' => "Image {$id}", 'post_type' => 'attachment', 'post_status' => 'inherit']);
        }
    }

    /**
     * @param  array<string, string>  $meta
     * @param  list<int>  $termIds
     */
    private function product(int $id, string $type, array $meta, array $termIds = []): void
    {
        $db = $this->db();
        $db->table('posts')->insert(['ID' => $id, 'post_title' => "Product {$id}", 'post_type' => 'product', 'post_status' => 'publish']);
        $this->meta($id, $meta);
        $typeTerm = ['simple' => 1, 'variable' => 2, 'grouped' => 3, 'external' => 4][$type];

        foreach (array_merge([$typeTerm], $termIds) as $termId) {
            $db->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => $termId + 100, 'term_order' => 0]);
        }
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function variation(int $id, int $parent, int $order, string $status, array $meta): void
    {
        $this->db()->table('posts')->insert([
            'ID' => $id, 'post_title' => "Variation {$id}", 'post_type' => 'product_variation',
            'post_status' => $status, 'post_parent' => $parent, 'menu_order' => $order,
        ]);
        $this->meta($id, $meta);
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function meta(int $id, array $meta): void
    {
        foreach ($meta as $key => $value) {
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    private function find(int $id): Product
    {
        $product = Product::find($id);
        $this->assertInstanceOf(Product::class, $product);

        return $product;
    }

    /**
     * A product with only the given meta, saved under a fresh ID.
     *
     * @param  array<string, string>  $meta
     */
    private function priced(array $meta): Product
    {
        $id = 200 + (int) $this->db()->table('posts')->count();
        $this->product($id, 'simple', $meta);

        return $this->find($id);
    }

    private function startCounting(): void
    {
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
    }

    private function queries(): int
    {
        return count($this->db()->getQueryLog());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_pricing_accessors_read_the_stored_meta(): void
    {
        $product = $this->find(10);

        $this->assertSame('15.00', $product->price);
        $this->assertSame('20.00', $product->regular_price);
        $this->assertSame('15.00', $product->sale_price);
        $this->assertTrue($product->on_sale);
        $this->assertSame('PB-SIMPLE', $product->sku);
        $this->assertSame('taxable', $product->tax_status);
        $this->assertTrue($product->is_taxable);
        $this->assertSame('0.5', $product->weight);
        $this->assertSame('10', $product->length);
        $this->assertSame('5', $product->width);
        $this->assertSame('2', $product->height);
        $this->assertFalse($product->is_virtual);
        $this->assertTrue($product->is_downloadable);
        $this->assertSame('7', $product->stock);
        $this->assertTrue($product->in_stock);
        $this->assertSame('instock', $product->stock_status);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_stock_status_is_read_as_stored(): void
    {
        $product = $this->priced(['_stock_status' => 'onbackorder', '_stock' => '0', '_tax_status' => 'none']);

        $this->assertSame('onbackorder', $product->stock_status);
        $this->assertFalse($product->in_stock);
        $this->assertSame('0', $product->stock);
        $this->assertFalse($product->is_taxable);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_to_array_appends_corcels_list(): void
    {
        $array = $this->find(10)->toArray();

        foreach (['price', 'regular_price', 'sale_price', 'on_sale', 'sku', 'tax_status', 'weight', 'length',
            'width', 'height', 'is_virtual', 'is_downloadable', 'stock', 'in_stock'] as $key) {
            $this->assertArrayHasKey($key, $array);
        }

        $this->assertSame('15.00', $array['price']);
        $this->assertSame('product', $array['post_type']);
        $this->assertArrayNotHasKey('stock_status', $array);
        $this->assertArrayNotHasKey('type', $array);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_compares_numbers_not_strings(): void
    {
        $this->assertTrue($this->priced(['_regular_price' => '10', '_sale_price' => '9'])->on_sale);
        $this->assertFalse($this->priced(['_regular_price' => '9', '_sale_price' => '10'])->on_sale);
        $this->assertFalse($this->priced(['_regular_price' => '10.00', '_sale_price' => '10'])->on_sale);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function nonNumericPrices(): array
    {
        return [
            'empty sale' => [['_regular_price' => '10', '_sale_price' => '']],
            'text sale' => [['_regular_price' => '10', '_sale_price' => 'abc']],
            'comma sale' => [['_regular_price' => '10', '_sale_price' => '1,5']],
            'empty regular' => [['_regular_price' => '', '_sale_price' => '5']],
            'text regular' => [['_regular_price' => 'abc', '_sale_price' => '5']],
            'no regular' => [['_sale_price' => '5']],
            'no prices' => [[]],
            'serialized sale' => [['_regular_price' => '10', '_sale_price' => serialize([1])]],
        ];
    }

    /**
     * @dataProvider nonNumericPrices
     *
     * @group TC-102
     *
     * @param  array<string, string>  $meta
     */
    #[DataProvider('nonNumericPrices')]
    #[Group('TC-102')]
    public function test_on_sale_ignores_non_numeric_prices(array $meta): void
    {
        $this->assertFalse($this->priced($meta)->on_sale);
    }

    /**
     * Evidence (WooCommerce 3.9.5 and 11.3.1): a sale whose window has ended
     * keeps its _sale_price and is not on sale.
     *
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_is_false_after_the_scheduled_window(): void
    {
        $product = $this->priced([
            '_regular_price' => '40.00', '_sale_price' => '30.00', '_price' => '40.00',
            '_sale_price_dates_from' => '946684800', '_sale_price_dates_to' => '946771200',
        ]);

        $this->assertFalse($product->on_sale);
        $this->assertSame('30.00', $product->sale_price);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_is_false_before_the_scheduled_window(): void
    {
        $product = $this->priced([
            '_regular_price' => '40.00', '_sale_price' => '30.00',
            '_sale_price_dates_from' => '4070908800', '_sale_price_dates_to' => '4070995200',
        ]);

        $this->assertFalse($product->on_sale);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_with_only_an_end_date_is_on_until_then(): void
    {
        $product = $this->priced(['_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_to' => '4102358400']);

        $this->assertTrue($product->on_sale);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_with_empty_dates_has_no_window(): void
    {
        $product = $this->priced([
            '_regular_price' => '40.00', '_sale_price' => '30.00',
            '_sale_price_dates_from' => '', '_sale_price_dates_to' => '',
        ]);

        $this->assertTrue($product->on_sale);
    }

    /**
     * The stored timestamps are compared exactly: no day is added to "to".
     *
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_window_boundaries_are_inclusive_and_exact(): void
    {
        $product = $this->priced([
            '_regular_price' => '40.00', '_sale_price' => '30.00',
            '_sale_price_dates_from' => '1000', '_sale_price_dates_to' => '2000',
        ]);

        Carbon::setTestNow(Carbon::createFromTimestamp(999));
        $this->assertFalse($product->on_sale);
        Carbon::setTestNow(Carbon::createFromTimestamp(1000));
        $this->assertTrue($product->on_sale);
        Carbon::setTestNow(Carbon::createFromTimestamp(2000));
        $this->assertTrue($product->on_sale);
        Carbon::setTestNow(Carbon::createFromTimestamp(2001));
        $this->assertFalse($product->on_sale);
    }

    /**
     * The schedule follows Carbon's clock; there is no clock of its own.
     *
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_the_sale_clock_is_carbons(): void
    {
        $this->assertFalse(method_exists(Product::class, 'setClock'));
        $this->assertSame(self::NOW, Product::saleTime());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_on_sale_with_an_unreadable_date_is_false(): void
    {
        $product = $this->priced(['_regular_price' => '40.00', '_sale_price' => '30.00', '_sale_price_dates_to' => 'soon']);

        $this->assertFalse($product->on_sale);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variable_product_is_on_sale_when_a_variation_is(): void
    {
        $this->assertTrue($this->find(14)->on_sale);
        $this->assertFalse($this->find(11)->on_sale);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variable_product_on_sale_lazy_loads_the_variations_once(): void
    {
        $product = $this->find(14);
        $product->load('productTypes');
        $product->load('meta');

        $this->startCounting();
        $this->assertTrue($product->on_sale);
        $this->assertTrue($product->relationLoaded('variations'));
        $this->assertLessThanOrEqual(2, $this->queries());

        $this->startCounting();
        $this->assertTrue($product->on_sale);
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variable_product_on_sale_respects_lazy_loading_prevention(): void
    {
        // Eloquent marks models for prevention only in results of two or more.
        Model::preventLazyLoading();
        $product = Product::query()->with(['meta', 'productTypes'])->whereIn('ID', [11, 14])->orderBy('ID', 'desc')->get()->first();
        $this->assertInstanceOf(Product::class, $product);

        $this->expectException(LazyLoadingViolationException::class);
        $product->on_sale;
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_serializing_simple_products_needs_only_their_meta(): void
    {
        $this->product(60, 'simple', ['_regular_price' => '10.00', '_sale_price' => '', '_price' => '10.00']);
        $this->product(61, 'simple', ['_regular_price' => '12.00', '_price' => '12.00']);
        Model::preventLazyLoading();
        $products = Product::query()->with('meta')->whereIn('ID', [60, 61])->orderBy('ID')->get();

        $this->startCounting();
        $array = $products->toArray();

        $this->assertSame(0, $this->queries());
        $this->assertSame([false, false], array_column($array, 'on_sale'));
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_product_type_scope_paginates(): void
    {
        $page = Product::productType('variable')->with('variations')->orderBy('ID')->paginate(1);

        $this->assertSame(2, $page->total());
        $this->assertSame([11], $page->getCollection()->map(static fn ($p): int => (int) $p->ID)->all());
        $first = $page->getCollection()->first();
        $this->assertInstanceOf(Product::class, $first);
        $this->assertSame([22, 21, 23], $first->variations->map(static fn ($v): int => (int) $v->ID)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variable_product_on_sale_uses_eager_loaded_variations(): void
    {
        $products = Product::query()
            ->with(['meta', 'productTypes', 'variations.meta'])
            ->whereIn('ID', [11, 14, 10])
            ->orderBy('ID')
            ->get();

        $this->startCounting();
        $this->assertSame([true, false, true], $products->map(static fn (Product $p): bool => $p->on_sale)->all());
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_no_query_when_a_product_is_constructed(): void
    {
        Product::clearBootedModels();
        $this->startCounting();

        new Product;
        new ProductVariation;
        Product::query();

        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_type_reads_the_product_type_term(): void
    {
        $this->assertSame('simple', $this->find(10)->type);
        $this->assertSame('variable', $this->find(11)->type);
        $this->assertSame('grouped', $this->find(12)->type);
        $this->assertSame('external', $this->find(13)->type);
        $this->assertNull($this->find(17)->type);
        $this->assertSame('product', $this->find(10)->post_type);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_writing_type_still_writes_post_type(): void
    {
        $product = $this->find(10);
        $product->type = 'product';

        $this->assertSame('product', $product->getAttributes()['post_type']);
        $this->assertArrayNotHasKey('type', $product->getAttributes());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_product_type_scope_keeps_the_post_type_filter(): void
    {
        $query = Product::productType('simple');
        $this->assertInstanceOf(ProductBuilder::class, $query);

        $this->assertSame([10, 15, 16], $query->orderBy('ID')->pluck('ID')->map(static fn ($id): int => (int) $id)->all());
        $this->assertSame(
            [11, 12, 14],
            Product::productTypeIn(['variable', 'grouped'])->orderBy('ID')->pluck('ID')->map(static fn ($id): int => (int) $id)->all()
        );
        $this->assertSame([], Product::productType('nope')->pluck('ID')->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_type_scope_stays_the_post_type_filter(): void
    {
        $this->assertSame(8, Product::query()->count());
        $this->assertSame(8, Product::type('product')->count());
        $this->assertSame(
            [11, 14],
            Product::published()->productType('variable')->with('variations')->orderBy('ID')->pluck('ID')->map(static fn ($id): int => (int) $id)->all()
        );
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_relations_read_categories_tags_and_types(): void
    {
        $product = $this->find(10);

        $this->assertContainsOnlyInstancesOf(ProductCategory::class, $product->categories);
        $this->assertSame(['pb-shop-shirts'], $product->categories->map(static fn ($c) => $c->slug)->all());
        $this->assertContainsOnlyInstancesOf(ProductTag::class, $product->tags);
        $this->assertSame(['cotton'], $product->tags->map(static fn ($t) => $t->slug)->all());
        $this->assertContainsOnlyInstancesOf(ProductType::class, $product->productTypes);
        $this->assertSame(['simple'], $product->productTypes->map(static fn ($t) => $t->slug)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_variations_are_ordered_by_menu_order_then_id(): void
    {
        $variations = $this->find(11)->variations;

        $this->assertContainsOnlyInstancesOf(ProductVariation::class, $variations);
        $this->assertSame([22, 21, 23], $variations->map(static fn ($v): int => (int) $v->ID)->all());
        $this->assertSame([], $this->find(10)->variations->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_attributes_read_global_and_custom_attributes(): void
    {
        $attributes = $this->find(10)->attributes;

        $this->assertInstanceOf(Collection::class, $attributes);
        $this->assertSame(['color', 'Size'], $attributes->keys()->all());
        $this->assertContainsOnlyInstancesOf(ProductAttribute::class, $attributes);

        $color = $attributes->get('color');
        $this->assertInstanceOf(ProductAttribute::class, $color);
        $this->assertTrue($color->exists);
        $this->assertSame('color', $color->slug);
        $this->assertSame('Color', $color->name);
        $this->assertSame('select', $color->type);
        $this->assertSame('menu_order', $color->order_by);
        $this->assertFalse($color->public);
        $this->assertSame(['red', 'blue'], $color->options);
        $this->assertContainsOnlyInstancesOf(Term::class, $color->terms);
        $this->assertSame(['red', 'blue'], $color->terms->map(static fn (Term $t) => $t->slug)->all());
        $this->assertSame(0, $color->position);
        $this->assertTrue($color->is_visible);
        $this->assertFalse($color->is_variation);
        $this->assertTrue($color->is_taxonomy);
        $this->assertSame('pa_color', $color->taxonomy());

        $size = $attributes->get('Size');
        $this->assertInstanceOf(ProductAttribute::class, $size);
        $this->assertFalse($size->exists);
        $this->assertSame('Size', $size->name);
        $this->assertSame('size', $size->slug);
        $this->assertSame(['S', 'M'], $size->options);
        $this->assertSame([], $size->terms->all());
        $this->assertSame(1, $size->position);
        $this->assertFalse($size->is_visible);
        $this->assertFalse($size->is_variation);
        $this->assertFalse($size->is_taxonomy);
        $this->assertNull($size->taxonomy());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_every_attribute_entry_has_terms(): void
    {
        $slugs = [];

        foreach ($this->find(10)->attributes as $name => $attribute) {
            $slugs[$name] = $attribute->terms->pluck('slug')->all();
        }

        $this->assertSame(['color' => ['red', 'blue'], 'Size' => []], $slugs);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_global_attribute_wins_over_a_custom_one_with_its_name(): void
    {
        $custom = ['name' => 'color', 'value' => 'Pink', 'position' => 0, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 0];
        $global = ['name' => 'pa_color', 'value' => '', 'position' => 1, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 1];
        $this->db()->table('term_relationships')->insert(['object_id' => 15, 'term_taxonomy_id' => 107, 'term_order' => 0]);
        $this->db()->table('term_relationships')->insert(['object_id' => 16, 'term_taxonomy_id' => 107, 'term_order' => 0]);
        $this->meta(15, ['_product_attributes' => serialize(['color' => $custom, 'pa_color' => $global])]);
        $this->meta(16, ['_product_attributes' => serialize(['pa_color' => $global, 'color' => $custom])]);

        foreach ([15, 16] as $id) {
            $attributes = $this->find($id)->attributes;

            $this->assertSame(['color'], $attributes->keys()->all());
            $color = $attributes->get('color');
            $this->assertInstanceOf(ProductAttribute::class, $color);
            $this->assertTrue($color->is_taxonomy);
            $this->assertSame(['red'], $color->options);
        }
    }

    /**
     * A custom attribute named "42" is stored under the key "42", which
     * unserialize() turns into the integer 42.
     *
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_numeric_custom_attribute_name_is_read(): void
    {
        $this->meta(15, ['_product_attributes' => serialize([
            '42' => ['name' => '42', 'value' => 'S | M', 'position' => 0, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 0],
            '2024' => ['name' => '', 'value' => 'Yes', 'position' => 1, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 0],
        ])]);

        $attributes = $this->find(15)->attributes;

        $this->assertSame(['42', '2024'], array_map('strval', $attributes->keys()->all()));
        $entry = $attributes->get('42');
        $this->assertInstanceOf(ProductAttribute::class, $entry);
        $this->assertSame('42', $entry->name);
        $this->assertSame('42', $entry->slug);
        $this->assertSame(['S', 'M'], $entry->options);
        $year = $attributes->get('2024');
        $this->assertInstanceOf(ProductAttribute::class, $year);
        $this->assertSame('2024', $year->name);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_unsaved_attribute_entries_are_read_only(): void
    {
        $size = $this->find(10)->attributes->get('Size');
        $this->assertInstanceOf(ProductAttribute::class, $size);
        $this->assertFalse($size->exists);

        try {
            $size->save();
            $this->fail('A custom attribute entry was saved.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('read-only attribute entry', $e->getMessage());
        }

        $this->assertSame(1, $this->db()->table('woocommerce_attribute_taxonomies')->count());

        // A definition row read through a product, and a new definition, still save.
        $color = $this->find(10)->attributes->get('color');
        $this->assertInstanceOf(ProductAttribute::class, $color);
        $color->setAttribute('attribute_label', 'Colour');
        $this->assertTrue($color->save());
        $this->assertTrue((new ProductAttribute)->forceFill(['attribute_name' => 'material', 'attribute_label' => 'Material'])->save());
        $this->assertSame(2, $this->db()->table('woocommerce_attribute_taxonomies')->count());
    }

    /**
     * A grouped or external product stores no regular price, so on_sale
     * reads its product type: lists of them need productTypes loaded.
     *
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_serializing_grouped_products_needs_their_product_types(): void
    {
        Model::preventLazyLoading();

        $products = Product::query()->with(['meta', 'productTypes'])->whereIn('ID', [12, 13])->orderBy('ID')->get();
        $this->startCounting();
        $array = $products->toArray();
        $this->assertSame(0, $this->queries());
        $this->assertSame([false, false], array_column($array, 'on_sale'));

        $products = Product::query()->with('meta')->whereIn('ID', [12, 13])->orderBy('ID')->get();
        $this->expectException(LazyLoadingViolationException::class);
        $products->toArray();
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_attributes_survive_a_missing_attribute_definition(): void
    {
        $this->db()->table('term_relationships')->insert(['object_id' => 15, 'term_taxonomy_id' => 110, 'term_order' => 0]);
        $this->meta(15, ['_product_attributes' => serialize([
            'pa_size' => ['name' => 'pa_size', 'value' => '', 'position' => 0, 'is_visible' => 1, 'is_variation' => 0, 'is_taxonomy' => 1],
        ])]);

        $attributes = $this->find(15)->attributes;

        $this->assertSame(['size'], $attributes->keys()->all());
        $size = $attributes->get('size');
        $this->assertInstanceOf(ProductAttribute::class, $size);
        $this->assertFalse($size->exists);
        $this->assertSame('size', $size->slug);
        $this->assertSame('size', $size->name);
        $this->assertSame(['large'], $size->options);
        $this->assertSame(['large'], $size->terms->pluck('slug')->all());
        $this->assertTrue($size->is_taxonomy);
        $this->assertSame('pa_size', $size->taxonomy());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_attributes_query_the_definitions_once_per_read(): void
    {
        $product = $this->find(10);
        $product->load('meta', 'taxonomies');

        $this->startCounting();
        $product->attributes;
        $this->assertSame(1, $this->queries());

        // Products without global attributes never read the table.
        $plain = $this->find(13);
        $plain->load('meta');
        $this->startCounting();
        $this->assertSame([], $plain->attributes->all());
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_upsells_and_crosssells_keep_stored_order(): void
    {
        $product = $this->find(10);

        $this->assertSame([12, 11], $product->upsells->map(static fn ($p): int => (int) $p->ID)->all());
        $this->assertContainsOnlyInstancesOf(Product::class, $product->upsells);
        $this->assertSame([13], $product->crosssells->map(static fn ($p): int => (int) $p->ID)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_grouped_products_keep_stored_order(): void
    {
        $children = $this->find(12)->groupedProducts();

        $this->assertSame([16, 15], $children->map(static fn ($p): int => (int) $p->ID)->all());
        $this->assertContainsOnlyInstancesOf(Product::class, $children);
        $this->assertSame([], $this->find(10)->groupedProducts()->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_gallery_starts_with_the_thumbnail(): void
    {
        $product = $this->find(10);
        $product->load('meta');

        $this->startCounting();
        $gallery = $product->gallery;

        $this->assertContainsOnlyInstancesOf(Attachment::class, $gallery);
        $this->assertSame([50, 52, 51], $gallery->map(static fn ($a): int => (int) $a->ID)->all());
        $this->assertSame(1, $this->queries());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_gallery_skips_missing_and_invalid_ids(): void
    {
        $product = $this->priced(['_product_image_gallery' => '51, x,999,,0,52']);

        $this->assertSame([51, 52], $product->gallery->map(static fn ($a): int => (int) $a->ID)->all());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_external_product_url_and_button_text(): void
    {
        $product = $this->find(13);

        $this->assertSame('https://example.com/pb-external-jacket', $product->product_url);
        $this->assertSame('Buy at PB Partner', $product->button_text);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_product_without_meta_reads_safely(): void
    {
        $product = $this->find(17);

        foreach (['price', 'regular_price', 'sale_price', 'sku', 'tax_status', 'weight', 'length', 'width',
            'height', 'stock', 'stock_status', 'product_url', 'button_text', 'type'] as $key) {
            $this->assertNull($product->{$key}, $key);
        }

        foreach (['on_sale', 'is_taxable', 'is_virtual', 'is_downloadable', 'in_stock'] as $key) {
            $this->assertFalse($product->{$key}, $key);
        }

        $this->assertSame([], $product->attributes->all());
        $this->assertSame([], $product->upsells->all());
        $this->assertSame([], $product->crosssells->all());
        $this->assertSame([], $product->gallery->all());
        $this->assertSame([], $product->groupedProducts()->all());
        $this->assertSame([], $product->variations->all());
        $this->assertIsArray($product->toArray());
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_serialized_objects_are_never_created(): void
    {
        $probe = new WakeupProbe;
        $probe->armed = true;
        $object = serialize($probe);
        $inList = serialize([12, $probe]);
        $probe->armed = false;
        unset($probe);
        WakeupProbe::$touched = false;

        $this->product(40, 'grouped', [
            '_product_attributes' => $object,
            '_upsell_ids' => $inList,
            '_crosssell_ids' => $object,
            '_children' => $inList,
        ]);
        $this->product(41, 'simple', [
            '_product_attributes' => serialize(['pa_color' => $object, 'x' => ['name' => 'X', 'value' => $inList, 'is_taxonomy' => 0]]),
        ]);

        $product = $this->find(40);
        $this->assertSame([], $product->attributes->all());
        $this->assertSame([12], $product->upsells->map(static fn ($p): int => (int) $p->ID)->all());
        $this->assertSame([], $product->crosssells->all());
        $this->assertSame([12], $product->groupedProducts()->map(static fn ($p): int => (int) $p->ID)->all());

        $other = $this->find(41)->attributes;
        $this->assertSame(['X'], $other->keys()->all());

        gc_collect_cycles();
        $this->assertFalse(WakeupProbe::$touched);
    }

    /**
     * @group TC-102
     */
    #[Group('TC-102')]
    public function test_a_site_table_prefix_is_used_throughout(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        /** @var Connection $second */
        $second = $this->capsule->getConnection('second');
        $pdo = $second->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        self::createAttributeTable($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type, post_status) VALUES (5, 'Site two', 'product', 'publish')");
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type, post_status, post_parent) VALUES (6, 'Var', 'product_variation', 'publish', 5)");
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (6, '_regular_price', '5'), (6, '_sale_price', '4')");
        $pdo->exec("INSERT INTO wp_2_terms (term_id, name, slug) VALUES (1, 'variable', 'variable'), (2, 'Green', 'green')");
        $pdo->exec("INSERT INTO wp_2_term_taxonomy (term_taxonomy_id, term_id, taxonomy) VALUES (1, 1, 'product_type'), (2, 2, 'pa_shade')");
        $pdo->exec('INSERT INTO wp_2_term_relationships (object_id, term_taxonomy_id) VALUES (5, 1), (5, 2)');
        $pdo->exec("INSERT INTO wp_2_woocommerce_attribute_taxonomies (attribute_name, attribute_label) VALUES ('shade', 'Shade')");
        $pdo->exec('INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (5, \'_product_attributes\', \''.serialize([
            'pa_shade' => ['name' => 'pa_shade', 'value' => '', 'position' => 0, 'is_visible' => 1, 'is_variation' => 1, 'is_taxonomy' => 1],
        ]).'\')');

        $site = (new Product)->setConnection('second')->setTablePrefix('wp_2_');

        $product = $site->newQuery()->productType('variable')->first();
        $this->assertInstanceOf(Product::class, $product);
        $this->assertSame(5, (int) $product->ID);
        $this->assertSame('variable', $product->type);
        $this->assertTrue($product->on_sale);
        $this->assertSame('wp_2_', $product->variations->first()?->getTablePrefix());

        $shade = $product->attributes->get('shade');
        $this->assertInstanceOf(ProductAttribute::class, $shade);
        $this->assertSame('Shade', $shade->name);
        $this->assertSame(['green'], $shade->options);
        $this->assertSame('wp_2_', $shade->getTablePrefix());
    }
}
