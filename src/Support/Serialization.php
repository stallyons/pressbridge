<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Closure;
use InvalidArgumentException;
use Throwable;

/**
 * Meta values as WordPress stores them: arrays and objects serialized,
 * scalars as strings, and strings that already look serialized serialized
 * again. Reading never instantiates objects.
 */
final class Serialization
{
    /**
     * Whether a value has the shape of a PHP serialized string, following
     * WordPress's documented rules: the trimmed value is "N;", or it has at
     * least four characters, a ":" second, ends with ";" or "}", and matches
     * the shape of its type letter.
     */
    public static function isSerialized(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $value = trim($value);

        if ($value === 'N;') {
            return true;
        }

        if (strlen($value) < 4 || $value[1] !== ':') {
            return false;
        }

        $last = substr($value, -1);

        if ($last !== ';' && $last !== '}') {
            return false;
        }

        switch ($value[0]) {
            case 's':
            case 'E':
                return substr($value, -2) === '";' && preg_match('/^'.$value[0].':\d+:"/', $value) === 1;
            case 'a':
            case 'O':
                return $last === '}' && preg_match('/^'.$value[0].':\d+:/', $value) === 1;
            case 'b':
            case 'i':
            case 'd':
                return preg_match('/^'.$value[0].':[0-9.E+-]+;$/', $value) === 1;
        }

        return false;
    }

    /**
     * The stored value, unserialized when it looks serialized. Objects come
     * back as __PHP_Incomplete_Class and are never instantiated; a value
     * that fails to unserialize is returned unchanged. Surrounding
     * whitespace is ignored, as WordPress ignores it.
     *
     * Enum cases (E:) are not objects that allowed_classes blocks: an
     * existing enum case in the payload is still returned. Enum cases have
     * no __wakeup or __destruct, so they run no code when read.
     */
    public static function maybeUnserialize(string $value): mixed
    {
        if (! self::isSerialized($value)) {
            return $value;
        }

        set_error_handler(static fn (): bool => true);

        try {
            $result = unserialize(trim($value), ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }

        if ($result === false && trim($value) !== 'b:0;') {
            return $value;
        }

        return $result;
    }

    /**
     * A value in the string form WordPress writes to a meta_value column.
     *
     * @throws InvalidArgumentException for closures, resources and other values PHP cannot serialize
     */
    public static function toStorage(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }

        if ($value === true) {
            return '1';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return self::isSerialized($value) ? serialize($value) : $value;
        }

        if ($value instanceof Closure || is_resource($value) || (! is_array($value) && ! is_object($value))) {
            throw new InvalidArgumentException(sprintf('A %s cannot be stored as meta.', get_debug_type($value)));
        }

        try {
            return serialize($value);
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                sprintf('A %s cannot be stored as meta: %s', get_debug_type($value), $e->getMessage()),
                0,
                $e
            );
        }
    }
}
