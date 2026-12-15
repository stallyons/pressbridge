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
 * A plugin comes from wordpress.org, or, with "source": "local" and
 * "path_env", from a local folder named by that environment variable. A
 * profile whose local folder is not available is skipped by a full build.
 *
 * @phpstan-type Plugin array{slug:string,version:string,source?:'local',path_env?:string}
 * @phpstan-type Profile array{label:string,branch:string,db:string,plugins:list<Plugin>,multisite:bool,seed:list<string>,options:array<string,mixed>}
 */
final class ProfileMap
{
    private const KEYS = ['label', 'branch', 'db', 'plugins', 'multisite', 'seed', 'options'];

    private const PLUGIN_KEYS = ['slug', 'version', 'source', 'path_env'];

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
     * The folder holding a local plugin's copy: the value of its "path_env"
     * variable when that names an existing directory; null for a
     * wordpress.org plugin, an unset variable or a missing folder.
     *
     * @param  Plugin  $plugin
     * @param  array<string, string|false>  $env  e.g. getenv()
     */
    public static function localPluginDir(array $plugin, array $env): ?string
    {
        if (($plugin['source'] ?? null) !== 'local' || ! isset($plugin['path_env'])) {
            return null;
        }

        $dir = $env[$plugin['path_env']] ?? false;

        return is_string($dir) && $dir !== '' && is_dir($dir) ? $dir : null;
    }

    /**
     * False when a local plugin of the profile has no folder to read from.
     *
     * @param  Profile  $profile
     * @param  array<string, string|false>  $env  e.g. getenv()
     */
    public static function isAvailable(array $profile, array $env): bool
    {
        foreach ($profile['plugins'] as $plugin) {
            if (($plugin['source'] ?? null) === 'local' && self::localPluginDir($plugin, $env) === null) {
                return false;
            }
        }

        return true;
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
     * @return list<Plugin>
     */
    private static function plugins(string $where, mixed $raw): array
    {
        if (! is_array($raw)) {
            throw new InvalidArgumentException("{$where} \"plugins\" must be a list.");
        }

        $plugins = [];

        foreach (array_values($raw) as $j => $plugin) {
            // A wordpress.org slug and an exact release, e.g. {"slug": "woocommerce", "version": "3.9.5"},
            // or a local copy: add "source": "local" and "path_env": "<ENV_VAR naming its folder>".
            if (! is_array($plugin)
                || array_diff(array_keys($plugin), self::PLUGIN_KEYS) !== []
                || ! isset($plugin['slug'], $plugin['version'])
                || ! is_string($plugin['slug']) || preg_match('/^[a-z0-9][a-z0-9-]*$/', $plugin['slug']) !== 1
                || ! is_string($plugin['version']) || preg_match('/^\d+(\.\d+)*$/', $plugin['version']) !== 1) {
                throw new InvalidArgumentException("{$where} plugins[{$j}] must be {\"slug\": \"<wordpress.org slug>\", \"version\": \"<exact version>\"}, optionally with \"source\": \"local\" and \"path_env\".");
            }

            $entry = ['slug' => $plugin['slug'], 'version' => $plugin['version']];

            if (array_key_exists('source', $plugin) || array_key_exists('path_env', $plugin)) {
                if (($plugin['source'] ?? null) !== 'local') {
                    throw new InvalidArgumentException("{$where} plugins[{$j}] \"source\" must be \"local\", given together with \"path_env\".");
                }

                if (! isset($plugin['path_env']) || ! is_string($plugin['path_env']) || preg_match('/^[A-Z][A-Z0-9_]*$/', $plugin['path_env']) !== 1) {
                    throw new InvalidArgumentException("{$where} plugins[{$j}] with \"source\": \"local\" needs \"path_env\": the name of an environment variable (e.g. PRESSBRIDGE_ACF_PRO_DIR) holding the plugin folder.");
                }

                $entry['source'] = 'local';
                $entry['path_env'] = $plugin['path_env'];
            }

            $plugins[] = $entry;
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
