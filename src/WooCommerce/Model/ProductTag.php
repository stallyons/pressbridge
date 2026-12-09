<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model;

use Stallyons\PressBridge\Model\Taxonomy;

/**
 * A WooCommerce product tag (taxonomy "product_tag").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class ProductTag extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'product_tag';
}
