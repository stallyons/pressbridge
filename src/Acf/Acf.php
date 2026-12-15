<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use InvalidArgumentException;
use Stallyons\PressBridge\Support\ContainerConfig;

/**
 * Process-wide ACF settings: field groups registered in PHP, the local JSON
 * folders, and the caches built from them.
 */
final class Acf
{
    /** @var list<array<array-key, mixed>> */
    private static array $groups = [];

    /** @var list<string> */
    private static array $jsonPaths = [];

    private static bool $enabled = true;

    /**
     * The fields of an options page, by its post_id: "options" (the
     * default) and "option" read the same rows; a custom or sub-page
     * post_id reads its own. `Acf::options()->footer_text`. The connection
     * name is optional (the one models use by default); the table prefix
     * comes from it. Keep the reader to read several fields: it loads the
     * post_id's rows in one query.
     *
     * @throws InvalidArgumentException when the post_id is empty, holds
     *                                  characters outside A-Z a-z 0-9 _ -, or names a post, term, user or
     *                                  comment (read those through $post->acf and the like)
     */
    public static function options(string $postId = 'options', ?string $connection = null): AdvancedCustomFields
    {
        return AdvancedCustomFields::forOptions($postId, $connection);
    }

    /**
     * Registers a field group in PHP, with the same array shape ACF's local
     * field groups use ("fields", each with "key", "name", "type" and, for a
     * group field, "sub_fields"). Definitions in the database and in local
     * JSON win over these for the same field key.
     *
     * @param  array<array-key, mixed>  $group
     */
    public static function registerFieldGroup(array $group): void
    {
        self::$groups[] = $group;
    }

    /**
     * The folders of ACF local JSON to read, for use without Laravel. The
     * Laravel config key pressbridge.acf.json_paths wins when it is set.
     *
     * @param  array<array-key, mixed>  $paths
     */
    public static function useJsonPaths(array $paths): void
    {
        self::$jsonPaths = self::strings($paths);
    }

    /**
     * The local JSON folders: pressbridge.acf.json_paths when it lists any,
     * else the ones given to useJsonPaths().
     *
     * @return list<string>
     */
    public static function jsonPaths(): array
    {
        $configured = ContainerConfig::repository()?->get('pressbridge.acf.json_paths');

        if (is_array($configured)) {
            $paths = self::strings($configured);

            if ($paths !== []) {
                return $paths;
            }
        }

        return self::$jsonPaths;
    }

    /**
     * Forgets the cached field definitions (long-running workers, tests), so
     * the next read sees field groups changed in the admin or in local JSON.
     * Groups registered with registerFieldGroup() stay registered.
     */
    public static function flush(): void
    {
        FieldDefinitions::forget();
    }

    /**
     * Forgets the groups registered with registerFieldGroup(), and the cached
     * definitions built from them (for tests).
     */
    public static function forgetFieldGroups(): void
    {
        self::$groups = [];
        FieldDefinitions::forget();
    }

    /**
     * Registers a custom field type, or replaces a built-in one. The caster
     * is a callable taking ($raw, $field, $owner, $reader) or the name of a
     * class implementing FieldType (resolved through the Laravel container
     * when there is one). $raw is the stored value, already unserialized,
     * or null when the field has no value row.
     */
    public static function registerType(string $type, callable|string $caster): void
    {
        Types::register($type, $caster);
    }

    /**
     * Forgets custom types and restores the built-in ones (for tests).
     */
    public static function resetTypes(): void
    {
        Types::reset();
    }

    /**
     * Whether the ACF reader is on: pressbridge.acf.enabled when the config
     * sets it (default true), else the value given to enable().
     */
    public static function enabled(): bool
    {
        $value = ContainerConfig::repository()?->get('pressbridge.acf.enabled');

        if ($value === null) {
            return self::$enabled;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * Turns the ACF reader on or off in plain PHP. With it off, reading
     * $model->acf throws AcfDisabled. In Laravel, set pressbridge.acf.enabled
     * instead: the config key wins when it is set.
     */
    public static function enable(bool $enabled): void
    {
        self::$enabled = $enabled;
    }

    /**
     * @internal
     *
     * @return list<array<array-key, mixed>>
     */
    public static function fieldGroups(): array
    {
        return self::$groups;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, static fn ($value): bool => is_string($value) && $value !== ''));
    }
}
