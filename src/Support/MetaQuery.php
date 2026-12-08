<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\Grammars\Grammar;
use InvalidArgumentException;

/**
 * The rules behind meta queries: which operators and casts are allowed,
 * how bound values are typed, and how a stored value is cast in SQL.
 *
 * Operators and casts arrive from callers and would otherwise reach SQL as
 * text, so each is matched against a fixed allow-list; anything else throws.
 *
 * @internal
 */
final class MetaQuery
{
    private const OPERATORS = [
        '=', '!=', '>', '>=', '<', '<=',
        'LIKE', 'NOT LIKE', 'IN', 'NOT IN',
        'BETWEEN', 'NOT BETWEEN', 'EXISTS', 'NOT EXISTS',
    ];

    private const NUMERIC_CASTS = ['NUMERIC', 'DECIMAL', 'SIGNED', 'UNSIGNED'];

    private const CASTS = ['NUMERIC', 'DECIMAL', 'SIGNED', 'UNSIGNED', 'DATE', 'DATETIME', 'TIME', 'CHAR'];

    /** MySQL / MariaDB target type for each cast. */
    private const MYSQL_TYPES = [
        'NUMERIC' => 'DECIMAL(20,6)',
        'DECIMAL' => 'DECIMAL(20,6)',
        'SIGNED' => 'SIGNED',
        'UNSIGNED' => 'UNSIGNED',
        'DATE' => 'DATE',
        'DATETIME' => 'DATETIME',
        'TIME' => 'TIME',
        'CHAR' => 'CHAR',
    ];

    /** SQLite: a CAST target type, or a date function for the date casts. */
    private const SQLITE_TYPES = [
        'NUMERIC' => 'CAST(%s AS NUMERIC)',
        'DECIMAL' => 'CAST(%s AS NUMERIC)',
        'SIGNED' => 'CAST(%s AS INTEGER)',
        'UNSIGNED' => 'CAST(%s AS INTEGER)',
        'DATE' => 'date(%s)',
        'DATETIME' => 'datetime(%s)',
        'TIME' => 'time(%s)',
        'CHAR' => 'CAST(%s AS TEXT)',
    ];

    /**
     * The upper-case canonical operator; "<>" becomes "!=".
     */
    public static function operator(string $operator): string
    {
        $normalised = strtoupper(trim((string) preg_replace('/\s+/', ' ', $operator)));

        if ($normalised === '<>') {
            $normalised = '!=';
        }

        if (! in_array($normalised, self::OPERATORS, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported meta operator "%s".', $operator));
        }

        return $normalised;
    }

    /**
     * The canonical cast ("DECIMAL(10,2)" has its spaces removed), or null for none.
     */
    public static function cast(?string $cast): ?string
    {
        if ($cast === null) {
            return null;
        }

        $normalised = strtoupper(trim($cast));

        if (in_array($normalised, self::CASTS, true)) {
            return $normalised;
        }

        if (preg_match('/^DECIMAL\(\s*(\d{1,2})\s*,\s*(\d{1,2})\s*\)$/', $normalised, $matches) === 1) {
            $precision = (int) $matches[1];
            $scale = (int) $matches[2];

            if ($precision >= 1 && $precision <= 65 && $scale <= 30 && $scale <= $precision) {
                return sprintf('DECIMAL(%d,%d)', $precision, $scale);
            }
        }

        throw new InvalidArgumentException(sprintf('Unsupported meta cast "%s".', $cast));
    }

    public static function isNumericCast(?string $cast): bool
    {
        $cast = self::cast($cast);

        if ($cast === null) {
            return false;
        }

        return in_array($cast, self::NUMERIC_CASTS, true) || str_starts_with($cast, 'DECIMAL(');
    }

    /**
     * Types a value to bind. Numeric casts turn numeric scalars into int or
     * float (arrays element by element) and reject anything else; other casts
     * leave the value as given.
     */
    public static function coerce(mixed $value, ?string $cast): mixed
    {
        $cast = self::cast($cast);

        if (! self::isNumericCast($cast)) {
            return $value;
        }

        if (is_array($value)) {
            return array_map(static fn (mixed $item): int|float => self::number($item, $cast), $value);
        }

        return self::number($value, $cast);
    }

    /**
     * The column with the cast applied. $column is wrapped by the grammar
     * (so a table prefix applies). Only "sqlite" gets the SQLite forms; every
     * other driver gets the MySQL ones.
     *
     * @return Expression<literal-string>
     */
    public static function castExpression(Grammar $grammar, string $driver, string $column, ?string $cast): Expression
    {
        $cast = self::cast($cast);
        $wrapped = $grammar->wrap($column);

        if ($cast === null) {
            return self::expression($wrapped);
        }

        $key = str_starts_with($cast, 'DECIMAL(') ? 'DECIMAL' : $cast;

        if ($driver === 'sqlite') {
            return self::expression(sprintf(self::SQLITE_TYPES[$key], $wrapped));
        }

        $type = str_starts_with($cast, 'DECIMAL(') ? $cast : self::MYSQL_TYPES[$key];

        return self::expression(sprintf('CAST(%s AS %s)', $wrapped, $type));
    }

    /**
     * Wraps SQL built only from grammar-wrapped identifiers and the fixed cast
     * types above, so no user value reaches it.
     *
     * @return Expression<literal-string>
     */
    private static function expression(string $sql): Expression
    {
        /** @var literal-string $sql */
        return new Expression($sql);
    }

    private static function number(mixed $value, ?string $cast): int|float
    {
        $number = is_string($value) && is_numeric($value) ? $value + 0 : $value;

        if (is_int($number) || (is_float($number) && is_finite($number))) {
            return $number;
        }

        throw new InvalidArgumentException(sprintf(
            'The %s cast needs numeric values, got %s.',
            $cast,
            is_scalar($value) ? '"'.$value.'"' : get_debug_type($value),
        ));
    }
}
