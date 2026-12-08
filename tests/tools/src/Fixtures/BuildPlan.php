<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;

/**
 * Naming rules for one fixture build: label, database and output folder.
 */
final class BuildPlan
{
    public static function label(string $branch, string $prefix): string
    {
        return $prefix === 'wp_' ? $branch : $branch.'-'.rtrim($prefix, '_');
    }

    public static function databaseName(string $label): string
    {
        $name = 'pressbridge_'.preg_replace('/[^a-z0-9]+/', '_', strtolower($label));

        if (strlen($name) > 64) {
            throw new InvalidArgumentException("Database name \"{$name}\" is longer than MySQL's 64-character limit.");
        }

        return $name;
    }

    public static function outputDir(string $root, string $label): string
    {
        return rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $root), '/').'/tests/fixtures/wp/'.$label;
    }

    public static function validatePrefix(string $prefix): void
    {
        if (preg_match('/^[a-z0-9_]+_$/', $prefix) !== 1) {
            throw new InvalidArgumentException(
                "Invalid table prefix \"{$prefix}\": use lowercase letters, digits and underscores, ending in an underscore (e.g. wp_)."
            );
        }
    }

    /**
     * The Compose service (tests/docker/compose.yml) for a versions.json "db" value.
     */
    public static function dbService(string $db): string
    {
        $services = ['mysql:5.7' => 'mysql57', 'mysql:8.4' => 'mysql84'];

        if (! isset($services[$db])) {
            throw new InvalidArgumentException("Unsupported fixture database \"{$db}\". Use one of: ".implode(', ', array_keys($services)).'.');
        }

        return $services[$db];
    }
}
