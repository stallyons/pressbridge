<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support;

/**
 * Records whether unserialize() ever woke up or destroyed an instance of it.
 * Tests reset $touched only before serializing a fresh instance.
 */
final class WakeupProbe
{
    public static bool $touched = false;

    public bool $armed = false;

    public function __wakeup(): void
    {
        self::$touched = true;
    }

    public function __destruct()
    {
        if ($this->armed) {
            self::$touched = true;
        }
    }
}
