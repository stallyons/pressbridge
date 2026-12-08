<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Stallyons\PressBridge\Model;

/**
 * Reads one site option from the options table of a model's connection and
 * table prefix (so a multisite post reads wp_2_options).
 *
 * @internal
 */
final class SiteOptions
{
    /**
     * The raw option_value, or null when the option does not exist.
     */
    public static function get(Model $context, string $name): ?string
    {
        $value = $context->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from('options')
            ->where('option_name', $name)
            ->value('option_value');

        return $value === null ? null : (string) $value;
    }

    /**
     * The site's db_version option as a number, or null when it is missing
     * or not numeric.
     */
    public static function dbVersion(Model $context): ?int
    {
        $value = self::get($context, 'db_version');

        return $value !== null && is_numeric($value) ? (int) $value : null;
    }
}
