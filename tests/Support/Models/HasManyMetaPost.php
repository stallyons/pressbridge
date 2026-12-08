<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;

/**
 * A post whose meta() is overridden with a plain HasMany, as Corcel models do.
 */
class HasManyMetaPost extends Post
{
    /**
     * @return HasMany<PostMeta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany(PostMeta::class, 'post_id');
    }
}
