<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;

/**
 * A fixture build step: options (and, on a network, network options) whose
 * value is long natural-language text are deleted before the dump. Such text
 * is default prose written by WordPress or a plugin (welcome e-mails, policy
 * texts), not data our tests need, and it must not enter the repository.
 *
 * A value counts as prose when it is longer than ProseCheck::LIMIT
 * characters, has at least MIN_SPACES spaces, and does not start like a
 * serialized PHP value, JSON or block markup.
 */
final class OptionProse
{
    public const MIN_SPACES = 20;

    /**
     * Kept although they match: lists, not prose.
     * upload_filetypes (network option): the space-separated list of
     * allowed upload file extensions.
     */
    public const ALLOW = ['upload_filetypes'];

    /**
     * The name and value columns of an option table, or null when the table
     * is not one: <prefix>options, <prefix>N_options and <prefix>sitemeta.
     *
     * @return array{string, string}|null
     */
    public static function columns(string $table, string $prefix): ?array
    {
        $quoted = preg_quote($prefix, '/');

        if (preg_match('/^'.$quoted.'(?:\d+_)?options$/', $table) === 1) {
            return ['option_name', 'option_value'];
        }

        if ($table === $prefix.'sitemeta') {
            return ['meta_key', 'meta_value'];
        }

        return null;
    }

    /**
     * One query listing every long option as "table <tab> name <tab> value"
     * (the mysql client's batch output escapes tabs and newlines in values).
     *
     * @param  list<string>  $tables
     */
    public static function query(array $tables, string $prefix): string
    {
        $selects = [];

        foreach ($tables as $table) {
            $columns = self::columns($table, $prefix);

            if ($columns !== null) {
                [$name, $value] = $columns;
                $selects[] = "SELECT '{$table}', `{$name}`, `{$value}` FROM `{$table}` WHERE CHAR_LENGTH(`{$value}`) > ".ProseCheck::LIMIT;
            }
        }

        if ($selects === []) {
            throw new InvalidArgumentException("No options table with the prefix \"{$prefix}\" to check.");
        }

        return implode(' UNION ALL ', $selects);
    }

    public static function looksLikeProse(string $value): bool
    {
        $start = ltrim($value);

        return strlen($value) > ProseCheck::LIMIT
            && substr_count($value, ' ') >= self::MIN_SPACES
            && preg_match('/^([aOsidbNC]:|\{|\[|<!--)/', $start) !== 1;
    }

    /**
     * The prose options to delete, as table => option names.
     *
     * @return array<string, list<string>>
     */
    public static function toDelete(string $output): array
    {
        $delete = [];

        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }

            $parts = explode("\t", $line, 3);

            if (count($parts) !== 3 || preg_match('/^\w+$/', $parts[0]) !== 1) {
                throw new InvalidArgumentException('Unexpected option prose output: '.substr($line, 0, 120));
            }

            [$table, $name, $value] = $parts;

            if (! in_array($name, self::ALLOW, true) && self::looksLikeProse($value)) {
                $delete[$table][] = $name;
            }
        }

        return $delete;
    }

    /**
     * @param  array<string, list<string>>  $delete
     * @return list<string>
     */
    public static function deleteSql(array $delete, string $prefix): array
    {
        $statements = [];

        foreach ($delete as $table => $names) {
            $columns = self::columns($table, $prefix);

            if ($columns === null) {
                throw new InvalidArgumentException("\"{$table}\" is not an options table.");
            }

            foreach ($names as $name) {
                if (preg_match('/^[\w.:-]+$/', $name) !== 1) {
                    throw new InvalidArgumentException("Refusing to delete an option with an unusual name: {$name}");
                }
            }

            $statements[] = "DELETE FROM `{$table}` WHERE `{$columns[0]}` IN ('".implode("', '", $names)."')";
        }

        return $statements;
    }
}
