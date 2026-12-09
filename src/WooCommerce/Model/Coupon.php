<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Support\Money;

/**
 * A WooCommerce coupon (post type "shop_coupon"). The code is the post
 * title; the other fields are read from its meta.
 *
 * Coupons are not added to the post-type registry, so Post queries still
 * load coupon rows as Post. Register the class to change that:
 * Post::registerPostType('shop_coupon', Coupon::class).
 *
 * @property-read string|null $code
 * @property-read string|null $amount The amount (or percentage) with the site's price decimals.
 * @property-read string|null $discount_type "percent", "fixed_cart" or "fixed_product".
 * @property-read int $usage_count
 * @property-read int|null $usage_limit Null when the coupon has no limit.
 * @property-read Carbon|null $expiry_date In UTC; null when the coupon never expires.
 * @property-read bool $individual_use
 * @property-read bool $free_shipping
 *
 * @method static PostBuilder<static> code(string $code)
 */
class Coupon extends Post
{
    /** 9999-12-31 23:59:59 UTC, the last second a date can hold. */
    private const MAX_TIMESTAMP = 253402300799;

    /** @var string|null */
    protected $postType = 'shop_coupon';

    /**
     * Coupons with this code, whatever its case.
     *
     * @param  Builder<static>  $query
     */
    public function scopeCode(Builder $query, string $code): void
    {
        /** @var literal-string&non-falsy-string $column */
        $column = 'LOWER('.$query->getQuery()->getGrammar()->wrap($this->qualifyColumn('post_title')).')';

        $query->where(new Expression($column), '=', mb_strtolower($code));
    }

    /**
     * The code customers type, as stored in post_title, or null when empty.
     */
    public function getCodeAttribute(): ?string
    {
        $title = $this->getAttributeFromArray('post_title');

        return is_string($title) && $title !== '' ? $title : null;
    }

    /**
     * The discount (meta coupon_amount) as a decimal string rounded to the
     * store's price decimals: a fixed amount or a percentage, depending on
     * discount_type. Null when missing or not a number.
     */
    public function getAmountAttribute(): ?string
    {
        $amount = $this->getRawMeta('coupon_amount');

        return $amount === null ? null : Money::format($amount, OrderStorage::for($this)->priceDecimals());
    }

    /**
     * "percent", "fixed_cart" or "fixed_product" as stored, or null when
     * empty.
     */
    public function getDiscountTypeAttribute(): ?string
    {
        $type = $this->getRawMeta('discount_type');

        return is_string($type) && $type !== '' ? $type : null;
    }

    /**
     * How many times the coupon was used; 0 when not recorded.
     */
    public function getUsageCountAttribute(): int
    {
        return $this->wholeNumberMeta('usage_count') ?? 0;
    }

    /**
     * How many times the coupon may be used, or null for no limit (no
     * value, 0 or empty).
     */
    public function getUsageLimitAttribute(): ?int
    {
        $limit = $this->wholeNumberMeta('usage_limit');

        return $limit === null || $limit === 0 ? null : $limit;
    }

    /**
     * When the coupon expires (meta date_expires, a Unix timestamp), in
     * UTC; null when it never does.
     */
    public function getExpiryDateAttribute(): ?Carbon
    {
        $seconds = $this->wholeNumberMeta('date_expires');

        if ($seconds === null || $seconds === 0 || $seconds > self::MAX_TIMESTAMP) {
            return null;
        }

        return Carbon::createFromTimestamp($seconds, 'UTC');
    }

    /**
     * Whether the coupon cannot be combined with other coupons
     * (individual_use is "yes").
     */
    public function getIndividualUseAttribute(): bool
    {
        return $this->getRawMeta('individual_use') === 'yes';
    }

    /**
     * Whether the coupon grants free shipping (free_shipping is "yes").
     */
    public function getFreeShippingAttribute(): bool
    {
        return $this->getRawMeta('free_shipping') === 'yes';
    }

    /**
     * A whole number from meta, or null when it is missing, empty, not a
     * whole number or too large.
     */
    private function wholeNumberMeta(string $key): ?int
    {
        $value = $this->getRawMeta($key);

        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        $value = is_string($value) ? trim($value) : '';

        if ($value === '' || ! ctype_digit($value) || strlen(ltrim($value, '0')) > 18) {
            return null;
        }

        return (int) $value;
    }
}
