<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Diagnostics;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Support\ContainerConfig;
use Stallyons\PressBridge\Support\PrefixedConnections;
use Stallyons\PressBridge\Support\SiteOptions;
use Throwable;

/**
 * Reports on a WordPress database connection: the connection itself, the
 * table prefix and core tables, multisite, WordPress, ACF and WooCommerce
 * signals, and how many users have each password hash format.
 *
 * It only reads. No row ever holds a password hash, an email address, an
 * exception message, a host, a user name or a password; the only option
 * values shown are db_version, woocommerce_version and yes/no flags. ACF
 * local JSON folders are shown by their last name, never their full path.
 */
final class Doctor
{
    /** The core tables every site has, in WordPress's own order. */
    private const CORE_TABLES = [
        'posts', 'postmeta', 'users', 'usermeta', 'terms', 'term_taxonomy',
        'term_relationships', 'termmeta', 'comments', 'commentmeta', 'options', 'links',
    ];

    /** Core tables a multisite network shares under its base prefix. */
    private const GLOBAL_TABLES = ['users', 'usermeta'];

    /** The tables of a multisite network, under its base prefix. */
    private const NETWORK_TABLES = ['blogs', 'blogmeta', 'site', 'sitemeta', 'signups', 'registration_log'];

    private const HASH_FORMATS = [
        'wp-bcrypt' => WordPressHasher::FORMAT_WP_BCRYPT,
        'bcrypt' => 'bcrypt',
        'phpass' => WordPressHasher::FORMAT_PHPASS,
        'argon2' => 'argon2',
        'md5' => 'md5 (legacy)',
        'empty' => 'empty',
        'other' => 'other',
    ];

    /**
     * Sorts each user_pass into a format, inside the database. LIKE follows
     * the column's collation, so it may ignore case.
     */
    private const HASH_FORMAT_SQL = <<<'SQL'
        CASE
            WHEN user_pass IS NULL OR user_pass = '' THEN 'empty'
            WHEN user_pass LIKE '$wp$%' THEN 'wp-bcrypt'
            WHEN user_pass LIKE '$2y$%' OR user_pass LIKE '$2a$%' OR user_pass LIKE '$2b$%' THEN 'bcrypt'
            WHEN user_pass LIKE '$P$%' OR user_pass LIKE '$H$%' THEN 'phpass'
            WHEN user_pass LIKE '$argon2%' THEN 'argon2'
            WHEN LENGTH(user_pass) = 32 AND user_pass NOT LIKE '$%' THEN 'md5'
            ELSE 'other'
        END
        SQL;

    private const SKIPPED = 'skipped, no connection';

    /**
     * Runs every check against the named connection, or against the one
     * PressBridge models use when none is given. A check that cannot run
     * is reported, never thrown.
     */
    public function run(?string $connection = null): Report
    {
        $context = new Option;

        if ($connection !== null) {
            $context->setConnection($connection);
        }

        $checks = [];
        $db = null;

        try {
            $db = $context->getConnection();
            $start = hrtime(true);
            $db->select('select 1');
            $milliseconds = (hrtime(true) - $start) / 1e6;

            $checks[] = new Check('Connection', Check::OK, sprintf('%s (%s), %.1f ms', $db->getName() ?? 'default', $db->getDriverName(), $milliseconds));
        } catch (Throwable $e) {
            $checks[] = new Check('Connection', Check::FAIL, self::failure($e, 'could not connect'));
            $db = null;
        }

        $names = ['Table prefix', 'Core tables', 'Multisite', 'WordPress', 'ACF', 'WooCommerce', 'Password hashes'];

        if ($db === null) {
            foreach ($names as $name) {
                $checks[] = new Check($name, Check::INFO, self::SKIPPED);
            }
        } else {
            $prefix = $db->getTablePrefix();
            $base = $this->basePrefix($db, $prefix);

            $checks[] = self::guard('Table prefix', fn (): Check => $this->prefixCheck($prefix, $base));
            $checks[] = self::guard('Core tables', fn (): Check => $this->coreTables($db, $prefix, $base));
            $checks[] = self::guard('Multisite', fn (): Check => $this->multisite($db, $base));
            $checks[] = self::guard('WordPress', fn (): Check => $this->wordpress($db, $context, $base));
            $checks[] = self::guard('ACF', fn (): Check => $this->acf($db, $prefix, $context));
            $checks[] = self::guard('WooCommerce', fn (): Check => $this->woocommerce($context));
            $checks[] = self::guard('Password hashes', fn (): Check => $this->hashes($db, $base));
        }

        $checks[] = self::guard('Corcel aliases', fn (): Check => $this->corcelAliases());

        return new Report($checks);
    }

    /**
     * The network's base prefix when the prefix is a sub-site's ("wp_2_"
     * with a wp_blogs table), otherwise the prefix itself.
     */
    private function basePrefix(Connection $db, string $prefix): string
    {
        if (preg_match('/^(.*?)\d+_$/D', $prefix, $matches) === 1 && $this->exists($db, $matches[1], 'blogs')) {
            return $matches[1];
        }

        return $prefix;
    }

    private function prefixCheck(string $prefix, string $base): Check
    {
        $shown = $prefix === '' ? '(none)' : $prefix;

        if ($base !== $prefix) {
            $shown .= ' (sub-site; users and network tables use '.($base === '' ? '(none)' : $base).')';
        }

        return new Check('Table prefix', Check::INFO, $shown);
    }

    private function coreTables(Connection $db, string $prefix, string $base): Check
    {
        $missing = [];

        foreach (self::CORE_TABLES as $table) {
            $tablePrefix = in_array($table, self::GLOBAL_TABLES, true) ? $base : $prefix;

            if (! $this->exists($db, $tablePrefix, $table)) {
                $missing[] = $tablePrefix.$table;
            }
        }

        if ($missing !== []) {
            return new Check('Core tables', Check::FAIL, 'missing or unreadable: '.implode(', ', $missing));
        }

        return new Check('Core tables', Check::OK, sprintf('%d of %d found', count(self::CORE_TABLES), count(self::CORE_TABLES)));
    }

    private function multisite(Connection $db, string $base): Check
    {
        if (! $this->exists($db, $base, 'blogs')) {
            return new Check('Multisite', Check::INFO, 'no');
        }

        $missing = [];

        foreach (self::NETWORK_TABLES as $table) {
            if (! $this->exists($db, $base, $table)) {
                $missing[] = $base.$table;
            }
        }

        $detail = $missing === []
            ? sprintf('network tables: %d of %d found', count(self::NETWORK_TABLES), count(self::NETWORK_TABLES))
            : 'network tables missing: '.implode(', ', $missing);

        if ($this->exists($db, $base, 'blog_versions')) {
            $detail .= '; '.$base.'blog_versions found';
        }

        return new Check('Multisite', Check::INFO, 'yes ('.$detail.')');
    }

    private function wordpress(Connection $db, Option $context, string $base): Check
    {
        $status = Check::OK;
        $dbVersion = SiteOptions::get($context, 'db_version');

        if ($dbVersion === null) {
            $parts = ['db_version: missing'];
            $status = Check::WARN;
        } elseif (preg_match('/^\d{1,10}$/D', $dbVersion) === 1) {
            $parts = ['db_version '.$dbVersion];
        } else {
            $parts = ['db_version: not a number'];
            $status = Check::WARN;
        }

        // A constant, not EXISTS(select *) or the row: nothing from users reaches PHP.
        $found = $this->table($db, $base, 'users')->selectRaw('1')->where('user_pass', 'like', '$wp$%')->limit(1)->get();
        $wpBcrypt = count($found) > 0;
        $parts[] = 'wp-bcrypt hashes: '.($wpBcrypt ? 'yes' : 'no');

        $version = self::config('pressbridge.auth.wordpress_version');

        if ($version === null || $version === '') {
            $parts[] = 'auth.wordpress_version: not set';
        } elseif ((is_string($version) || is_int($version) || is_float($version)) && self::isVersion((string) $version)) {
            $parts[] = 'auth.wordpress_version: '.$version;
        } else {
            $parts[] = 'auth.wordpress_version: not a version number';
            $status = Check::WARN;
        }

        return new Check('WordPress', $status, implode('; ', $parts));
    }

    /**
     * The field groups in the database, the field definitions PressBridge
     * finds in all its sources, and whether each local JSON folder exists.
     * A folder is shown by its last name only, never its full path.
     */
    private function acf(Connection $db, string $prefix, Option $context): Check
    {
        $groups = $this->table($db, $prefix, 'posts')->where('post_type', 'acf-field-group')->count();
        $definitions = FieldDefinitions::forModel($context)->count();

        $parts = [
            match (true) {
                $groups === 0 => 'no field groups found',
                $groups === 1 => '1 field group',
                default => $groups.' field groups',
            },
            $definitions === 1 ? '1 field definition' : $definitions.' field definitions',
        ];

        $status = Check::INFO;
        $folders = [];

        foreach (Acf::jsonPaths() as $number => $path) {
            $name = basename(rtrim($path, '/\\'));
            $name = preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $name) === 1 ? $name : 'folder '.($number + 1);

            if (is_dir($path)) {
                $folders[] = $name.' found';
            } else {
                $folders[] = $name.' missing';
                $status = Check::WARN;
            }
        }

        if ($folders !== []) {
            $parts[] = 'json_paths: '.implode(', ', $folders);
        }

        return new Check('ACF', $status, implode('; ', $parts));
    }

    private function woocommerce(Option $context): Check
    {
        $options = SiteOptions::many($context, [
            'woocommerce_version',
            'woocommerce_custom_orders_table_enabled',
            'woocommerce_custom_orders_table_data_sync_enabled',
        ]);

        if (! isset($options['woocommerce_version'])) {
            return new Check('WooCommerce', Check::INFO, 'not installed');
        }

        $status = Check::INFO;
        $version = $options['woocommerce_version'];
        $parts = [self::isVersion($version) ? 'version '.$version : 'version: not a version number'];
        $parts[] = 'orders detected: '.(($options['woocommerce_custom_orders_table_enabled'] ?? null) === 'yes' ? 'hpos' : 'posts');

        $configured = self::config('pressbridge.woocommerce.order_storage') ?? 'auto';
        $configured = is_string($configured) ? strtolower(trim($configured)) : null;

        if (in_array($configured, ['auto', 'hpos', 'posts'], true)) {
            $parts[] = 'configured: '.$configured;
        } else {
            $parts[] = 'configured: invalid value';
            $status = Check::WARN;
        }

        $parts[] = 'sync: '.(($options['woocommerce_custom_orders_table_data_sync_enabled'] ?? null) === 'yes' ? 'on' : 'off');

        return new Check('WooCommerce', $status, implode('; ', $parts));
    }

    private function hashes(Connection $db, string $base): Check
    {
        $rows = $this->table($db, $base, 'users')
            ->selectRaw(self::HASH_FORMAT_SQL.' as hash_format, count(*) as total')
            ->groupBy('hash_format')
            ->get();

        $counts = array_fill_keys(array_keys(self::HASH_FORMATS), 0);

        foreach ($rows as $row) {
            $row = (array) $row;
            $format = (string) ($row['hash_format'] ?? 'other');
            $counts[isset($counts[$format]) ? $format : 'other'] += (int) ($row['total'] ?? 0);
        }

        $parts = [];

        foreach (self::HASH_FORMATS as $key => $label) {
            $parts[] = $label.' '.$counts[$key];
        }

        $status = $counts['md5'] > 0 || $counts['other'] > 0 ? Check::WARN : Check::OK;

        return new Check('Password hashes', $status, implode(', ', $parts));
    }

    private function corcelAliases(): Check
    {
        if (! filter_var(self::config('pressbridge.compat.corcel_aliases'), FILTER_VALIDATE_BOOLEAN)) {
            return new Check('Corcel aliases', Check::INFO, 'off');
        }

        if (CorcelAliases::corcelInstalled()) {
            return new Check('Corcel aliases', Check::WARN, 'on, but jgrossi/corcel is installed');
        }

        return new Check('Corcel aliases', Check::OK, 'on');
    }

    private function exists(Connection $db, string $prefix, string $table): bool
    {
        try {
            // Selects a constant: no row (a hash, an email) is read into PHP.
            $this->table($db, $prefix, $table)->selectRaw('1')->limit(1)->get();

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * A query on the connection for a table under the given prefix.
     */
    private function table(Connection $db, string $prefix, string $table): Builder
    {
        $grammar = $prefix === $db->getTablePrefix() ? $db->getQueryGrammar() : PrefixedConnections::grammar($db, $prefix);

        return (new Builder($db, $grammar, $db->getPostProcessor()))->from($table);
    }

    /**
     * @param  callable(): Check  $check
     */
    private static function guard(string $name, callable $check): Check
    {
        try {
            return $check();
        } catch (Throwable $e) {
            return new Check($name, Check::FAIL, self::failure($e, 'query failed'));
        }
    }

    /**
     * The exception's short class name, its error code when it has a plain
     * one, and a fixed text. Never the message: it can hold the DSN, the
     * host, the user name, the SQL or the values bound to it.
     */
    private static function failure(Throwable $e, string $text): string
    {
        $class = get_class($e);
        $position = strrpos($class, '\\');
        $short = $position === false ? $class : substr($class, $position + 1);

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $short) !== 1) {
            $short = 'Error';
        }

        $code = (string) $e->getCode();
        $code = $code !== '0' && preg_match('/^[A-Za-z0-9]{1,10}$/D', $code) === 1 ? ' (code '.$code.')' : '';

        return $short.$code.': '.$text;
    }

    private static function isVersion(string $value): bool
    {
        return preg_match('/^\d{1,4}(\.\d{1,4}){0,3}$/D', $value) === 1;
    }

    /**
     * @return mixed
     */
    private static function config(string $key)
    {
        $config = ContainerConfig::repository();

        return $config === null ? null : $config->get($key);
    }
}
