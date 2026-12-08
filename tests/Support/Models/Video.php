<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

class Video extends Post
{
    protected ?string $postType = 'video';
}
