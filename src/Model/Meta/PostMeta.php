<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Model\Post;

/**
 * A row of the WordPress postmeta table.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $meta_id
 * @property int $post_id
 */
class PostMeta extends Meta
{
    protected $table = 'postmeta';

    /**
     * The post this meta row belongs to.
     *
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }
}
