<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Model\Post;

class PostWithSiteThreeRelation extends Post
{
    /**
     * @return HasMany<SiteThreePost, $this>
     */
    public function siteThree(): HasMany
    {
        return $this->hasMany(SiteThreePost::class, 'post_parent');
    }
}
