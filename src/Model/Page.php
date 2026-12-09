<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

/**
 * A WordPress page (post type "page").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class Page extends Post
{
    /** @var string|null */
    protected $postType = 'page';
}
