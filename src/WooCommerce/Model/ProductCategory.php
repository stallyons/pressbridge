<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Stallyons\PressBridge\Model\Taxonomy;

/**
 * A WooCommerce product category (taxonomy "product_cat").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class ProductCategory extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'product_cat';
}
