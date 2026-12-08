<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

class SiteThreePost extends Post
{
    protected ?string $tablePrefix = 'wp_3_';
}
