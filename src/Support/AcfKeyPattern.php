<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * An ACF meta key with a * for a repeater or flexible content row index:
 * "team_*_name" matches team_0_name, team_12_name and so on. Every other
 * character is literal. ACF field names cannot hold a *, so a name without
 * one is an exact key.
 *
 * @internal
 */
final class AcfKeyPattern
{
    /**
     * Whether the name holds a row wildcard.
     */
    public static function has(string $name): bool
    {
        return str_contains($name, '*');
    }

    /**
     * A POSIX extended regular expression for the whole key (MySQL and
     * MariaDB REGEXP): each * is one or more digits.
     */
    public static function regex(string $name): string
    {
        $parts = array_map(
            static fn (string $part): string => addcslashes($part, '.[]()^$|?+{}\\'),
            explode('*', $name)
        );

        return '^'.implode('[0-9]+', $parts).'$';
    }

    /**
     * A SQLite GLOB pattern for the key: each * is a digit followed by
     * anything, so it is looser than regex() (team_0_x_name matches
     * team_*_name too).
     */
    public static function glob(string $name): string
    {
        $parts = array_map(
            static fn (string $part): string => strtr($part, ['[' => '[[]', ']' => '[]]', '?' => '[?]']),
            explode('*', $name)
        );

        return implode('[0-9]*', $parts);
    }

    /**
     * A LIKE pattern for values starting with $prefix, its `!`, `%` and `_`
     * escaped with `!` (use it with `like ? escape '!'`).
     */
    public static function likePrefix(string $prefix): string
    {
        return strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /**
     * Restricts $column to the keys the name matches: = without a *, else
     * REGEXP (MySQL, MariaDB) or GLOB (SQLite), after a LIKE on the literal
     * text before the first * so the meta_key index narrows the rows. The
     * patterns are bound, never put in the SQL.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $related
     */
    public static function apply(Builder $related, string $column, string $name): void
    {
        if (! self::has($name)) {
            $related->where($column, '=', $name);

            return;
        }

        $connection = $related->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : '';

        if ($driver !== 'mysql' && $driver !== 'mariadb' && $driver !== 'sqlite') {
            throw new InvalidArgumentException(sprintf(
                'whereAcf() with a * in the name needs MySQL, MariaDB or SQLite; the connection uses "%s".',
                $driver
            ));
        }

        $wrapped = $related->getQuery()->getGrammar()->wrap($column);
        $prefix = strstr($name, '*', true);

        if ($prefix !== false && $prefix !== '') {
            // Grammar-wrapped column; the pattern stays in the bindings.
            /** @var literal-string&non-falsy-string $like */
            $like = $wrapped." like ? escape '!'";
            $related->whereRaw($like, [self::likePrefix($prefix)]);
        }

        if ($driver === 'sqlite') {
            /** @var literal-string&non-falsy-string $glob */
            $glob = $wrapped.' glob ?';
            $related->whereRaw($glob, [self::glob($name)]);

            return;
        }

        $related->where($column, 'regexp', self::regex($name));
    }
}
