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
     * True when running inside a Laravel (or Lumen) application: Laravel's
     * app() helper is loaded and its container is a Laravel application, or
     * reports a Lumen version.
     */
    public static function isLaravel(): bool
    {
        if (! function_exists('app')) {
            return false;
        }

        // app() returns Container::getInstance().
        $container = Container::getInstance();

        if ($container instanceof Application) {
            return true;
        }

        if (! method_exists($container, 'version')) {
            return false;
        }

        $version = $container->version();

        return is_string($version) && str_starts_with($version, 'Lumen');
    }
}
