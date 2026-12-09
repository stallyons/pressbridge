<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

/**
 * A shipping address.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string|null $first_name
 * @property-read string|null $last_name
 * @property-read string|null $company
 * @property-read string|null $address_1
 * @property-read string|null $address_2
 * @property-read string|null $city
 * @property-read string|null $state
 * @property-read string|null $postcode
 * @property-read string|null $country
 */
class ShippingAddress extends Address
{
    /**
     * @param  AddressSource  $source  the order or customer whose shipping_* fields are read
     */
    public function __construct(AddressSource $source)
    {
        parent::__construct($source, self::SHIPPING);
    }
}
