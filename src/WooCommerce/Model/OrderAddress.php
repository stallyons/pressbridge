<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\WooCommerce\Storage\HposStore;

/**
 * A row of the order addresses table of WooCommerce's order tables: an
 * order's billing or shipping address (address_type). Read through
 * Order's billing_address and shipping_address.
 *
 * @internal
 *
 * @property int $order_id
 * @property string|null $address_type
 */
final class OrderAddress extends Model
{
    protected $table = HposStore::ADDRESS_TABLE;

    public $timestamps = false;
}
