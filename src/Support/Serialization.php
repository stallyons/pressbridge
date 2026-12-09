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
 *
 * The rules in isSerialized() are derived only from recorded black-box
 * vectors in tests/fixtures/serialization/ (the outputs WordPress produced
 * for a fixed list of input strings); no other source was used.
 *
 * @internal
 */
final class Serialization
{
    /**
     * A run of number characters: digits, sign, decimal point and exponent
     * ("i:-5;", "d:0.5;", "d:1.0E+25;"). "d:abc;" and "i:;" have none.
     */
    private const NUMBER = '[0-9E.+-]+';

    /**
     * Shape rules, one row per leading type letter: [strict, loose].
     * Each pattern is matched against the trimmed value (from its start, with
     * "s" so a payload may span lines). Strict patterns describe the whole
     * value; loose patterns only its beginning, so text may follow.
     *
     * Evidence (strict / loose):
     * - "N;" only, in both modes: "N;" and "N; " yes, "N;x" and "n;" no.
     * - b, i, d: letter, ":", a number, ";". Strict ends there ("b:1;",
     *   "b:2;", "i:-5;" yes; "b:1;x", "i:5;}" no). Loose lets anything follow
     *   ("i:5; tail", "i:1;;", "b:0;;" yes). "i:5", "i:;", "d:1.5" never.
     * - s: "s:<digits>:" then a '"'. Strict: the value ends in '";' or '"}'
     *   ("s:3:\"abc\";", "s:1:\"x\"}", "s:1:x\";" yes; "s:1:\"x\";;",
     *   "s:1:\"x\";}", "s:1:\"x\"z;" no). Loose: after the prefix, a '"'
     *   and a ";" or "}" somewhere, in either order ("s:1:\"x\"z;",
     *   "s:1:\"x\";x", "s:1:;x\"", "s:1:}x\"", "s:1:;\"", "s:1:;\"x",
     *   "s:1:}\"" yes; "s:3:\"abc\"" and "s:1:x;" no).
     *   The declared length is not checked ("s:3:\"abcd\";" yes); a missing
     *   or non-numeric length is never accepted ("s:\"y\";", "s::\"y\";",
     *   "s:x:\"y\";", "s:;\"}" no).
     * - a, O, E: "X:<digits>:" then anything. Strict: ends in ";" or "}"
     *   ("a:0:{}", "a:2:x;", "O:1:y;", "E:6:\"Suit:H\"}" yes; "a:1:{}x" no).
     *   Loose: a ";" or "}" somewhere after the prefix ("a:1:{}x" yes;
     *   "a:1:{broken", "a:1:{" no). "a:1}", "a:1;", "a:x:{}", "O:x:..." never.
     * - Any other letter is not serialized ("C:8:\"stdClass\":0:{}", "x:1;").
     *
     * @var array<string, array{string, string}>
     */
    private const SHAPES = [
        'N' => ['N;\z', 'N;\z'],
        'b' => ['b:'.self::NUMBER.';\z', 'b:'.self::NUMBER.';'],
        'i' => ['i:'.self::NUMBER.';\z', 'i:'.self::NUMBER.';'],
        'd' => ['d:'.self::NUMBER.';\z', 'd:'.self::NUMBER.';'],
        's' => ['s:\d+:.*"[;}]\z', 's:\d+:(?=.*")(?=.*[;}])'],
        'a' => ['a:\d+:.*[;}]\z', 'a:\d+:.*[;}]'],
        'O' => ['O:\d+:.*[;}]\z', 'O:\d+:.*[;}]'],
        'E' => ['E:\d+:.*[;}]\z', 'E:\d+:.*[;}]'],
    ];

    /**
     * Whether a value has the shape of a PHP serialized string, classified
     * as WordPress classifies it (see SHAPES for the rules and evidence).
     * Only the shape is checked, not whether the value really unserializes.
     * Surrounding whitespace is ignored.
     *
     * Strict mode is used when reading; loose mode decides whether a string
     * being stored must be serialized again.
     */
    public static function isSerialized(mixed $value, bool $strict = true): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $value = trim($value);
        $shape = self::SHAPES[$value[0] ?? ''] ?? null;

        if ($shape === null) {
            return false;
        }

        return preg_match('/\A'.$shape[$strict ? 0 : 1].'/s', $value) === 1;
    }

    /**
     * The stored value, unserialized when it looks serialized (strict
     * check). Objects come back as __PHP_Incomplete_Class and are never
     * instantiated. A value that fails to unserialize is returned unchanged,
     * where WordPress returns false. Surrounding whitespace is ignored, as
     * WordPress ignores it.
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
     * A value in the string form WordPress writes to a meta or option value column.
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
            // Like WordPress: a string that even loosely looks serialized is serialized again.
            return self::isSerialized($value, false) ? serialize($value) : $value;
        }

        if ($value instanceof Closure || is_resource($value) || (! is_array($value) && ! is_object($value))) {
            throw new InvalidArgumentException(sprintf('A %s cannot be stored in the database.', get_debug_type($value)));
        }

        try {
            return serialize($value);
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                sprintf('A %s cannot be stored in the database: %s', get_debug_type($value), $e->getMessage()),
                0,
                $e
            );
        }
    }
}
