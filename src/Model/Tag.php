<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

/**
 * A WordPress tag (taxonomy "post_tag").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class Tag extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'post_tag';
}
