<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

use Illuminate\Contracts\Config\Repository;

/**
 * Reads an existing config/corcel.php when the app has no config/pressbridge.php.
 */
final class CorcelConfigFallback
{
    /** The Corcel keys that mean the same thing in PressBridge. */
    public const KEYS = ['connection', 'post_types', 'shortcodes', 'shortcode_parser'];

    /**
     * Copy the shared keys from "corcel" to "pressbridge" when only Corcel's
     * config exists. Returns true when the fallback was used.
     */
    public static function apply(Repository $config): bool
    {
        if ($config->has('pressbridge')) {
            return false;
        }

        $corcel = $config->get('corcel');

        if (! is_array($corcel)) {
            return false;
        }

        $mapped = array_intersect_key($corcel, array_flip(self::KEYS));

        // Corcel used the app's default connection when it named none.
        $mapped += ['connection' => null];

        $config->set('pressbridge', $mapped);

        return true;
    }
}
