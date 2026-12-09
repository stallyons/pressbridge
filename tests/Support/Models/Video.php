<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

class Video extends Post
{
    /** @var string|null */
    protected $postType = 'video';
}
