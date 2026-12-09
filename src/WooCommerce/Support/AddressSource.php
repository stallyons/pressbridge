<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

/**
 * Something that holds a billing and a shipping address: an order, or a
 * customer. Address reads each field through it.
 */
interface AddressSource
{
    /**
     * The stored value of one field of an address, or null when there is
     * none.
     *
     * @param  string  $type  "billing" or "shipping"
     * @param  string  $key  A field name, such as "city" or "email".
     */
    public function addressField(string $type, string $key): mixed;
}
