<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Concerns;

use Stallyons\PressBridge\WooCommerce\Model\Product;

/**
 * Price, stock, shipping and tax accessors shared by products and
 * variations. Each reads one meta key as stored: a string, or null when
 * the key is missing or holds no scalar.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string|null $price
 * @property-read string|null $regular_price
 * @property-read string|null $sale_price
 * @property-read bool $on_sale
 * @property-read string|null $sku
 * @property-read string|null $tax_status
 * @property-read bool $is_taxable
 * @property-read string|null $weight
 * @property-read string|null $length
 * @property-read string|null $width
 * @property-read string|null $height
 * @property-read bool $is_virtual
 * @property-read bool $is_downloadable
 * @property-read string|null $stock
 * @property-read bool $in_stock
 * @property-read string|null $stock_status
 */
trait ProductPricing
{
    /** The price customers pay now (meta _price). */
    public function getPriceAttribute(): ?string
    {
        return $this->scalarMeta('_price');
    }

    /** The price before any sale (meta _regular_price), as stored. */
    public function getRegularPriceAttribute(): ?string
    {
        return $this->scalarMeta('_regular_price');
    }

    /**
     * The stored sale price. WooCommerce keeps it after a scheduled sale
     * ends, so check on_sale before showing it.
     */
    public function getSalePriceAttribute(): ?string
    {
        return $this->scalarMeta('_sale_price');
    }

    /**
     * Whether the item is on sale now: see onSaleByOwnPrices().
     */
    public function getOnSaleAttribute(): bool
    {
        return $this->onSaleByOwnPrices();
    }

    /** The stock-keeping unit (meta _sku), as stored. */
    public function getSkuAttribute(): ?string
    {
        return $this->scalarMeta('_sku');
    }

    /** "taxable", "shipping" or "none", as stored. */
    public function getTaxStatusAttribute(): ?string
    {
        return $this->scalarMeta('_tax_status');
    }

    /** Whether _tax_status is "taxable"; "shipping" and "none" are not. */
    public function getIsTaxableAttribute(): bool
    {
        return $this->scalarMeta('_tax_status') === 'taxable';
    }

    /** The weight (meta _weight) in the store's weight unit, as stored. */
    public function getWeightAttribute(): ?string
    {
        return $this->scalarMeta('_weight');
    }

    /** The length (meta _length) in the store's dimension unit, as stored. */
    public function getLengthAttribute(): ?string
    {
        return $this->scalarMeta('_length');
    }

    /** The width (meta _width) in the store's dimension unit, as stored. */
    public function getWidthAttribute(): ?string
    {
        return $this->scalarMeta('_width');
    }

    /** The height (meta _height) in the store's dimension unit, as stored. */
    public function getHeightAttribute(): ?string
    {
        return $this->scalarMeta('_height');
    }

    /** Whether _virtual is "yes" (nothing to ship). */
    public function getIsVirtualAttribute(): bool
    {
        return $this->scalarMeta('_virtual') === 'yes';
    }

    /** Whether _downloadable is "yes". */
    public function getIsDownloadableAttribute(): bool
    {
        return $this->scalarMeta('_downloadable') === 'yes';
    }

    /** The stock quantity as stored (meta _stock), or null when stock is not managed. */
    public function getStockAttribute(): ?string
    {
        return $this->scalarMeta('_stock');
    }

    /** Whether _stock_status is "instock"; "onbackorder" does not count. */
    public function getInStockAttribute(): bool
    {
        return $this->scalarMeta('_stock_status') === 'instock';
    }

    /** "instock", "outofstock" or "onbackorder", as stored. */
    public function getStockStatusAttribute(): ?string
    {
        return $this->scalarMeta('_stock_status');
    }

    /**
     * The on-sale rule WooCommerce applies to one product or variation, as
     * observed on WooCommerce 3.9.5 and 11.3.1:
     * - _sale_price and _regular_price are both numbers, compared as
     *   numbers, and the sale price is the lower;
     * - _sale_price_dates_from is missing or empty, or now is at or after it;
     * - _sale_price_dates_to is missing or empty, or now is at or before it.
     *
     * The dates are Unix timestamps, compared exactly as stored, so no
     * time zone applies. A date that is not a number means no sale.
     */
    protected function onSaleByOwnPrices(): bool
    {
        $sale = $this->scalarMeta('_sale_price');
        $regular = $this->scalarMeta('_regular_price');

        if (! is_numeric($sale) || ! is_numeric($regular) || (float) $sale >= (float) $regular) {
            return false;
        }

        $from = self::scheduleTime($this->scalarMeta('_sale_price_dates_from'));
        $to = self::scheduleTime($this->scalarMeta('_sale_price_dates_to'));

        if ($from === false || $to === false) {
            return false;
        }

        $now = Product::saleTime();

        return ($from === null || $now >= $from) && ($to === null || $now <= $to);
    }

    /**
     * A stored schedule date: null when unset, false when unreadable.
     */
    private static function scheduleTime(?string $value): int|false|null
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : false;
    }

    /**
     * A meta value as a string, or null when missing or not a scalar.
     */
    private function scalarMeta(string $key): ?string
    {
        $value = $this->getMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }
}
