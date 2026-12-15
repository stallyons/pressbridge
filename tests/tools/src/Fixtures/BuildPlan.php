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

    /**
     * The branch whose committed vectors supply the $wp$ input to older branches.
     */
    public const VECTOR_SOURCE_BRANCH = '6.8';

    /**
     * build-all also builds this branch once with this table prefix.
     */
    public const PREFIXED_BUILD = ['7.1', 'xyz_'];

    /**
     * The fixed wp-config.php keys and salts of every fixture site, also
     * recorded in each hash vector file. No password hash depends on these;
     * they are recorded for later cookie and nonce tests.
     *
     * @return array<string, string>
     */
    public static function salts(): array
    {
        $salts = [];

        foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $name) {
            $salts[$name] = 'pressbridge-fixture-'.strtolower(str_replace('_', '-', $name));
        }

        return $salts;
    }

    /**
     * Password hash vector file of a branch, e.g. 6.8 => wp68.json.
     */
    public static function vectorFileName(string $branch): string
    {
        return 'wp'.str_replace('.', '', $branch).'.json';
    }

    public static function vectorPath(string $root, string $branch): string
    {
        return rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $root), '/').'/tests/fixtures/hashes/'.self::vectorFileName($branch);
    }

    /**
     * Only default-prefix builds write hash vectors: the prefix changes no hashing.
     */
    public static function writesVectors(string $prefix): bool
    {
        return $prefix === 'wp_';
    }

    /**
     * Branches before 6.8 check a $wp$ hash taken from the 6.8 vectors.
     */
    public static function needsVectorSource(string $branch): bool
    {
        return version_compare($branch, self::VECTOR_SOURCE_BRANCH, '<');
    }

    /**
     * The build-all sequence as [branch, prefix] pairs: the vector source
     * branch first, the rest in versions.json order, then the prefixed build.
     *
     * @param  list<string>  $branches
     * @return list<array{string, string}>
     */
    public static function buildAllOrder(array $branches): array
    {
        foreach ([self::VECTOR_SOURCE_BRANCH, self::PREFIXED_BUILD[0]] as $required) {
            if (! in_array($required, $branches, true)) {
                throw new InvalidArgumentException("build-all needs WordPress branch {$required} in versions.json.");
            }
        }

        $order = [[self::VECTOR_SOURCE_BRANCH, 'wp_']];

        foreach ($branches as $branch) {
            if ($branch !== self::VECTOR_SOURCE_BRANCH) {
                $order[] = [$branch, 'wp_'];
            }
        }

        $order[] = self::PREFIXED_BUILD;

        return $order;
    }

    /**
     * The wp eval-file arguments for hashes.php: the output file, then the
     * 6.8 $wp$ source file or '' when the version writes $wp$ itself, then the
     * PressBridge hash rows (tests/fixtures/build is mounted at /pressbridge).
     *
     * @return list<string>
     */
    public static function hashArgs(?string $wpSourcePath): array
    {
        return ['eval-file', '/pressbridge/hashes.php', '/tmp/hashes.json', $wpSourcePath ?? '', '/pressbridge/pressbridge-hashes.json'];
    }

    /**
     * Must-use plugins (in tests/fixtures/build/mu-plugins) installed for a
     * build: the common two, plus a profile's own (acf-pro registers its
     * ACF block type).
     *
     * @return list<string>
     */
    public static function muPlugins(?string $profile): array
    {
        $plugins = ['pressbridge-fixture.php', 'pressbridge-seeded.php'];

        if ($profile === 'acf-pro') {
            $plugins[] = 'pressbridge-acf-pro-block.php';
        }

        return $plugins;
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

    /**
     * What a fixtures:build argument names: a WordPress branch from
     * versions.json, or a profile from profiles.json.
     *
     * @return array{'branch'|'profile', string}
     */
    public static function target(string $name, VersionMap $versions, ProfileMap $profiles): array
    {
        if (in_array($name, $versions->branches(), true)) {
            return ['branch', $name];
        }

        if ($profiles->has($name)) {
            return ['profile', $name];
        }

        throw new InvalidArgumentException(
            "Unknown fixture \"{$name}\". WordPress branches: ".implode(', ', $versions->branches()).'. Profiles: '.implode(', ', $profiles->labels()).'.'
        );
    }
}
