<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Support;

/**
 * ACF field keys: the `field_…` values its `_{name}` reference rows hold.
 *
 * @internal
 */
final class FieldKey
{
    /**
     * Whether the stored value is a field key.
     *
     * @phpstan-assert-if-true string $value
     */
    public static function is(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'field_');
    }

    /**
     * The field name a reference row stands for: its stored name after
     * $referencePrefix (`_` for meta, `_{prefix}` for options), when the
     * row holds a field key; else null.
     */
    public static function referencedName(mixed $storedName, mixed $value, string $referencePrefix = '_'): ?string
    {
        if (! is_string($storedName) || strlen($storedName) <= strlen($referencePrefix) || ! str_starts_with($storedName, $referencePrefix) || ! self::is($value)) {
            return null;
        }

        return substr($storedName, strlen($referencePrefix));
    }
}
