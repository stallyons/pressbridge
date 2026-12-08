<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

/**
 * A post subclass that declares its own casts.
 */
class CastedPost extends Post
{
    /** @var array<string, string> */
    protected $casts = ['menu_order' => 'int'];
}
