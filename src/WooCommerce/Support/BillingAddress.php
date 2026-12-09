<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

/**
 * A billing address.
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
 * @property-read string|null $email
 * @property-read string|null $phone
 */
class BillingAddress extends Address
{
    /**
     * @param  AddressSource  $source  the order or customer whose billing_* fields are read
     */
    public function __construct(AddressSource $source)
    {
        parent::__construct($source, self::BILLING);
    }
}
