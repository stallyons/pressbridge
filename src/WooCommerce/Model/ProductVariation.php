<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\WooCommerce\Model\Concerns\ProductPricing;
use Stallyons\PressBridge\WooCommerce\Model\Meta\ItemMeta;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;

/**
 * A variation of a variable WooCommerce product (post type
 * "product_variation"). Its parent product is post_parent; its price,
 * stock and on-sale state are its own.
 *
 * @property-read string $type Always "variation"; writing type still writes post_type.
 * @property-read array<string, string> $variation_attributes
 * @property-read Product|null $product
 * @property-read Collection<int, Item> $items
 */
class ProductVariation extends Post
{
    use ProductPricing;

    /** The meta key prefix of a variation's attribute values. */
    private const ATTRIBUTE_PREFIX = 'attribute_';

    /** @var string|null */
    protected $postType = 'product_variation';

    /**
     * The fields toArray() adds (Product's list; it replaces Post's).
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
     * The variable product this variation belongs to (post_parent), or null
     * when the parent is missing or not a product.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'post_parent');
    }

    /**
     * The order items that sold this variation (item meta _variation_id), by
     * item ID. Works with with(), has(), doesntHave(), whereHas() and
     * withCount().
     *
     * @return HasManyByMeta<Item, $this>
     */
    public function items(): HasManyByMeta
    {
        $item = $this->newRelatedInstance(Item::class);

        /** @var HasManyByMeta<Item, $this> $relation */
        $relation = new HasManyByMeta($item->newQuery()->orderBy($item->qualifyColumn('order_item_id')), $this, (new ItemMeta)->getTable(), 'order_item_id', '_variation_id', 'order_item_id', 'ID');

        return $relation;
    }

    /**
     * Always "variation", as WooCommerce names the type of a variation.
     * Wins over the "type" alias for reads; post_type is still readable directly.
     */
    public function getTypeAttribute(): string
    {
        return 'variation';
    }

    /**
     * Writing $variation->type sets the post_type column, as on any post.
     *
     * @param  mixed  $value
     */
    public function setTypeAttribute($value): void
    {
        $this->setAttribute('post_type', $value);
    }

    /**
     * The variation's attribute values (meta attribute_*), keyed by the
     * attribute name without the prefix: ['pa_color' => 'red']. An empty
     * value means "any value". Reads all of the variation's meta.
     *
     * @return array<string, string>
     */
    public function getVariationAttributesAttribute(): array
    {
        $meta = $this->getRelationValue('meta');

        if ($meta instanceof MetaCollection && ! $meta->isComplete()) {
            $meta = $this->resolveMissingMeta();
        }

        if (! $meta instanceof MetaCollection) {
            return [];
        }

        $attributes = [];

        foreach ($meta as $row) {
            $key = $row->getAttribute('meta_key');

            if (! is_string($key) || ! str_starts_with($key, self::ATTRIBUTE_PREFIX)) {
                continue;
            }

            $name = substr($key, strlen(self::ATTRIBUTE_PREFIX));
            $value = $row->value;

            if ($name !== '' && ! array_key_exists($name, $attributes)) {
                $attributes[$name] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $attributes;
    }
}
