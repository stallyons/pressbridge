<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;

/**
 * Fixture profiles (tests/fixtures/build/profiles.json): named builds on top
 * of a WordPress branch from versions.json, with pinned plugins, an optional
 * multisite network, option overrides and extra in-WordPress seed scripts.
 *
 * A profile uses its branch's WordPress, PHP and WP-CLI, and the branch's
 * database unless it sets "db". Profiles write no password hash vectors.
 *
 * @phpstan-type Profile array{label:string,branch:string,db:string,plugins:list<array{slug:string,version:string}>,multisite:bool,seed:list<string>,options:array<string,mixed>}
 */
final class ProfileMap
{
    private const KEYS = ['label', 'branch', 'db', 'plugins', 'multisite', 'seed', 'options'];

    /**
     * @param  array<string, Profile>  $profiles
     */
    private function __construct(private array $profiles) {}

    /**
     * @param  VersionMap|null  $versions  checks each branch, rejects labels equal to a branch, and supplies the branch's db
     */
    public static function fromJson(string $json, ?VersionMap $versions = null): self
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! isset($data['profiles']) || ! is_array($data['profiles'])) {
            throw new InvalidArgumentException('profiles.json must be an object with a "profiles" list: '.json_last_error_msg());
        }

        $profiles = [];

        foreach (array_values($data['profiles']) as $i => $raw) {
            $profile = self::profile($i, $raw, $versions);

            if (isset($profiles[$profile['label']])) {
                throw new InvalidArgumentException("Duplicate profile label \"{$profile['label']}\" in profiles.json.");
            }

            $profiles[$profile['label']] = $profile;
        }

        return new self($profiles);
    }

    public function has(string $label): bool
    {
        return isset($this->profiles[$label]);
    }

    /**
     * @return Profile
     */
    public function get(string $label): array
    {
        if (! isset($this->profiles[$label])) {
            throw new InvalidArgumentException(
                "Unknown fixture profile \"{$label}\". Known: ".implode(', ', $this->labels()).'.'
            );
        }

        return $this->profiles[$label];
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        return array_map('strval', array_keys($this->profiles));
    }

    /**
     * @return Profile
     */
    private static function profile(int $i, mixed $raw, ?VersionMap $versions): array
    {
        $where = "profiles.json profiles[{$i}]";

        if (! is_array($raw)) {
            throw new InvalidArgumentException("{$where} must be an object.");
        }

        foreach (array_keys($raw) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new InvalidArgumentException("{$where} has an unknown key \"{$key}\". Allowed: ".implode(', ', self::KEYS).'.');
            }
        }

        foreach (['label', 'branch'] as $key) {
            if (! isset($raw[$key]) || ! is_string($raw[$key])) {
                throw new InvalidArgumentException("{$where} is missing \"{$key}\".");
            }
        }

        $label = $raw['label'];
        $branch = $raw['branch'];

        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $label) !== 1) {
            throw new InvalidArgumentException("Invalid profile label \"{$label}\" in {$where}: use lowercase letters, digits and dashes, starting with a letter or digit.");
        }

        if ($versions !== null) {
            if (in_array($label, $versions->branches(), true)) {
                throw new InvalidArgumentException("Profile label \"{$label}\" collides with a WordPress branch in versions.json.");
            }

            $branchDb = $versions->get($branch)['db'];
        }

        if (isset($raw['db'])) {
            if (! is_string($raw['db']) || $raw['db'] === '') {
                throw new InvalidArgumentException("{$where} \"db\" must be a non-empty string.");
            }

            $db = $raw['db'];
        } elseif (isset($branchDb)) {
            $db = $branchDb;
        } else {
            throw new InvalidArgumentException("{$where} has no \"db\", and no versions.json was given to take the branch's from.");
        }

        $multisite = $raw['multisite'] ?? false;

        if (! is_bool($multisite)) {
            throw new InvalidArgumentException("{$where} \"multisite\" must be true or false.");
        }

        $options = $raw['options'] ?? [];

        if (! is_array($options) || ($options !== [] && array_keys($options) === range(0, count($options) - 1))) {
            throw new InvalidArgumentException("{$where} \"options\" must be an object of option name => value.");
        }

        /** @var array<string, mixed> $options */
        return [
            'label' => $label,
            'branch' => $branch,
            'db' => $db,
            'plugins' => self::plugins($where, $raw['plugins'] ?? []),
            'multisite' => $multisite,
            'seed' => self::seed($where, $raw['seed'] ?? []),
            'options' => $options,
        ];
    }

    /**
     * @return list<array{slug:string,version:string}>
     */
    private static function plugins(string $where, mixed $raw): array
    {
        if (! is_array($raw)) {
            throw new InvalidArgumentException("{$where} \"plugins\" must be a list.");
        }

        $plugins = [];

        foreach (array_values($raw) as $j => $plugin) {
            // A wordpress.org slug and an exact release, e.g. {"slug": "woocommerce", "version": "3.9.5"}.
            if (! is_array($plugin)
                || ! isset($plugin['slug'], $plugin['version'])
                || ! is_string($plugin['slug']) || preg_match('/^[a-z0-9][a-z0-9-]*$/', $plugin['slug']) !== 1
                || ! is_string($plugin['version']) || preg_match('/^\d+(\.\d+)*$/', $plugin['version']) !== 1) {
                throw new InvalidArgumentException("{$where} plugins[{$j}] must be {\"slug\": \"<wordpress.org slug>\", \"version\": \"<exact version>\"}.");
            }

            $plugins[] = ['slug' => $plugin['slug'], 'version' => $plugin['version']];
        }

        return $plugins;
    }

    /**
     * @return list<string>
     */
    private static function seed(string $where, mixed $raw): array
    {
        if (! is_array($raw)) {
            throw new InvalidArgumentException("{$where} \"seed\" must be a list.");
        }

        $seed = [];

        foreach (array_values($raw) as $j => $script) {
            if (! is_string($script) || preg_match('#^profiles/[a-z0-9][a-z0-9-]*\.php$#', $script) !== 1) {
                throw new InvalidArgumentException("{$where} seed[{$j}] must be a script in tests/fixtures/build/profiles/, e.g. \"profiles/multisite.php\".");
            }

            $seed[] = $script;
        }

        return $seed;
    }
}
