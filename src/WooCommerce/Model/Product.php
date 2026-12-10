<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as BaseCollection;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\WooCommerce\Model\Builder\ProductBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Concerns\ProductPricing;
use Stallyons\PressBridge\WooCommerce\Model\Meta\ItemMeta;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;

/**
 * A WooCommerce product (post type "product"). Prices, stock and the other
 * product data are read from its meta, the product type from the
 * "product_type" taxonomy.
 *
 * Products are not added to the post-type registry, so Post queries still
 * load product rows as Post. Register the class to change that:
 * Post::registerPostType('product', Product::class).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string|null $type The product type slug; writing type still writes post_type.
 * @property-read BaseCollection<string, ProductAttribute> $attributes
 * @property-read Collection<int, Product> $crosssells
 * @property-read Collection<int, Product> $upsells
 * @property-read Collection<int, Attachment> $gallery
 * @property-read string|null $product_url
 * @property-read string|null $button_text
 * @property-read Collection<int, ProductCategory> $categories
 * @property-read Collection<int, ProductTag> $tags
 * @property-read Collection<int, ProductType> $productTypes
 * @property-read Collection<int, ProductVariation> $variations
 * @property-read Collection<int, Item> $items
 *
 * @method static ProductBuilder<static> query()
 * @method static ProductBuilder<static> productType(string $slug)
 * @method static ProductBuilder<static> productTypeIn(array<array-key, string> $slugs)
 * @method static ProductBuilder<static> published()
 * @method static ProductBuilder<static> priceBetween(int|float|string $min, int|float|string $max)
 * @method static ProductBuilder<static> inStock()
 * @method static ProductBuilder<static> stockStatus(string|array<array-key, string> $status)
 * @method static ProductBuilder<static> onSale()
 * @method static ProductBuilder<static> withoutLookupTable()
 * @method static ProductBuilder<static> type(string $type)
 */
class Product extends Post
{
    use ProductPricing;

    /** @var string|null */
    protected $postType = 'product';

    /**
     * The fields toArray() adds (Corcel's list; it replaces Post's).
     *
     * @var list<string>
     */
    protected $appends = [
        'price',
        'regular_price',
        'sale_price',
        'on_sale',
        'sku',
        'tax_status',
        'weight',
        'length',
        'width',
        'height',
        'is_virtual',
        'is_downloadable',
        'stock',
        'in_stock',
    ];

    /**
     * @param  Builder  $query
     * @return ProductBuilder<static>
     */
    public function newEloquentBuilder($query)
    {
        /** @var ProductBuilder<static> $builder */
        $builder = new ProductBuilder($query);

        return $builder;
    }

    /**
     * The time (Unix seconds) sale schedules are checked against. Follows
     * Carbon's test time when one is set.
     *
     * @internal
     */
    public static function saleTime(): int
    {
        return Carbon::now()->getTimestamp();
    }

    /**
     * The product's categories (taxonomy "product_cat").
     *
     * @return BelongsToMany<ProductCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'term_relationships', 'object_id', 'term_taxonomy_id');
    }

    /**
     * The product's tags (taxonomy "product_tag").
     *
     * @return BelongsToMany<ProductTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ProductTag::class, 'term_relationships', 'object_id', 'term_taxonomy_id');
    }

    /**
     * The product's type terms (taxonomy "product_type"); a product has one.
     *
     * @return BelongsToMany<ProductType, $this>
     */
    public function productTypes(): BelongsToMany
    {
        return $this->belongsToMany(ProductType::class, 'term_relationships', 'object_id', 'term_taxonomy_id');
    }

    /**
     * The variations of a variable product, of every status, by menu_order
     * then ID.
     *
     * @return HasMany<ProductVariation, $this>
     */
    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class, 'post_parent')
            ->orderBy('menu_order')
            ->orderBy('ID');
    }

    /**
     * The order items that sold this product (item meta _product_id), by
     * item ID. Works with with(), has(), doesntHave(), whereHas() and
     * withCount(). A variation's sales are also the variable product's.
     *
     * @return HasManyByMeta<Item, $this>
     */
    public function items(): HasManyByMeta
    {
        $item = $this->newRelatedInstance(Item::class);

        /** @var HasManyByMeta<Item, $this> $relation */
        $relation = new HasManyByMeta($item->newQuery()->orderBy($item->qualifyColumn('order_item_id')), $this, (new ItemMeta)->getTable(), 'order_item_id', '_product_id', 'order_item_id', 'ID');

        return $relation;
    }

    /**
     * The products of a grouped product (meta _children), in stored order.
     * Empty for other product types. One query.
     *
     * @return Collection<int, static>
     */
    public function groupedProducts(): Collection
    {
        if ($this->getTypeAttribute() !== 'grouped') {
            return new Collection;
        }

        return $this->productsIn(self::idList($this->getMeta('_children')));
    }

    /**
     * The product type slug ("simple", "variable", "grouped", "external"...),
     * or null when the product has none. Wins over the "type" alias for
     * reads; post_type is still readable directly.
     */
    public function getTypeAttribute(): ?string
    {
        $types = $this->getRelationValue('productTypes');

        if (! $types instanceof Collection) {
            return null;
        }

        foreach ($types as $type) {
            $term = $type instanceof Taxonomy ? $type->getRelationValue('term') : null;

            if ($term instanceof Term) {
                return (string) $term->getAttribute('slug');
            }
        }

        return null;
    }

    /**
     * Writing $product->type sets the post_type column, as on any post. The
     * product type is a term: don't write it here.
     *
     * @param  mixed  $value
     */
    public function setTypeAttribute($value): void
    {
        $this->setAttribute('post_type', $value);
    }

    /**
     * Whether the product is on sale now, by the rule in
     * onSaleByOwnPrices(). A product without a numeric regular price (a
     * variable product's parent stores none) is on sale when it is a
     * variable product and any of its published variations is; the
     * variations come from the loaded relation, else one lazy load
     * (variations with their meta). So a product with a regular price
     * reads only its meta, and lists of them serialize without lazy loads.
     */
    public function getOnSaleAttribute(): bool
    {
        if ($this->onSaleByOwnPrices()) {
            return true;
        }

        if (is_numeric($this->scalarMeta('_regular_price')) || $this->getTypeAttribute() !== 'variable') {
            return false;
        }

        if (! $this->relationLoaded('variations')) {
            if (! $this->exists) {
                return false;
            }

            if ($this->preventsLazyLoading) {
                $this->handleLazyLoadingViolation('variations');
            }

            $this->load('variations.meta');
        }

        $variations = $this->getRelation('variations');

        if (! $variations instanceof Collection) {
            return false;
        }

        foreach ($variations as $variation) {
            if ($variation instanceof ProductVariation
                && $variation->getAttribute('post_status') === 'publish'
                && $variation->on_sale) {
                return true;
            }
        }

        return false;
    }

    /**
     * The product's attributes (meta _product_attributes), in stored order,
     * keyed as Corcel keys them: a global attribute by its name without
     * "pa_" ("color"), a custom attribute by its stored name ("Size"). When
     * a custom attribute has a global one's key, the global one wins.
     *
     * Every entry is a ProductAttribute with terms, options, position,
     * is_visible, is_variation and is_taxonomy:
     * - a global attribute is its definition row, with the product's terms
     *   (options are their slugs);
     * - a global attribute whose definition row was deleted is an unsaved
     *   instance with the product's terms; its name is its slug;
     * - a custom attribute is an unsaved instance with no terms; its name
     *   is the stored name and its options are the stored "|"-separated
     *   values.
     *
     * The definitions are read with one query per read, only when the
     * product has global attributes; the terms come from the product's
     * taxonomies relation.
     *
     * @return BaseCollection<string, ProductAttribute>
     */
    public function getAttributesAttribute(): BaseCollection
    {
        $stored = $this->getMeta('_product_attributes');

        if (! is_array($stored)) {
            return new BaseCollection;
        }

        $rows = [];

        foreach ($stored as $key => $row) {
            if (is_array($row) && (string) $key !== '') {
                $rows[(string) $key] = $row;
            }
        }

        $taxonomies = array_keys(array_filter(
            $rows,
            static fn (array $row, int|string $key): bool => self::flag($row['is_taxonomy'] ?? null)
                && str_starts_with((string) $key, ProductAttribute::TAXONOMY_PREFIX)
                && strlen((string) $key) > strlen(ProductAttribute::TAXONOMY_PREFIX),
            ARRAY_FILTER_USE_BOTH
        ));
        $definitions = $this->attributeDefinitions($taxonomies);
        $terms = $taxonomies === [] ? [] : $this->termsByTaxonomy();
        $attributes = [];
        $globalKeys = [];

        foreach ($rows as $key => $row) {
            // An attribute named "42" comes back from unserialize() keyed by the integer 42.
            $key = (string) $key;
            $isTaxonomy = in_array($key, $taxonomies, true);

            if ($isTaxonomy) {
                $name = substr($key, strlen(ProductAttribute::TAXONOMY_PREFIX));
                $definition = $definitions[$key] ?? null;
                $attribute = $definition !== null
                    ? $definition->newFromBuilder($definition->getAttributes())
                    : $this->unsavedAttribute($name, $name);
                $attribute->setTerms(new BaseCollection($terms[$key] ?? []));
                $globalKeys[$name] = true;
            } else {
                $name = is_scalar($row['name'] ?? null) && (string) $row['name'] !== '' ? (string) $row['name'] : $key;

                if (isset($globalKeys[$name])) {
                    continue;
                }

                $attribute = $this->unsavedAttribute($key, $name);
                $attribute->setCustomOptions(self::customOptions($row['value'] ?? null));
            }

            $attribute->setProductSettings(
                is_numeric($row['position'] ?? null) ? (int) $row['position'] : 0,
                self::flag($row['is_visible'] ?? null),
                self::flag($row['is_variation'] ?? null)
            );
            $attributes[$name] = $attribute;
        }

        return new BaseCollection($attributes);
    }

    /**
     * The cross-sell products (meta _crosssell_ids), in stored order.
     *
     * @return Collection<int, static>
     */
    public function getCrosssellsAttribute(): Collection
    {
        return $this->productsIn(self::idList($this->getMeta('_crosssell_ids')));
    }

    /**
     * The up-sell products (meta _upsell_ids), in stored order.
     *
     * @return Collection<int, static>
     */
    public function getUpsellsAttribute(): Collection
    {
        return $this->productsIn(self::idList($this->getMeta('_upsell_ids')));
    }

    /**
     * The featured image (if any), then the gallery images (meta
     * _product_image_gallery) in stored order. Images that no longer exist
     * are left out. One query.
     *
     * @return Collection<int, Attachment>
     */
    public function getGalleryAttribute(): Collection
    {
        $gallery = $this->getMeta('_product_image_gallery');
        $ids = array_merge(
            self::idList([$this->getMeta('_thumbnail_id')]),
            self::idList(is_string($gallery) ? explode(',', $gallery) : null)
        );

        if ($ids === []) {
            return new Collection;
        }

        $found = $this->newRelatedInstance(Attachment::class)->newQuery()
            ->whereIn('ID', array_values(array_unique($ids)))
            ->get()
            ->keyBy(static fn (Attachment $attachment): int => (int) $attachment->getKey());

        return new Collection(array_values(array_filter(array_map(
            static fn (int $id): ?Attachment => $found->get($id),
            $ids
        ))));
    }

    /** The external product's link (meta _product_url). */
    public function getProductUrlAttribute(): ?string
    {
        $url = $this->getMeta('_product_url');

        return is_scalar($url) ? (string) $url : null;
    }

    /** The external product's button label (meta _button_text). */
    public function getButtonTextAttribute(): ?string
    {
        $text = $this->getMeta('_button_text');

        return is_scalar($text) ? (string) $text : null;
    }

    /**
     * An attribute that has no definition row, on this product's database.
     */
    private function unsavedAttribute(string $slug, string $label): ProductAttribute
    {
        $attribute = $this->newRelatedInstance(ProductAttribute::class);
        $attribute->setRawAttributes(['attribute_name' => $slug, 'attribute_label' => $label], true);
        $attribute->markReadOnly();

        return $attribute;
    }

    /**
     * The products with these IDs, in the given order; missing ones are
     * left out. One query, on this product's database.
     *
     * @param  list<int>  $ids
     * @return Collection<int, static>
     */
    private function productsIn(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $found = $this->newRelatedInstance(static::class)->newQuery()
            ->whereIn('ID', array_values(array_unique($ids)))
            ->get()
            ->keyBy(static fn (Product $product): int => (int) $product->getKey());

        return new Collection(array_values(array_filter(array_map(
            static fn (int $id): ?Product => $found->get($id),
            $ids
        ))));
    }

    /**
     * The definitions of the given "pa_" taxonomies, keyed by taxonomy.
     *
     * @param  list<string>  $taxonomies
     * @return array<string, ProductAttribute>
     */
    private function attributeDefinitions(array $taxonomies): array
    {
        $names = [];

        foreach ($taxonomies as $taxonomy) {
            if (str_starts_with($taxonomy, ProductAttribute::TAXONOMY_PREFIX)) {
                $names[] = substr($taxonomy, strlen(ProductAttribute::TAXONOMY_PREFIX));
            }
        }

        if ($names === []) {
            return [];
        }

        $definitions = [];
        $rows = $this->newRelatedInstance(ProductAttribute::class)->newQuery()
            ->whereIn('attribute_name', $names)
            ->get();

        foreach ($rows as $row) {
            $definitions[ProductAttribute::TAXONOMY_PREFIX.(string) $row->getAttribute('attribute_name')] ??= $row;
        }

        return $definitions;
    }

    /**
     * The product's terms by taxonomy, by term_order then term_taxonomy_id.
     *
     * @return array<string, list<Term>>
     */
    private function termsByTaxonomy(): array
    {
        $taxonomies = $this->getRelationValue('taxonomies');

        if (! $taxonomies instanceof Collection) {
            return [];
        }

        $sorted = $taxonomies->sortBy(static function (mixed $taxonomy): array {
            $pivot = $taxonomy instanceof Taxonomy && $taxonomy->relationLoaded('pivot') ? $taxonomy->getRelation('pivot') : null;

            return [
                $pivot instanceof Pivot ? (int) $pivot->getAttribute('term_order') : 0,
                $taxonomy instanceof Taxonomy ? (int) $taxonomy->getKey() : 0,
            ];
        });
        $terms = [];

        foreach ($sorted as $taxonomy) {
            $term = $taxonomy instanceof Taxonomy ? $taxonomy->getRelationValue('term') : null;

            if ($term instanceof Term) {
                $terms[(string) $taxonomy->getAttribute('taxonomy')][] = $term;
            }
        }

        return $terms;
    }

    /**
     * A custom attribute's options: its value split on "|", trimmed, with
     * empty entries left out.
     *
     * @return list<string>
     */
    private static function customOptions(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode('|', $value)),
            static fn (string $option): bool => $option !== ''
        ));
    }

    /**
     * Positive integer IDs from a stored list; anything else is skipped.
     *
     * @return list<int>
     */
    private static function idList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (is_string($id)) {
                $id = trim($id);
            }

            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * A stored 1/0 flag.
     */
    private static function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }
}
