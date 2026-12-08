<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\Grammar;
use WeakMap;

/**
 * Query grammars that compile table names with a different prefix.
 *
 * Queries still run on the original connection (same PDO, transactions,
 * pretend mode, reconnects and query log); only the grammar comes from a
 * private copy of the connection that carries the other prefix.
 *
 * @internal
 */
final class PrefixedConnections
{
    /** @var WeakMap<Connection, array<string, Connection>>|null */
    private static ?WeakMap $copies = null;

    public static function grammar(Connection $connection, string $prefix): Grammar
    {
        self::$copies ??= new WeakMap;
        $copies = self::$copies[$connection] ?? [];

        if (! isset($copies[$prefix])) {
            $copy = clone $connection;

            // A fresh grammar: on Laravel 9-11 the grammar holds the prefix, and the
            // copy must not change the prefix of the connection it came from.
            $copy->useDefaultQueryGrammar();
            $copy->setTablePrefix($prefix);

            $copies[$prefix] = $copy;
            self::$copies[$connection] = $copies;
        }

        return $copies[$prefix]->getQueryGrammar();
    }
}
