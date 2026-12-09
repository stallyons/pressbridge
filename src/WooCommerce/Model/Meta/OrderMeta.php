<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Meta;

use Stallyons\PressBridge\Model\Meta\Meta;

/**
 * A row of WooCommerce's order meta table (wc_orders_meta), used when the
 * store keeps orders in its own tables.
 *
 * @property int $id
 * @property int|null $order_id
 */
class OrderMeta extends Meta
{
    protected $table = 'wc_orders_meta';

    protected $primaryKey = 'id';
}
