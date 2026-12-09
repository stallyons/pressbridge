<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;
use Stallyons\PressBridge\WooCommerce\Support\AddressSource;
use Stallyons\PressBridge\WooCommerce\Support\BillingAddress;
use Stallyons\PressBridge\WooCommerce\Support\ShippingAddress;

/**
 * A WooCommerce customer: a user, with the orders they placed and the
 * addresses kept in their usermeta ("billing_x" / "shipping_x").
 *
 * - orders() reads the orders of the user's site (connection and table
 *   prefix), from wherever that site keeps them. It works with with(),
 *   has(), doesntHave(), whereHas() and withCount(). One query, or one
 *   collection, reads one site's storage: customers loaded together share
 *   their storage.
 * - order_count is the "_order_count" usermeta when it holds a number,
 *   else the orders_count that withCount('orders') loaded, else null. It
 *   never counts the orders itself.
 *
 * As in Corcel, toArray() adds order_count and the two addresses in place
 * of the user's appended fields.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read Collection<int, Order> $orders
 * @property-read int|null $order_count
 * @property-read BillingAddress $billing_address
 * @property-read ShippingAddress $shipping_address
 */
class Customer extends User implements AddressSource
{
    /**
     * The fields toArray() adds (Corcel's list; it replaces User's).
     *
     * @var list<string>
     */
    protected $appends = [
        'order_count',
        'billing_address',
        'shipping_address',
    ];

    /**
     * The orders the customer placed. Refunds and placeholder rows are
     * never included.
     *
     * @return HasMany<Order, $this>|HasManyByMeta<Order, $this>
     */
    public function orders(): HasMany|HasManyByMeta
    {
        // A blank order of this customer's site says where its orders are.
        $order = $this->newRelatedInstance(Order::class);
        $store = $order->orderStore();
        $customer = $store->field('customer_id');

        if ($customer->isColumn()) {
            return $this->newHasMany($order->newQuery(), $this, $order->qualifyColumn($customer->name()), $this->getKeyName());
        }

        $meta = $store->metaModel();

        /** @var HasManyByMeta<Order, $this> $relation */
        $relation = new HasManyByMeta(
            $order->newQuery(),
            $this,
            (new $meta)->getTable(),
            $store->metaForeignKey(),
            $customer->name(),
            $order->getKeyName(),
            $this->getKeyName()
        );

        return $relation;
    }

    /**
     * The number of orders: the "_order_count" usermeta, else a count
     * loaded with withCount('orders'), else null.
     */
    public function getOrderCountAttribute(): ?int
    {
        $count = self::wholeNumber($this->getRawMeta('_order_count'));

        return $count ?? self::wholeNumber($this->getAttributeFromArray('orders_count'));
    }

    /**
     * The customer's saved billing address, read from the billing_* usermeta.
     */
    public function getBillingAddressAttribute(): BillingAddress
    {
        return new BillingAddress($this);
    }

    /**
     * The customer's saved shipping address, read from the shipping_* usermeta.
     */
    public function getShippingAddressAttribute(): ShippingAddress
    {
        return new ShippingAddress($this);
    }

    /**
     * An address field, from the usermeta "billing_x" / "shipping_x".
     *
     * @internal
     */
    public function addressField(string $type, string $key): mixed
    {
        return $this->getRawMeta($type.'_'.$key);
    }

    /**
     * A whole number of zero or more, or null.
     */
    private static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' && ctype_digit($value) && strlen(ltrim($value, '0')) <= 18 ? (int) $value : null;
    }
}
