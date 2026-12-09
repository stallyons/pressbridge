<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Taxonomy;

/**
 * A custom taxonomy class that overrides booted() without calling the parent.
 */
class Genre extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'genre';

    public static bool $bootedRan = false;

    protected static function booted(): void
    {
        static::$bootedRan = true;
    }
}
