<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Meta;

use Stallyons\PressBridge\Model\Meta\Meta;

/**
 * A row of WooCommerce's order item meta table (woocommerce_order_itemmeta).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $meta_id
 * @property int $order_item_id
 */
class ItemMeta extends Meta
{
    protected $table = 'woocommerce_order_itemmeta';

    /** @var list<string> */
    protected $fillable = ['order_item_id', 'meta_key', 'meta_value'];
}
