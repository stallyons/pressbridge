<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use LogicException;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\WooCommerce\Model\Builder\OrderBuilder;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStore;
use Stallyons\PressBridge\WooCommerce\Support\Address;
use Stallyons\PressBridge\WooCommerce\Support\AddressSource;
use Stallyons\PressBridge\WooCommerce\Support\BillingAddress;
use Stallyons\PressBridge\WooCommerce\Support\Money;
use Stallyons\PressBridge\WooCommerce\Support\Payment;
use Stallyons\PressBridge\WooCommerce\Support\ShippingAddress;

/**
 * A WooCommerce order, read from the store's own order tables or from
 * "shop_order" posts, whichever the site uses (see OrderStorage). The
 * accessors, scopes and relations are the same on both.
 *
 * Unlike Corcel's Order, this is not a Post: on stores that keep orders in
 * their own tables there is no post to extend. Fields other than the
 * accessors below are read with getMeta().
 *
 * - Amounts are decimal strings with the site's price decimals ("57.00"),
 *   rounded half away from zero; null when missing or not a number.
 * - Dates are Carbon instances in UTC; null when missing or zero.
 * - Refunds and placeholder rows are never returned.
 * - Addresses come from the order's address rows, or from its
 *   "_billing_x" / "_shipping_x" meta on posts; a missing or empty field
 *   is null.
 *
 * withDetails() loads everything the accessors and toArray() read. Items
 * are not part of it: load them with with('items') when needed.
 *
 * Filter by customer with Order::query()->customer($userId) (or
 * Order::where(...)->customer($userId)); read an order's customer with
 * $order->customer. A static Order::customer($userId) does not reach the
 * filter: customer() is the relation method, and PHP refuses to call it
 * statically ("non-static method").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string $storage "hpos" or "posts"
 * @property-read string $status The status without its "wc-" prefix ("completed").
 * @property-read string|null $currency
 * @property-read string|null $total
 * @property-read string|null $tax
 * @property-read string|null $shipping
 * @property-read string|null $shipping_tax
 * @property-read string|null $discount_total
 * @property-read int|null $customer_id Null for a guest order.
 * @property-read string|null $billing_email
 * @property-read int|null $parent_id Null when the order has no parent.
 * @property-read string|null $customer_note
 * @property-read Carbon|null $date_created
 * @property-read Carbon|null $date_paid
 * @property-read Carbon|null $date_completed
 * @property-read Payment $payment
 * @property-read Customer|null $customer
 * @property-read BillingAddress $billing_address
 * @property-read ShippingAddress $shipping_address
 * @property-read Collection<int, Item> $items
 * @property-read Collection<int, Item> $lineItems
 * @property-read Collection<int, Item> $shippingItems
 * @property-read Collection<int, Item> $feeItems
 * @property-read Collection<int, Item> $coupons The coupon items: code in name, amount in discount.
 * @property-read Collection<int, Item> $couponItems The same as $coupons.
 *
 * @method static OrderBuilder<static> query()
 * @method static OrderBuilder<static> status(string|array<array-key, string|int> $status)
 * @method static OrderBuilder<static> cancelled()
 * @method static OrderBuilder<static> completed()
 * @method static OrderBuilder<static> failed()
 * @method static OrderBuilder<static> onHold()
 * @method static OrderBuilder<static> pending()
 * @method static OrderBuilder<static> processing()
 * @method static OrderBuilder<static> refunded()
 * @method static OrderBuilder<static> withDetails()
 */
class Order extends Model implements AddressSource
{
    use MetaFields {
        getRelationValue as private metaRelationValue;
    }

    /** 9999-12-31 23:59:59 UTC, the last second a date can hold. */
    private const MAX_TIMESTAMP = 253402300799;

    public $timestamps = false;

    /**
     * The fields toArray() adds (Corcel's list).
     *
     * @var list<string>
     */
    protected $appends = [
        'currency',
        'total',
        'shipping',
        'tax',
        'shipping_tax',
        'status',
        'date_completed',
        'date_paid',
        'payment',
        'billing_address',
        'shipping_address',
    ];

    /** @var list<string> */
    protected $hidden = ['operationalData', 'addresses'];

    /** The order storage of this order's site, once worked out. Never serialized. */
    private ?OrderStore $store = null;

    protected static function booted(): void
    {
        // Only orders: never refunds or placeholder rows.
        static::addGlobalScope('order_type', static function (EloquentBuilder $query): void {
            $query->getModel()->orderStore()->typeConstraint($query);
        });
    }

    /**
     * Where this order's site keeps its orders. Worked out on first use from
     * the order's connection and table prefix, then kept on the instance
     * and shared with the orders it loads.
     *
     * @internal
     */
    public function orderStore(): OrderStore
    {
        if ($this->store === null) {
            // A plain model of the same site reads the options, so working
            // out the store never needs this model's own table.
            $context = new Option;
            $context->setConnection($this->getConnectionName());
            $context->setTablePrefix($this->tablePrefix);
            $this->store = OrderStorage::for($context);
        }

        return $this->store;
    }

    /**
     * @return string
     */
    public function getTable()
    {
        return $this->orderStore()->table();
    }

    /**
     * @return string
     */
    public function getKeyName()
    {
        return $this->orderStore()->keyName();
    }

    /**
     * @param  \UnitEnum|string|null  $name
     * @return $this
     */
    public function setConnection($name)
    {
        parent::setConnection($name);
        $this->store = null;

        return $this;
    }

    /**
     * @return $this
     */
    public function setTablePrefix(?string $prefix): static
    {
        parent::setTablePrefix($prefix);
        $this->store = null;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $exists
     * @return static
     */
    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->store = $this->store;

        return $model;
    }

    /**
     * Orders loaded by a query share the query's store.
     *
     * @param  array<string, mixed>  $attributes
     * @param  \UnitEnum|string|null  $connection
     * @return static
     */
    public function newFromBuilder($attributes = [], $connection = null)
    {
        $model = parent::newFromBuilder($attributes, $connection);
        $model->store = $this->store;

        return $model;
    }

    /**
     * The store is worked out again after unserializing.
     *
     * @return array<int, string>
     */
    public function __sleep()
    {
        return array_values(array_diff(parent::__sleep(), ['store']));
    }

    /**
     * @param  QueryBuilder  $query
     * @return OrderBuilder<static>
     */
    public function newEloquentBuilder($query)
    {
        /** @var OrderBuilder<static> $builder */
        $builder = new OrderBuilder($query);

        return $builder;
    }

    /**
     * The customer who placed the order (null for a guest order).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'ID');
    }

    /**
     * The order's row of operational data, where the store keeps orders in
     * its own tables. Loaded by withDetails().
     *
     * @internal
     *
     * @return HasOne<OrderOperationalData, $this>
     */
    public function operationalData(): HasOne
    {
        return $this->hasOne(OrderOperationalData::class, 'order_id', $this->getKeyName());
    }

    /**
     * The order's address rows, where the store keeps orders in its own
     * tables (one per address type). Loaded by withDetails() there.
     *
     * @internal
     *
     * @return HasMany<OrderAddress, $this>
     *
     * @throws LogicException where the store keeps orders as posts, which
     *                        have no address rows
     */
    public function addresses(): HasMany
    {
        if ($this->orderStore()->name() !== OrderStorage::HPOS) {
            throw new LogicException('Address rows exist only on HPOS stores; use billing_address / shipping_address.');
        }

        return $this->hasMany(OrderAddress::class, 'order_id', $this->getKeyName());
    }

    /**
     * Every item of the order (product lines, shipping, fees, coupons...),
     * in the order they were added.
     *
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        $relation = $this->hasMany(Item::class, 'order_id', $this->getKeyName());
        $relation->orderBy($relation->getRelated()->qualifyColumn('order_item_id'));

        return $relation;
    }

    /**
     * The product lines ("line_item" items).
     *
     * @return HasMany<Item, $this>
     */
    public function lineItems(): HasMany
    {
        return $this->itemsOfType('line_item');
    }

    /**
     * The shipping lines ("shipping" items).
     *
     * @return HasMany<Item, $this>
     */
    public function shippingItems(): HasMany
    {
        return $this->itemsOfType('shipping');
    }

    /**
     * The fees ("fee" items).
     *
     * @return HasMany<Item, $this>
     */
    public function feeItems(): HasMany
    {
        return $this->itemsOfType('fee');
    }

    /**
     * The coupons applied to the order ("coupon" items): the code is the
     * item's name, the amount it took off its discount.
     *
     * @return HasMany<Item, $this>
     */
    public function coupons(): HasMany
    {
        return $this->itemsOfType('coupon');
    }

    /**
     * The same as coupons(), named like the other typed item relations.
     *
     * @return HasMany<Item, $this>
     */
    public function couponItems(): HasMany
    {
        return $this->coupons();
    }

    /**
     * A guest order's customer is null without a query.
     *
     * @param  string  $key
     * @return mixed
     */
    public function getRelationValue($key)
    {
        if ($key === 'customer' && ! $this->relationLoaded('customer') && $this->getCustomerIdAttribute() === null) {
            return null;
        }

        return $this->metaRelationValue($key);
    }

    /**
     * Where this order was read from: "hpos" (WooCommerce's order tables)
     * or "posts" (shop_order posts).
     */
    public function getStorageAttribute(): string
    {
        return $this->orderStore()->name();
    }

    /**
     * The status without its "wc-" prefix ("completed", "on-hold").
     */
    public function getStatusAttribute(): string
    {
        $status = $this->fieldText('status') ?? '';

        return str_starts_with($status, 'wc-') ? substr($status, 3) : $status;
    }

    /**
     * The order's currency code, such as "USD", or null when empty.
     */
    public function getCurrencyAttribute(): ?string
    {
        return $this->fieldText('currency');
    }

    /**
     * What the customer paid, taxes and shipping included, as a decimal string
     * rounded to the store's price decimals, or null when missing or not a
     * number. Formatted the same way on both storages.
     */
    public function getTotalAttribute(): ?string
    {
        return $this->amount('total');
    }

    /**
     * The tax on the order's items (cart tax), without the tax on
     * shipping: the _order_tax meta on posts storage, the tax_amount column
     * of wc_orders on HPOS, which hold the same amount. The tax on shipping
     * is shipping_tax; together they make the order's total tax. A decimal
     * string rounded to the store's price decimals, or null when missing or
     * not a number.
     */
    public function getTaxAttribute(): ?string
    {
        return $this->amount('tax');
    }

    /**
     * The shipping cost, without tax, as a decimal string
     * rounded to the store's price decimals, or null when missing or not a
     * number. Formatted the same way on both storages.
     */
    public function getShippingAttribute(): ?string
    {
        return $this->amount('shipping');
    }

    /**
     * The tax on shipping, as a decimal string rounded to the store's price
     * decimals, or null when missing or not a number. Formatted the same
     * way on both storages.
     */
    public function getShippingTaxAttribute(): ?string
    {
        return $this->amount('shipping_tax');
    }

    /**
     * The coupon discount, without tax, as a decimal string
     * rounded to the store's price decimals, or null when missing or not a
     * number. Formatted the same way on both storages.
     */
    public function getDiscountTotalAttribute(): ?string
    {
        return $this->amount('discount_total');
    }

    /**
     * The customer's user ID, or null for a guest order.
     */
    public function getCustomerIdAttribute(): ?int
    {
        return self::id($this->field('customer_id'));
    }

    /**
     * The billing email address, or null when empty.
     */
    public function getBillingEmailAttribute(): ?string
    {
        return $this->fieldText('billing_email');
    }

    /**
     * The parent order's ID, or null.
     */
    public function getParentIdAttribute(): ?int
    {
        return self::id($this->field('parent_id'));
    }

    /**
     * The note the customer left at checkout, or null when empty.
     */
    public function getCustomerNoteAttribute(): ?string
    {
        return $this->fieldText('customer_note');
    }

    /**
     * When the order was created, in UTC, or null when the stored date is
     * zero or malformed.
     */
    public function getDateCreatedAttribute(): ?Carbon
    {
        return $this->date('date_created');
    }

    /**
     * When the order was paid, in UTC, or null when it was not (or the date
     * is unreadable).
     */
    public function getDatePaidAttribute(): ?Carbon
    {
        return $this->date('date_paid');
    }

    /**
     * When the order was completed, in UTC, or null when it was not (or the
     * date is unreadable).
     */
    public function getDateCompletedAttribute(): ?Carbon
    {
        return $this->date('date_completed');
    }

    /**
     * The payment method, its title and the transaction ID.
     */
    public function getPaymentAttribute(): Payment
    {
        return new Payment($this);
    }

    /**
     * The order's billing address, from either storage.
     */
    public function getBillingAddressAttribute(): BillingAddress
    {
        return new BillingAddress($this);
    }

    /**
     * The order's shipping address, from either storage.
     */
    public function getShippingAddressAttribute(): ShippingAddress
    {
        return new ShippingAddress($this);
    }

    /**
     * An address field: from the order's address row of that type where
     * the store keeps orders in its own tables, else from its
     * "_billing_x" / "_shipping_x" meta.
     *
     * @internal
     */
    public function addressField(string $type, string $key): mixed
    {
        if ($this->orderStore()->name() !== OrderStorage::HPOS) {
            return $this->getRawMeta('_'.$type.'_'.$key);
        }

        $rows = $this->getRelationValue('addresses');

        if (! $rows instanceof Collection) {
            return null;
        }

        foreach ($rows as $row) {
            if ($row instanceof OrderAddress && $row->getAttribute('address_type') === $type) {
                return $row->getAttribute($key);
            }
        }

        return null;
    }

    /**
     * A field's value as text, or null when it is missing or empty.
     *
     * @internal
     */
    public function fieldText(string $field): ?string
    {
        $value = $this->field($field);

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = (string) $value;

        return $value === '' ? null : $value;
    }

    /**
     * @return class-string<Meta>
     */
    protected function metaClass(): string
    {
        return $this->orderStore()->metaModel();
    }

    protected function metaForeignKey(): string
    {
        return $this->orderStore()->metaForeignKey();
    }

    /**
     * @return HasMany<Item, $this>
     */
    private function itemsOfType(string $type): HasMany
    {
        $relation = $this->items();
        $relation->where($relation->getRelated()->qualifyColumn('order_item_type'), $type);

        return $relation;
    }

    /**
     * A field's stored value, wherever the store keeps it.
     */
    private function field(string $name): mixed
    {
        $location = $this->orderStore()->field($name);

        if ($location->isColumn()) {
            return $this->getAttributeFromArray($location->name());
        }

        if ($location->isSideColumn()) {
            $row = $this->getRelationValue('operationalData');

            return $row instanceof OrderOperationalData ? $row->getAttribute($location->name()) : null;
        }

        return $this->getRawMeta($location->name());
    }

    private function amount(string $field): ?string
    {
        return Money::format($this->field($field), $this->orderStore()->priceDecimals());
    }

    /**
     * A date field in UTC. Columns hold UTC; a meta date holds a Unix
     * timestamp, or else (older orders) a site-time string under its
     * fallback key. A timestamp that is not positive or lies after the
     * year 9999 falls back to that string key too, and otherwise gives
     * null.
     */
    private function date(string $name): ?Carbon
    {
        $store = $this->orderStore();
        $location = $store->field($name);
        $utc = new DateTimeZone('UTC');

        if (! $location->isMeta()) {
            return self::parseDate($this->field($name), $utc);
        }

        $timestamp = $this->getRawMeta($location->name());

        if (is_int($timestamp) || is_string($timestamp)) {
            $timestamp = trim((string) $timestamp);

            // A positive timestamp up to the end of the year 9999; anything
            // larger is not a date (and would overflow or not parse).
            if ($timestamp !== '' && ctype_digit($timestamp) && strlen(ltrim($timestamp, '0')) <= 12) {
                $seconds = (int) $timestamp;

                if ($seconds > 0 && $seconds <= self::MAX_TIMESTAMP) {
                    return Carbon::createFromTimestamp($seconds, $utc);
                }
            }
        }

        $fallback = $location->fallback();

        return $fallback === null ? null : self::parseDate($this->getRawMeta($fallback), $store->timezone());
    }

    /**
     * A "Y-m-d H:i:s" date in the given zone, in UTC; null when missing,
     * zero or not a valid date.
     */
    private static function parseDate(mixed $value, DateTimeZone $zone): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $zone);
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return Carbon::instance($date)->setTimezone('UTC');
    }

    /**
     * A positive ID, or null for 0, empty or anything else.
     */
    private static function id(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            $value = $value !== '' && ctype_digit($value) ? (int) $value : null;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }
}
