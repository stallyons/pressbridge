<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;
use stdClass;

/**
 * Turns the raw outputs of a fixture build into the committed files:
 * a key-sorted, pretty-printed manifest.json and an LF-only dump.sql.
 */
final class FixtureOutput
{
    /**
     * @param  array<mixed>  $manifest
     */
    public static function manifestJson(array $manifest): string
    {
        return json_encode(self::sortKeys($manifest), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @return array<mixed>
     */
    public static function decodeManifest(string $json): array
    {
        $data = self::objectsToArrays(json_decode($json));

        if (! is_array($data)) {
            throw new InvalidArgumentException('The build did not return a valid manifest: '.json_last_error_msg().'. Output starts with: '.substr($json, 0, 200));
        }

        return $data;
    }

    /**
     * One "generated" row of a hash vector file, by label.
     *
     * @return array{plain: string, hash: string}
     */
    public static function generatedVector(string $json, string $label): array
    {
        $data = json_decode($json, true);

        foreach (is_array($data) && isset($data['generated']) && is_array($data['generated']) ? $data['generated'] : [] as $row) {
            if (is_array($row) && ($row['label'] ?? null) === $label && is_string($row['plain'] ?? null) && is_string($row['hash'] ?? null)) {
                return ['plain' => $row['plain'], 'hash' => $row['hash']];
            }
        }

        throw new InvalidArgumentException("The hash vector file has no valid generated row \"{$label}\".");
    }

    /**
     * Decoded JSON objects become arrays, except empty objects: those stay
     * stdClass so they are written back as {} rather than [].
     */
    private static function objectsToArrays(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $value = get_object_vars($value);

            if ($value === []) {
                return new stdClass;
            }
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::objectsToArrays($item);
            }
        }

        return $value;
    }

    public static function dumpText(string $raw): string
    {
        if (trim($raw) === '') {
            throw new InvalidArgumentException('The database dump is empty.');
        }

        $text = str_replace("\r\n", "\n", $raw);

        return str_ends_with($text, "\n") ? $text : $text."\n";
    }

    /**
     * Folders under tests/fixtures that a profile script may not write to:
     * the builder writes those itself.
     */
    private const RESERVED_EXPORT_FOLDERS = ['build', 'hashes', 'wp'];

    /**
     * Checks a path, relative to tests/fixtures, of a file a profile script
     * exported (e.g. acf/json/group_pb_post_fields.json) and returns it.
     */
    public static function exportedFile(string $relative): string
    {
        $segment = '[A-Za-z0-9][A-Za-z0-9_.-]*';

        if (preg_match('#^'.$segment.'(/'.$segment.')+$#', $relative) !== 1
            || in_array('..', explode('/', $relative), true)
            || in_array(explode('/', $relative)[0], self::RESERVED_EXPORT_FOLDERS, true)) {
            throw new InvalidArgumentException("A profile may not export \"{$relative}\": use a path below tests/fixtures, outside ".implode('/, ', self::RESERVED_EXPORT_FOLDERS).'/.');
        }

        return $relative;
    }

    /**
     * Files already committed in the folders of a new export that the
     * export no longer contains, so they can be deleted.
     *
     * @param  list<string>  $existing
     * @param  list<string>  $written
     * @return list<string>
     */
    public static function staleExports(array $existing, array $written): array
    {
        $folders = array_unique(array_map('dirname', $written));

        return array_values(array_filter($existing, static fn (string $file): bool => in_array(dirname($file), $folders, true) && ! in_array($file, $written, true)));
    }

    public static function exportedText(string $raw): string
    {
        if (trim($raw) === '') {
            throw new InvalidArgumentException('An exported file is empty.');
        }

        $text = str_replace("\r\n", "\n", $raw);

        return str_ends_with($text, "\n") ? $text : $text."\n";
    }

    /**
     * @param  list<string>  $tables
     * @return list<string>
     */
    public static function tablesWithPrefix(array $tables, string $prefix): array
    {
        $matching = array_values(array_filter($tables, static fn (string $table): bool => str_starts_with($table, $prefix)));
        sort($matching, SORT_STRING);

        if ($matching === []) {
            throw new InvalidArgumentException("No tables start with the prefix \"{$prefix}\".");
        }

        return $matching;
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        // array_is_list() needs PHP 8.1; the tools run on 8.0.
        if ($value !== [] && array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }

        return $value;
    }
}
