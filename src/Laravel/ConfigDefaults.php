<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

/**
 * Fills in the package defaults that a user's config file leaves out.
 *
 * @internal
 */
final class ConfigDefaults
{
    /**
     * Keyed sections (such as "auth") are merged key by key, so a user file that
     * sets one key keeps the defaults for the others. Lists and empty arrays
     * (such as "content.pipeline" or "post_types") are replaced as a whole.
     *
     * @param  array<array-key, mixed>  $defaults
     * @param  array<array-key, mixed>  $user
     * @return array<array-key, mixed>
     */
    public static function merge(array $defaults, array $user): array
    {
        foreach ($defaults as $key => $default) {
            if (! array_key_exists($key, $user)) {
                $user[$key] = $default;
            } elseif (is_array($default) && is_array($user[$key]) && self::isKeyed($default)) {
                $user[$key] = self::merge($default, $user[$key]);
            }
        }

        return $user;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function isKeyed(array $value): bool
    {
        return $value !== [] && array_keys($value) !== range(0, count($value) - 1);
    }
}
