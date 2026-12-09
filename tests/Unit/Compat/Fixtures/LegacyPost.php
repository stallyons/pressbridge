<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat\Fixtures;

use Corcel\Model\Post;

/**
 * A user model written for Corcel: it extends Corcel's Post class name.
 * Autoloaded only after the Corcel aliases are registered.
 */
class LegacyPost extends Post
{
    protected $postType = 'video';
}
