<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\WooCommerce\Model\Meta\ItemMeta;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Support\Money;

/**
 * An item of a WooCommerce order (woocommerce_order_items): a product line
 * ("line_item"), a shipping line ("shipping"), a fee ("fee") or a coupon
 * ("coupon"). Stores keep items in the same tables whichever order storage
 * they use. Its meta (woocommerce_order_itemmeta) loads with it.
 *
 * - Amounts are decimal strings with the site's price decimals ("27.00"),
 *   rounded half away from zero; null when missing or not a number. The
 *   decimals come from the options of the item's own site.
 * - quantity and tax_class are the stored strings, as in Corcel.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $order_item_id
 * @property string $order_item_name
 * @property string $order_item_type
 * @property int $order_id
 * @property-read int $id
 * @property-read string $name
 * @property-read string $type
 * @property-read int|null $product_id Null when the item has no product ("0", "" or no value).
 * @property-read int|null $variation_id Null when the item has no variation.
 * @property-read string|null $quantity
 * @property-read string|null $tax_class
 * @property-read string|null $line_subtotal
 * @property-read string|null $line_subtotal_tax
 * @property-read string|null $line_total
 * @property-read string|null $line_tax
 * @property-read string|null $total The line total of a product line or fee, the cost of a shipping line; null for other items.
 * @property-read string|null $discount The discount of a coupon item; null for other items.
 * @property-read Order|null $order
 * @property-read Product|null $product Null when the item has no product or the product was deleted.
 * @property-read ProductVariation|null $variation
 */
class Item extends Model
{
    use Aliases;
    use MetaFields {
        getRelationValue as private metaRelationValue;
    }

    protected $table = 'woocommerce_order_items';

    protected $primaryKey = 'order_item_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $with = ['meta'];

    /**
     * Some drivers return integer columns as strings.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'order_id' => 'integer',
    ];

    /**
     * The fields toArray() adds (Corcel's list).
     *
     * @var list<string>
     */
    protected $appends = [
        'quantity',
        'tax_class',
        'line_subtotal',
        'line_subtotal_tax',
        'line_total',
        'line_tax',
    ];

    /** @var array<string, string> */
    protected static $aliases = [
        'id' => 'order_item_id',
        'name' => 'order_item_name',
        'type' => 'order_item_type',
    ];

    /** @var class-string<ItemMeta> */
    protected string $metaClass = ItemMeta::class;

    protected string $metaForeignKey = 'order_item_id';

    /**
     * The order the item belongs to, in whichever storage the site keeps
     * its orders.
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * The product the item sold (meta _product_id). Null when there is none
     * or it was deleted. Eager-loads with with('product').
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ID');
    }

    /**
     * The variation the item sold (meta _variation_id), or null.
     *
     * @return BelongsTo<ProductVariation, $this>
     */
    public function variation(): BelongsTo
    {
        return $this->belongsTo(ProductVariation::class, 'variation_id', 'ID');
    }

    /**
     * An item with no product (or no variation) gives null without a query,
     * so reading it never counts as lazy loading.
     *
     * @param  string  $key
     * @return mixed
     */
    public function getRelationValue($key)
    {
        if (! $this->relationLoaded($key)
            && (($key === 'product' && $this->getProductIdAttribute() === null)
                || ($key === 'variation' && $this->getVariationIdAttribute() === null))) {
            return null;
        }

        return $this->metaRelationValue($key);
    }

    /**
     * The ordered product's ID (meta _product_id), or null when there is
     * none ("0", empty, or not a product line).
     */
    public function getProductIdAttribute(): ?int
    {
        return $this->idMeta('_product_id');
    }

    /**
     * The ordered variation's ID (meta _variation_id), or null for a simple
     * product or a non-product line.
     */
    public function getVariationIdAttribute(): ?int
    {
        return $this->idMeta('_variation_id');
    }

    /**
     * The quantity (meta _qty) as stored.
     */
    public function getQuantityAttribute(): ?string
    {
        return $this->textMeta('_qty');
    }

    /**
     * The tax class (meta _tax_class) as stored; "" is the standard rate.
     */
    public function getTaxClassAttribute(): ?string
    {
        return $this->textMeta('_tax_class');
    }

    /**
     * The line before discounts, without tax (meta _line_subtotal),
     * rounded to the store's price decimals, or null when missing or not a
     * number.
     */
    public function getLineSubtotalAttribute(): ?string
    {
        return $this->money($this->getRawMeta('_line_subtotal'));
    }

    /**
     * The tax on the line before discounts (meta _line_subtotal_tax),
     * rounded to the store's price decimals, or null when missing or not a
     * number.
     */
    public function getLineSubtotalTaxAttribute(): ?string
    {
        return $this->money($this->getRawMeta('_line_subtotal_tax'));
    }

    /**
     * The line after discounts, without tax (meta _line_total), rounded to
     * the store's price decimals, or null when missing or not a number.
     */
    public function getLineTotalAttribute(): ?string
    {
        return $this->money($this->getRawMeta('_line_total'));
    }

    /**
     * The tax on the line after discounts (meta _line_tax), rounded to the
     * store's price decimals, or null when missing or not a number.
     */
    public function getLineTaxAttribute(): ?string
    {
        return $this->money($this->getRawMeta('_line_tax'));
    }

    /**
     * What the item adds to the order: meta _line_total of a product line or
     * fee, meta cost of a shipping line. Null for other item types.
     */
    public function getTotalAttribute(): ?string
    {
        $key = match ($this->getAttributeFromArray('order_item_type')) {
            'line_item', 'fee' => '_line_total',
            'shipping' => 'cost',
            default => null,
        };

        return $key === null ? null : $this->money($this->getRawMeta($key));
    }

    /**
     * The discount of a coupon item (meta discount_amount). Null for other
     * item types.
     */
    public function getDiscountAttribute(): ?string
    {
        if ($this->getAttributeFromArray('order_item_type') !== 'coupon') {
            return null;
        }

        return $this->money($this->getRawMeta('discount_amount'));
    }

    private function money(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return Money::format($value, OrderStorage::for($this)->priceDecimals());
    }

    /**
     * A meta value as a stored string, or null when it is missing or not
     * scalar.
     */
    private function textMeta(string $key): ?string
    {
        $value = $this->getRawMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * A positive ID from meta, or null ("0", "" or no value).
     */
    private function idMeta(string $key): ?int
    {
        $value = $this->textMeta($key);
        $value = $value === null ? '' : trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
