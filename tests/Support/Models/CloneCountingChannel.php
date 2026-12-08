<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

/**
 * A Channel that counts how often it is cloned (the meta cast work clones
 * the model only when a cast applies).
 */
class CloneCountingChannel extends Channel
{
    public static int $clones = 0;

    public function __clone()
    {
        self::$clones++;
    }
}
