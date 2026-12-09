<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

/**
 * A WordPress category (taxonomy "category").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class Category extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'category';
}
