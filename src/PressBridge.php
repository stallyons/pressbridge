<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;

/**
 * Package-wide helpers. Corcel\Corcel maps to this class.
 */
final class PressBridge
{
    /**
     * True when running inside a Laravel application: Laravel's app() helper
     * is loaded and its container is a Laravel application.
     */
    public static function isLaravel(): bool
    {
        // app() returns Container::getInstance().
        return function_exists('app') && Container::getInstance() instanceof Application;
    }
}
