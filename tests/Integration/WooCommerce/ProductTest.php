<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\WooCommerce;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;
use Stallyons\PressBridge\Tests\Integration\ProfileFixturesTest;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use Stallyons\PressBridge\WooCommerce\Model\ProductAttribute;
use Stallyons\PressBridge\WooCommerce\Model\ProductCategory;
use Stallyons\PressBridge\WooCommerce\Model\ProductTag;
use Stallyons\PressBridge\WooCommerce\Model\ProductVariation;

/**
 * Products read from the WooCommerce fixtures, checked against what
 * WooCommerce itself reported for each SKU (manifest woocommerce.products).
 *
 * @group TC-102
 */
#[Group('TC-102')]
class ProductTest extends IntegrationTestCase
{
    /** The seed's external product values. */
    private const PRODUCT_URL = 'https://example.com/pb-external-jacket';

    private const BUTTON_TEXT = 'Buy at PB Partner';

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        return ProfileFixturesTest::wooLabels();
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_every_sku_matches_the_manifest(string $label): void
    {
        $products = $this->connectTo($label);
        $models = $this->bySku();

        $this->assertSame($this->sorted(array_keys($products)), $this->sorted(array_keys($models)), "{$label}: SKUs");

        foreach ($products as $sku => $expected) {
            $model = $models[$sku];
            $at = "{$label}: {$sku}";

            $this->assertSame($expected['id'], (int) $model->getKey(), "{$at} id");
            $this->assertSame($expected['type'], $model->type, "{$at} type");
            $this->assertSame($expected['price'], $model->price, "{$at} price");
            $this->assertSame($expected['regular_price'], $model->regular_price ?? '', "{$at} regular price");
            $this->assertSame($expected['sale_price'], $model->sale_price ?? '', "{$at} sale price");
            $this->assertSame($expected['stock'], $model->stock === null || $model->stock === '' ? null : (int) $model->stock, "{$at} stock");
            $this->assertSame($expected['stock_status'], $model->stock_status, "{$at} stock status");
            $this->assertSame($expected['stock_status'] === 'instock', $model->in_stock, "{$at} in stock");
            $this->assertSame($expected['on_sale'], $model->on_sale, "{$at} on sale");
            $this->assertSame($expected['parent'], (int) $model->post_parent, "{$at} parent");
            $this->assertSame($expected['sale_from'], $this->rawMeta($model, '_sale_price_dates_from'), "{$at} raw sale start");
            $this->assertSame($expected['sale_to'], $this->rawMeta($model, '_sale_price_dates_to'), "{$at} raw sale end");

            if ($model instanceof ProductVariation) {
                $parent = $model->product;
                $this->assertInstanceOf(Product::class, $parent, "{$at} parent product");
                $this->assertSame($expected['parent'], (int) $parent->getKey(), "{$at} parent product");
                $this->assertSame($this->variationOptions($expected['attributes']), $model->variation_attributes, "{$at} variation attributes");
                $this->assertSame([], $expected['children'], "{$at} manifest children");
                $this->assertSame($expected['children'], $this->ids($model->children), "{$at} children");

                continue;
            }

            $this->assertInstanceOf(Product::class, $model);
            $this->assertSame($expected['children'], $this->ids($model->groupedProducts()), "{$at} grouped products");
            $this->assertSame($this->productOptions($expected['attributes']), $this->attributeOptions($model), "{$at} attributes");
        }
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_variable_products_paginate_with_their_variations(string $label): void
    {
        $products = $this->connectTo($label);

        $page = Product::published()->productType('variable')->with('variations')->paginate(10);
        $this->assertInstanceOf(LengthAwarePaginator::class, $page);

        $ids = [];
        foreach ($page->items() as $product) {
            $this->assertInstanceOf(Product::class, $product);
            $this->assertSame('variable', $product->type);
            $ids[] = (int) $product->getKey();
        }

        $this->assertSame($this->sorted([$products['PB-VARIABLE']['id'], $products['PB-VARIABLE-SALE']['id']]), $this->sorted($ids), "{$label}: the variable products");
        $this->assertSame(2, $page->total());

        $variable = null;
        foreach ($page->items() as $product) {
            if ((int) $product->getKey() === $products['PB-VARIABLE']['id']) {
                $variable = $product;
            }
        }
        $this->assertInstanceOf(Product::class, $variable);
        $this->assertTrue($variable->relationLoaded('variations'));
        $this->assertSame(
            [$products['PB-VARIABLE-RED']['id'], $products['PB-VARIABLE-BLUE']['id']],
            $this->ids($variable->variations),
            "{$label}: PB-VARIABLE variations"
        );

        $colors = [];
        foreach ($variable->variations as $variation) {
            $colors[] = $variation->variation_attributes;
        }
        $this->assertSame([['pa_color' => 'red'], ['pa_color' => 'blue']], $colors, "{$label}: variation attributes");
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_external_product_link(string $label): void
    {
        $this->connectTo($label);
        $external = $this->bySku()['PB-EXTERNAL'];

        $this->assertInstanceOf(Product::class, $external);
        $this->assertSame('external', $external->type);
        $this->assertSame(self::PRODUCT_URL, $external->product_url);
        $this->assertSame(self::BUTTON_TEXT, $external->button_text);
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_simple_product_category_and_tag(string $label): void
    {
        $this->connectTo($label);
        $simple = $this->bySku()['PB-SIMPLE'];
        $this->assertInstanceOf(Product::class, $simple);

        $categories = [];
        foreach ($simple->categories as $category) {
            $this->assertInstanceOf(ProductCategory::class, $category);
            $categories[] = $category->slug;
        }
        $this->assertSame(['pb-shop-shirts'], $categories);

        $tags = [];
        foreach ($simple->tags as $tag) {
            $this->assertInstanceOf(ProductTag::class, $tag);
            $tags[] = $tag->slug;
        }
        $this->assertSame(['pb-shop-sale'], $tags);

        // A seed input (set_weight('0.5')), not a manifest value.
        $this->assertSame('0.5', $simple->weight);
    }

    /**
     * A list eager-loaded as the docs advise serializes, on_sale included,
     * without a lazy load.
     *
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_eager_loaded_list_serializes_without_lazy_loads(string $label): void
    {
        $products = $this->connectTo($label);
        Model::preventLazyLoading();

        $list = Product::published()->with(['meta', 'productTypes', 'variations.meta'])->orderBy('ID')->get();

        $onSale = [];
        foreach ($list->toArray() as $row) {
            $this->assertIsArray($row);
            $onSale[(int) $row['ID']] = $row['on_sale'];
        }

        $expected = [];
        foreach ($products as $product) {
            if ($product['type'] !== 'variation') {
                $expected[$product['id']] = $product['on_sale'];
            }
        }
        ksort($expected);

        $this->assertSame($expected, $onSale, "{$label}: on sale, by id");
    }

    /**
     * @return array<string, array{id: int, type: string, price: string, regular_price: string, sale_price: string, stock: int|null, stock_status: string, on_sale: bool, sale_from: string|null, sale_to: string|null, parent: int, children: list<int>, attributes: array<string, list<string>>}>
     */
    private function connectTo(string $label): array
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $woo = $fixture->manifest()['woocommerce'];
        $this->assertIsArray($woo);
        $this->assertIsArray($woo['products']);

        /** @var array<string, array{id: int, type: string, price: string, regular_price: string, sale_price: string, stock: int|null, stock_status: string, on_sale: bool, sale_from: string|null, sale_to: string|null, parent: int, children: list<int>, attributes: array<string, list<string>>}> $products */
        $products = $woo['products'];

        return $products;
    }

    /**
     * A meta value as stored, or null when the row does not exist.
     */
    private function rawMeta(Product|ProductVariation $model, string $key): ?string
    {
        $row = $model->meta->firstWhere('meta_key', $key);

        return $row === null ? null : $row->getRawOriginal('meta_value');
    }

    /**
     * Every product and variation with a SKU, keyed by it.
     *
     * @return array<string, Product|ProductVariation>
     */
    private function bySku(): array
    {
        $models = [];

        foreach (Product::with('meta')->get() as $product) {
            if (is_string($product->sku) && $product->sku !== '') {
                $models[$product->sku] = $product;
            }
        }

        foreach (ProductVariation::with('meta')->get() as $variation) {
            if (is_string($variation->sku) && $variation->sku !== '') {
                $models[$variation->sku] = $variation;
            }
        }

        return $models;
    }

    /**
     * The manifest's attributes as the product reads them: keyed without
     * "pa_", options as a sorted set.
     *
     * @param  array<string, list<string>>  $attributes
     * @return array<string, list<string>>
     */
    private function productOptions(array $attributes): array
    {
        $options = [];

        foreach ($attributes as $name => $values) {
            $key = strpos($name, 'pa_') === 0 ? substr($name, 3) : $name;
            $options[$key] = $this->sorted($values);
        }

        return $options;
    }

    /**
     * @return array<string, list<string>>
     */
    private function attributeOptions(Product $product): array
    {
        $options = [];

        foreach ($product->attributes as $key => $attribute) {
            $this->assertInstanceOf(ProductAttribute::class, $attribute);
            $this->assertStringStartsNotWith('pa_', $key);
            $this->assertTrue($attribute->is_taxonomy, "{$key} is a global attribute");
            $this->assertSame('pa_'.$key, $attribute->taxonomy());
            $this->assertCount(count($attribute->options), $attribute->terms);

            /** @var list<string> $values */
            $values = $attribute->options;
            $options[$key] = $this->sorted($values);
        }

        return $options;
    }

    /**
     * A variation's manifest attributes ({"pa_color": ["red"]}) as
     * variation_attributes reads them ({"pa_color": "red"}).
     *
     * @param  array<string, list<string>>  $attributes
     * @return array<string, string>
     */
    private function variationOptions(array $attributes): array
    {
        $options = [];

        foreach ($attributes as $name => $values) {
            $this->assertCount(1, $values);
            $options[$name] = $values[0];
        }

        return $options;
    }

    /**
     * @param  iterable<Model>  $models
     * @return list<int>
     */
    private function ids(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = (int) $model->getKey();
        }

        return $ids;
    }

    /**
     * @template T of int|string
     *
     * @param  array<array-key, T>  $values
     * @return list<T>
     */
    private function sorted(array $values): array
    {
        $values = array_values($values);
        sort($values);

        return $values;
    }
}
