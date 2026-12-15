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
     * Names that look like licence data, anywhere in a dump or output file.
     * "licence_key" / "license_key" also counts inside a longer name
     * ("my_license_key"); the bare word "license" does not.
     */
    private const DUMP_PATTERNS = ['/acf_pro_licen[cs]e\w*/i', '/\w*licen[cs]e_key\w*/i'];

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

    /**
     * The licence-shaped names in every file that will be committed (the
     * dump, the manifest, exported JSON), as "<file>: <name>".
     *
     * @param  array<string, string>  $files  contents by path
     * @return list<string>
     */
    public static function findInOutputs(array $files): array
    {
        $found = [];

        foreach ($files as $path => $text) {
            foreach (self::findInDump($text) as $name) {
                $found[] = "{$path}: {$name}";
            }
        }

        return $found;
    }
}
