<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\WooCommerce\Storage\HposStore;

/**
 * The row of WooCommerce's order tables that holds an order's operational
 * data (shipping and discount totals, paid and completed dates), one per
 * order. Read through Order's accessors.
 *
 * @internal
 *
 * @property int $order_id
 */
final class OrderOperationalData extends Model
{
    protected $table = HposStore::OPERATIONAL_TABLE;

    public $timestamps = false;
}
