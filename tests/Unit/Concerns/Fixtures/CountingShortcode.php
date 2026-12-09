<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures;

use Stallyons\PressBridge\Shortcode;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;

class CountingShortcode implements Shortcode
{
    public static int $instances = 0;

    public function __construct()
    {
        self::$instances++;
    }

    public function render(ShortcodeInterface $shortcode)
    {
        return 'counted';
    }
}
