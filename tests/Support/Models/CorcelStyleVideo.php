<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

/**
 * A post type class declared the way Corcel's docs show: an untyped $postType.
 */
class CorcelStyleVideo extends Post
{
    protected $postType = 'video';
}
