<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Support\Collection;
use LogicException;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Term;

/**
 * A global WooCommerce product attribute: a row of the
 * woocommerce_attribute_taxonomies table. Its terms live in the taxonomy
 * "pa_" + attribute_name.
 *
 * Read through Product::$attributes, it also carries the product's own
 * settings for the attribute: its terms, its options, its position and
 * whether it is visible and used for variations. A product's custom
 * attribute, or a global one whose definition row was deleted, comes as
 * an unsaved instance (exists is false) with the same fields.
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
 * @property-read bool $is_taxonomy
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

    /** Whether this is an entry with no definition row, which can't be saved. */
    private bool $readOnly = false;

    /** Whether the attribute's values are terms of a "pa_" taxonomy. */
    private bool $isTaxonomy = true;

    /**
     * A custom attribute's own options; null: the slugs of the terms.
     *
     * @var list<string>|null
     */
    private ?array $customOptions = null;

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
     * The taxonomy that holds the attribute's terms ("pa_color"), or null
     * for a custom attribute.
     */
    public function taxonomy(): ?string
    {
        return $this->isTaxonomy ? self::TAXONOMY_PREFIX.(string) $this->getAttribute('attribute_name') : null;
    }

    /**
     * Marks this instance as a product's attribute entry with no definition
     * row (a custom attribute, or a global one whose row was deleted).
     *
     * @internal Called by Product when it reads its attributes.
     */
    public function markReadOnly(): void
    {
        $this->readOnly = true;
    }

    /**
     * Saves a definition row. A product's attribute entry with no
     * definition row is read-only.
     *
     * @param  array<string, mixed>  $options
     * @return bool
     *
     * @throws LogicException for a read-only attribute entry
     */
    public function save(array $options = [])
    {
        if ($this->readOnly) {
            throw new LogicException('This is a read-only attribute entry: it has no row in woocommerce_attribute_taxonomies to save.');
        }

        return parent::save($options);
    }

    /**
     * Makes this instance a custom attribute of a product, with its own
     * options and no terms.
     *
     * @internal Called by Product when it reads its attributes.
     *
     * @param  list<string>  $options
     */
    public function setCustomOptions(array $options): void
    {
        $this->isTaxonomy = false;
        $this->customOptions = $options;
        $this->terms = new Collection;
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
     * The product's values of this attribute: the slugs of its terms, or a
     * custom attribute's own values.
     *
     * @return list<string>
     */
    public function getOptionsAttribute(): array
    {
        if ($this->customOptions !== null) {
            return $this->customOptions;
        }

        $options = [];

        foreach ($this->terms as $term) {
            $options[] = (string) $term->getAttribute('slug');
        }

        return $options;
    }

    /**
     * The attribute's place in the product's attribute list, as stored
     * (lower comes first).
     */
    public function getPositionAttribute(): int
    {
        return $this->productSettings['position'];
    }

    /**
     * Whether the attribute is marked "Visible on the product page".
     */
    public function getIsVisibleAttribute(): bool
    {
        return $this->productSettings['visible'];
    }

    /**
     * Whether the product's variations are made from this attribute.
     */
    public function getIsVariationAttribute(): bool
    {
        return $this->productSettings['variation'];
    }

    /**
     * Whether this is a global attribute (pa_* terms) rather than one typed
     * into the product.
     */
    public function getIsTaxonomyAttribute(): bool
    {
        return $this->isTaxonomy;
    }
}
