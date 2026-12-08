<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

/**
 * A WordPress attachment (post type "attachment").
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class Attachment extends Post
{
    protected ?string $postType = 'attachment';
}
