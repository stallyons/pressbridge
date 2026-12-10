<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Support\PrefixedConnections;
use Stallyons\PressBridge\Support\Serialization;

/**
 * ACF field definitions by field key, for one connection and table prefix.
 *
 * Three sources, looked up in this order: the acf-field posts in the database
 * (all of them loaded in one query the first time a definition is needed),
 * local JSON files from Acf::jsonPaths(), and groups registered with
 * Acf::registerFieldGroup(). A definition is an array with at least "key",
 * "name" and "type". A group field also has "sub_fields", the list of its
 * sub-field definitions, and every sub-field has "parent_key", the key of the
 * field that holds it.
 *
 * Data that can't be read (a missing folder, a broken JSON file, a broken
 * post_content) is skipped.
 *
 * @internal used by the ACF reader and the Doctor; configure it through Acf
 */
final class FieldDefinitions
{
    /** @var array<string, self> keyed by "connection|prefix" */
    private static array $instances = [];

    /** @var array<string, array<string, array<string, mixed>>> local JSON indexes, keyed by folder list */
    private static array $jsonIndexes = [];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $phpIndex = null;

    private static int $phpIndexedGroups = 0;

    private static ?string $ignoredConnection = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $database = null;

    private function __construct(private Model $model) {}

    /**
     * The definitions for the model's connection and table prefix (one
     * instance per pair, kept until Acf::flush()).
     */
    public static function forModel(Model $model): self
    {
        $id = (string) $model->getConnectionName().'|'.$model->getTablePrefix();

        return self::$instances[$id] ??= new self($model);
    }

    /**
     * Skips the database source for a connection (null: for none), so only
     * local JSON and PHP groups are read.
     *
     * @internal for tests
     */
    public static function ignoreDatabaseFor(?string $connection): void
    {
        self::$ignoredConnection = $connection;
        self::forget();
    }

    /**
     * @internal Acf::flush() is the public way in
     */
    public static function forget(): void
    {
        self::$instances = [];
        self::$jsonIndexes = [];
        self::$phpIndex = null;
        self::$phpIndexedGroups = 0;
    }

    /**
     * The definition of a field key, or null when no source has it.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        return $this->database()[$key] ?? self::json()[$key] ?? self::php()[$key] ?? null;
    }

    /**
     * The number of distinct field keys across all sources.
     */
    public function count(): int
    {
        return count($this->database() + self::json() + self::php());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function database(): array
    {
        if ($this->database !== null) {
            return $this->database;
        }

        $connection = $this->model->getConnectionName();

        if (self::$ignoredConnection !== null && self::$ignoredConnection === $connection) {
            return $this->database = [];
        }

        $rows = $this->query()
            ->from('posts')
            ->where('post_type', 'acf-field')
            ->where('post_status', '!=', 'trash')
            ->orderBy('menu_order')
            ->orderBy('ID')
            ->get(['ID', 'post_parent', 'post_name', 'post_excerpt', 'post_title', 'post_content']);

        /** @var array<int, array<string, mixed>> $fields */
        $fields = [];
        /** @var array<int, list<int>> $children */
        $children = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $definition = is_string($row['post_content'] ?? null) ? Serialization::maybeUnserialize($row['post_content']) : null;
            $key = $row['post_name'] ?? null;

            if (! is_array($definition) || ! is_string($key) || $key === '') {
                continue;
            }

            $id = (int) $row['ID'];
            unset($definition['parent_key'], $definition['sub_fields']);
            $fields[$id] = array_merge($definition, [
                'ID' => $id,
                'key' => $key,
                'name' => (string) ($row['post_excerpt'] ?? ''),
                'label' => (string) ($row['post_title'] ?? ''),
                'type' => is_string($definition['type'] ?? null) ? $definition['type'] : '',
            ]);
            $children[(int) $row['post_parent']][] = $id;
        }

        $index = [];

        foreach ($children as $parent => $ids) {
            if (isset($fields[$parent])) {
                continue;
            }

            foreach ($ids as $id) {
                $this->indexRow($id, null, $fields, $children, $index, []);
            }
        }

        return $this->database = $index;
    }

    /**
     * Adds a database field and, depth first, its sub-fields to the index.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, list<int>>  $children
     * @param  array<string, array<string, mixed>>  $index
     * @param  array<int, true>  $ancestors
     * @return array<string, mixed>
     */
    private function indexRow(int $id, ?string $parentKey, array $fields, array $children, array &$index, array $ancestors): array
    {
        $definition = $fields[$id];

        if ($parentKey !== null) {
            $definition['parent_key'] = $parentKey;
        }

        $ancestors[$id] = true;
        $subFields = [];

        foreach ($children[$id] ?? [] as $child) {
            if (! isset($ancestors[$child])) {
                $subFields[] = $this->indexRow($child, (string) $definition['key'], $fields, $children, $index, $ancestors);
            }
        }

        if ($subFields !== [] || $definition['type'] === 'group') {
            $definition['sub_fields'] = $subFields;
        }

        $index[(string) $definition['key']] ??= $definition;

        return $definition;
    }

    private function query(): QueryBuilder
    {
        $connection = $this->model->getConnection();
        $prefix = $this->model->getTablePrefix();

        if ($prefix === $connection->getTablePrefix()) {
            return $connection->query();
        }

        return new QueryBuilder($connection, PrefixedConnections::grammar($connection, $prefix), $connection->getPostProcessor());
    }

    /**
     * Fields from the local JSON folders, read once per folder list. A file
     * holds one field group or a list of them.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function json(): array
    {
        $paths = Acf::jsonPaths();
        $id = implode("\0", $paths);

        if (isset(self::$jsonIndexes[$id])) {
            return self::$jsonIndexes[$id];
        }

        $index = [];

        foreach ($paths as $path) {
            $files = is_dir($path) ? glob(rtrim($path, '/\\').'/*.json') : false;

            foreach ($files === false ? [] : $files as $file) {
                $contents = is_file($file) && is_readable($file) ? @file_get_contents($file) : false;
                $decoded = is_string($contents) ? json_decode($contents, true) : null;

                if (! is_array($decoded)) {
                    continue;
                }

                // One group per file (acf-json folders), or a list of groups
                // (a file from ACF's Tools export).
                $groups = array_key_exists('fields', $decoded) ? [$decoded] : $decoded;

                foreach ($groups as $group) {
                    if (is_array($group) && is_array($group['fields'] ?? null)) {
                        self::indexFields($group['fields'], null, $index);
                    }
                }
            }
        }

        return self::$jsonIndexes[$id] = $index;
    }

    /**
     * Fields from the PHP-registered groups, indexed again when a group is added.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function php(): array
    {
        $groups = Acf::fieldGroups();

        if (self::$phpIndex === null || self::$phpIndexedGroups !== count($groups)) {
            $index = [];

            foreach ($groups as $group) {
                if (is_array($group['fields'] ?? null)) {
                    self::indexFields($group['fields'], null, $index);
                }
            }

            self::$phpIndex = $index;
            self::$phpIndexedGroups = count($groups);
        }

        return self::$phpIndex;
    }

    /**
     * Normalises a list of field arrays (JSON or PHP shape) and adds them and
     * their nested sub_fields to the index. Entries without a string key are
     * skipped; the first definition of a key wins.
     *
     * @param  array<array-key, mixed>  $fields
     * @param  array<string, array<string, mixed>>  $index
     * @return list<array<string, mixed>>
     */
    private static function indexFields(array $fields, ?string $parentKey, array &$index): array
    {
        $list = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['key'] ?? null) || $field['key'] === '') {
                continue;
            }

            /** @var array<string, mixed> $definition */
            $definition = $field;
            $key = $field['key'];
            $definition['name'] = is_string($field['name'] ?? null) ? $field['name'] : '';
            $definition['type'] = is_string($field['type'] ?? null) ? $field['type'] : '';
            unset($definition['parent_key']);

            if ($parentKey !== null) {
                $definition['parent_key'] = $parentKey;
            }

            if (is_array($field['sub_fields'] ?? null)) {
                $definition['sub_fields'] = self::indexFields($field['sub_fields'], $key, $index);
            } elseif ($definition['type'] === 'group') {
                $definition['sub_fields'] = [];
            } else {
                unset($definition['sub_fields']);
            }

            $index[$key] ??= $definition;
            $list[] = $definition;
        }

        return $list;
    }
}
