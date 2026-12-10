<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Connection;
use WeakMap;

/**
 * Capabilities that WordPress decides at run time rather than from the stored
 * role and user grants: from wp-config.php constants, server checks and
 * whether the site belongs to a network. PressBridge has no WordPress
 * runtime, so these are denied (see HasRoles::capabilities()).
 *
 * @internal
 */
final class RuntimeCapabilities
{
    /** Never granted to anyone. */
    public const ALWAYS_DENIED = ['do_not_allow'];

    /**
     * Granted by WordPress only when its configuration allows them (file
     * editing, plugin, theme and core updates, unfiltered HTML and uploads).
     * Denied unless listed in pressbridge.capabilities.allow.
     */
    public const RUNTIME = [
        'unfiltered_upload', 'unfiltered_html', 'edit_files', 'edit_plugins', 'edit_themes',
        'install_plugins', 'install_themes', 'update_plugins', 'update_themes', 'delete_plugins',
        'delete_themes', 'update_core', 'install_languages', 'update_languages',
    ];

    /**
     * Denied on a multisite database, where WordPress keeps them for network
     * super admins. Denied even when listed in pressbridge.capabilities.allow.
     */
    public const MULTISITE_DENIED = [
        'edit_users', 'delete_users', 'create_users', 'unfiltered_html', 'install_plugins',
        'delete_plugins', 'edit_plugins', 'install_themes', 'delete_themes', 'edit_themes',
        'update_plugins', 'update_themes', 'update_core',
    ];

    /**
     * Whether a blogs table exists, by connection and full table name.
     *
     * @var WeakMap<Connection, array<string, bool>>|null
     */
    private static ?WeakMap $blogsTables = null;

    /**
     * The network's base prefix: a site prefix without its trailing
     * "<digits>_" (wp_2_ gives wp_; wp_ stays wp_).
     */
    public static function basePrefix(string $prefix): string
    {
        return (string) preg_replace('/\d+_$/D', '', $prefix);
    }

    /**
     * Whether the tables under this prefix belong to a network: the base
     * prefix's blogs table exists (or the prefix's own, for the main site
     * of a network whose base prefix ends in digits). Asked once per
     * connection and table.
     */
    public static function isMultisite(Connection $connection, string $prefix): bool
    {
        $base = self::basePrefix($prefix);

        return self::hasTable($connection, $base.'blogs')
            || ($base !== $prefix && self::hasTable($connection, $prefix.'blogs'));
    }

    /**
     * Whether a table exists, by its full name (prefix included).
     */
    private static function hasTable(Connection $connection, string $table): bool
    {
        self::$blogsTables ??= new WeakMap;
        $known = self::$blogsTables[$connection] ?? [];

        if (! isset($known[$table])) {
            $known[$table] = self::tableExists($connection, $table);
            self::$blogsTables[$connection] = $known;
        }

        return $known[$table];
    }

    /**
     * Asks the schema builder. It adds the connection's prefix to a table
     * name, so a table outside that prefix is looked up through a copy of
     * the connection that has no prefix and runs on the same PDO. Not
     * cached: callers keep their own answers.
     */
    public static function tableExists(Connection $connection, string $table): bool
    {
        $prefix = $connection->getTablePrefix();

        if (str_starts_with($table, $prefix)) {
            return $connection->getSchemaBuilder()->hasTable(substr($table, strlen($prefix)));
        }

        $copy = clone $connection;
        $copy->setPdo($connection->getPdo());
        $copy->setReadPdo($connection->getReadPdo());
        // Fresh grammars, so the copy does not change the prefix of the connection it came from.
        $copy->useDefaultQueryGrammar();
        $copy->setTablePrefix('');
        $copy->useDefaultSchemaGrammar();

        return $copy->getSchemaBuilder()->hasTable($table);
    }
}
