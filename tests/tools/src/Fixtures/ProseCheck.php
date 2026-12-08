<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;

/**
 * A fixture build check: no post, comment or term description longer than
 * LIMIT characters may be in a dump unless our own seed scripts wrote that
 * row. It keeps text written by WordPress or by plugins (sample content,
 * policy pages) out of the repository.
 *
 * Seeded rows are recorded by mu-plugins/pressbridge-seeded.php while the
 * seed scripts run, as table name => row ids.
 */
final class ProseCheck
{
    public const LIMIT = 200;

    private const COLUMNS = [
        'posts' => ['ID', 'post_content'],
        'comments' => ['comment_ID', 'comment_content'],
        'term_taxonomy' => ['term_taxonomy_id', 'description'],
    ];

    /**
     * The id and text columns checked in a table, or null when the table is
     * not checked. Multisite site tables (wp_2_posts) are checked too.
     *
     * @return array{string, string}|null
     */
    public static function columns(string $table, string $prefix): ?array
    {
        if (preg_match('/^'.preg_quote($prefix, '/').'(?:\d+_)?(posts|comments|term_taxonomy)$/', $table, $m) !== 1) {
            return null;
        }

        return self::COLUMNS[$m[1]];
    }

    /**
     * One query listing every long row as "table <tab> id <tab> length".
     *
     * @param  list<string>  $tables
     */
    public static function query(array $tables, string $prefix): string
    {
        $selects = [];

        foreach ($tables as $table) {
            $columns = self::columns($table, $prefix);

            if ($columns !== null) {
                [$id, $text] = $columns;
                $selects[] = "SELECT '{$table}', `{$id}`, CHAR_LENGTH(`{$text}`) FROM `{$table}` WHERE CHAR_LENGTH(`{$text}`) > ".self::LIMIT;
            }
        }

        if ($selects === []) {
            throw new InvalidArgumentException("No posts, comments or term_taxonomy table with the prefix \"{$prefix}\" to check.");
        }

        return implode(' UNION ALL ', $selects);
    }

    /**
     * The long rows the seed did not write, one message each.
     *
     * @param  array<string, list<int>>  $seeded
     * @return list<string>
     */
    public static function violations(string $output, array $seeded): array
    {
        $violations = [];

        foreach (preg_split('/\R/', trim($output)) ?: [] as $line) {
            if ($line === '') {
                continue;
            }

            if (preg_match('/^(\w+)\t(\d+)\t(\d+)$/', $line, $m) !== 1) {
                throw new InvalidArgumentException("Unexpected prose check output: {$line}");
            }

            if (! in_array((int) $m[2], $seeded[$m[1]] ?? [], true)) {
                $violations[] = "{$m[1]} row {$m[2]}: {$m[3]} characters";
            }
        }

        return $violations;
    }

    /**
     * Reads the seeded-rows file (empty when the seed wrote nothing).
     *
     * @return array<string, list<int>>
     */
    public static function seededFromJson(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('The seeded rows file is not valid JSON: '.json_last_error_msg());
        }

        $seeded = [];

        foreach ($data as $table => $ids) {
            if (! is_array($ids)) {
                throw new InvalidArgumentException("The seeded rows file lists \"{$table}\" without a list of ids.");
            }

            $seeded[(string) $table] = array_values(array_map('intval', $ids));
        }

        return $seeded;
    }
}
