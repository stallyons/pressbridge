<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

/**
 * Keeps plugin licence data out of committed fixtures: the options deleted
 * after seeding and before the dump, and the check run on the written dump.
 */
final class LicenceScrub
{
    /**
     * Option names deleted before the dump (SQL LIKE patterns, underscores escaped).
     */
    public const OPTION_PATTERNS = ['acf\_pro\_license%', 'acf\_site\_health'];

    /**
     * Names that look like licence data, anywhere in a dump.
     */
    private const DUMP_PATTERNS = ['/acf_pro_licen[cs]e\w*/i', '/\blicen[cs]e_key\b/i'];

    public static function deleteSql(string $prefix): string
    {
        $conditions = array_map(
            static fn (string $pattern): string => "option_name LIKE '{$pattern}'",
            self::OPTION_PATTERNS
        );

        return "DELETE FROM {$prefix}options WHERE ".implode(' OR ', $conditions);
    }

    /**
     * Every distinct licence-shaped name in the dump, in order of first appearance.
     *
     * @return list<string>
     */
    public static function findInDump(string $sql): array
    {
        $found = [];

        foreach (self::DUMP_PATTERNS as $pattern) {
            if (preg_match_all($pattern, $sql, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as [$name, $offset]) {
                    $found[$offset] ??= $name;
                }
            }
        }

        ksort($found);

        return array_values(array_unique($found));
    }
}
