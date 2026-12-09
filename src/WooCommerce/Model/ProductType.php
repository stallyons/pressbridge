<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Stallyons\PressBridge\Model\Taxonomy;

/**
 * A WooCommerce product type, such as simple, variable, grouped or
 * external (taxonomy "product_type").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class ProductType extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'product_type';
}
