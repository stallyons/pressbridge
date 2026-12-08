<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Connection;
use WeakMap;

/**
 * Copies of a connection that use a different table prefix.
 *
 * @internal
 */
final class PrefixedConnections
{
    /** @var WeakMap<Connection, array<string, Connection>>|null */
    private static ?WeakMap $copies = null;

    public static function for(Connection $connection, string $prefix): Connection
    {
        if ($connection->getTablePrefix() === $prefix) {
            return $connection;
        }

        self::$copies ??= new WeakMap;
        $copies = self::$copies[$connection] ?? [];

        if (! isset($copies[$prefix])) {
            $copy = clone $connection;

            // Fresh grammars: on Laravel 9-11 the grammar holds the prefix, and the
            // copy must not change the prefix of the connection it came from.
            $copy->useDefaultQueryGrammar();
            $copy->useDefaultSchemaGrammar();
            $copy->setTablePrefix($prefix);

            $copies[$prefix] = $copy;
            self::$copies[$connection] = $copies;
        }

        return $copies[$prefix];
    }
}
