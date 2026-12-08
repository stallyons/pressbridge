<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

/**
 * A row of the WordPress commentmeta table.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $meta_id
 * @property int $comment_id
 */
class CommentMeta extends Meta
{
    protected $table = 'commentmeta';
}
