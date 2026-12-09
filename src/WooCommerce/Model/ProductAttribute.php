<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Support\Collection;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Term;

/**
 * A global WooCommerce product attribute: a row of the
 * woocommerce_attribute_taxonomies table. Its terms live in the taxonomy
 * "pa_" + attribute_name.
 *
 * Read through Product::$attributes, it also carries the product's own
 * settings for the attribute: its terms and options (the term slugs), its
 * position and whether it is visible and used for variations.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int|string|null $attribute_id
 * @property string|null $attribute_name
 * @property string|null $attribute_label
 * @property string|null $attribute_type
 * @property string|null $attribute_orderby
 * @property bool|null $attribute_public
 * @property int|string|null $id
 * @property string|null $slug
 * @property string|null $name
 * @property string|null $type
 * @property string|null $order_by
 * @property bool|null $public
 * @property-read list<string> $options
 * @property-read int $position
 * @property-read bool $is_visible
 * @property-read bool $is_variation
 */
class ProductAttribute extends Model
{
    use Aliases;

    /** The prefix of a global attribute's taxonomy name. */
    public const TAXONOMY_PREFIX = 'pa_';

    /**
     * The product's terms of this attribute (empty when the attribute was
     * not read through a product).
     *
     * @var Collection<int, Term>
     */
    public Collection $terms;

    /**
     * The product's settings for the attribute.
     *
     * @var array{position: int, visible: bool, variation: bool}
     */
    private array $productSettings = ['position' => 0, 'visible' => false, 'variation' => false];

    /** @var array<string, string> */
    protected static $aliases = [
        'id' => 'attribute_id',
        'slug' => 'attribute_name',
        'name' => 'attribute_label',
        'type' => 'attribute_type',
        'order_by' => 'attribute_orderby',
        'public' => 'attribute_public',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'attribute_public' => 'bool',
    ];

    protected $primaryKey = 'attribute_id';

    protected $table = 'woocommerce_attribute_taxonomies';

    public $timestamps = false;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->terms = new Collection;

        parent::__construct($attributes);
    }

    /**
     * The taxonomy that holds the attribute's terms ("pa_color").
     */
    public function taxonomy(): string
    {
        return self::TAXONOMY_PREFIX.(string) $this->getAttribute('attribute_name');
    }

    /**
     * Sets the product's terms of this attribute.
     *
     * @param  Collection<int, Term>  $terms
     */
    public function setTerms(Collection $terms): void
    {
        $this->terms = $terms;
    }

    /**
     * Sets the product's position, visibility and variation use of the attribute.
     *
     * @internal Called by Product when it reads its attributes.
     */
    public function setProductSettings(int $position, bool $visible, bool $variation): void
    {
        $this->productSettings = ['position' => $position, 'visible' => $visible, 'variation' => $variation];
    }

    /**
     * The slugs of the product's terms of this attribute.
     *
     * @return list<string>
     */
    public function getOptionsAttribute(): array
    {
        $options = [];

        foreach ($this->terms as $term) {
            $options[] = (string) $term->getAttribute('slug');
        }

        return $options;
    }

    public function getPositionAttribute(): int
    {
        return $this->productSettings['position'];
    }

    public function getIsVisibleAttribute(): bool
    {
        return $this->productSettings['visible'];
    }

    public function getIsVariationAttribute(): bool
    {
        return $this->productSettings['variation'];
    }
}
