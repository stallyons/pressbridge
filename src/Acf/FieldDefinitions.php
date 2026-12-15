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
 * Three sources, looked up in this order: the acf-field and acf-field-group
 * posts in the database (all of them loaded in one query the first time a
 * definition is needed), local JSON files from Acf::jsonPaths(), and groups
 * registered with Acf::registerFieldGroup(). A definition is an array with at
 * least "key", "name" and "type". Per type:
 *
 * - group and repeater: "sub_fields", the list of sub-field definitions
 *   (always present). Every sub-field has "parent_key", the key of the
 *   field that holds it.
 * - flexible_content: "layouts", keyed by layout key, each with "key",
 *   "name", "label" and "sub_fields". A layout sub-field has "parent_key"
 *   (the flexible field) and "parent_layout" (the layout key). In the
 *   database a sub-field names its layout in parent_layout; one whose
 *   layout is gone is dropped.
 * - clone: "clone" (the list of field and group keys), "display" (seamless
 *   or group) and "prefix_name" (0 or 1). A clone exported expanded to JSON
 *   also has "sub_fields": copies of the source fields under prefixed names.
 *   Those copies stay in the clone and are not indexed, so they never hide
 *   the source definitions. cloneFields() expands a clone one level at a
 *   time.
 *   A seamless clone is not exported at all (its fields take its place,
 *   with keys "{clone key}_{source key}" and "_clone" naming it); find()
 *   rebuilds it from them, marked EXPANDED.
 *
 * A composite key, "{clone key}_{source key}" (what ACF stores for a clone
 * inside a repeater row), resolves to the source definition. Group keys are
 * not field keys: find() never returns a group, groupFields() lists its
 * fields.
 *
 * Data that can't be read (a missing folder, a broken JSON file, a broken
 * post_content) is skipped.
 *
 * @internal used by the ACF reader and the Doctor; configure it through Acf
 */
final class FieldDefinitions
{
    /**
     * The internal key cloneFields() puts on a nested clone: the keys of the
     * clones it was reached through (outermost first).
     */
    public const CLONE_CHAIN = '_pb_clone_chain';

    /**
     * The internal key on a seamless clone rebuilt from an expanded export:
     * the export keeps its fields but not its settings, so whether it
     * prefixes names is read from its fields' names.
     */
    public const EXPANDED = '_pb_expanded';

    /** How many clones deep cloneFields() expands clones within clones. */
    public const MAX_CLONE_DEPTH = 16;

    /** @var array<string, self> keyed by "connection|prefix" */
    private static array $instances = [];

    /** @var array<string, array{fields: array<string, array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, clones: array<string, array<string, mixed>>}> local JSON indexes, keyed by folder list */
    private static array $jsonIndexes = [];

    /** @var array{fields: array<string, array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, clones: array<string, array<string, mixed>>}|null */
    private static ?array $phpIndex = null;

    private static int $phpIndexedGroups = 0;

    private static ?string $ignoredConnection = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $database = null;

    /** @var array<string, list<array<string, mixed>>> group key => top-level fields, from the database */
    private array $databaseGroups = [];

    /** @var array<string, array<string, mixed>|null> resolved composite keys (null: not a composite key) */
    private array $composites = [];

    /** The JSON folders and PHP group count the composite cache was built for. */
    private string $compositesFor = '';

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
     * The definition of a field key, or null when no source has it. A
     * composite clone key resolves to its source field (see resolveComposite()).
     *
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        return $this->field($key) ?? $this->resolveComposite($key);
    }

    /**
     * A field group's top-level fields, in order, from the first source that
     * has the group (empty when none has it).
     *
     * @return list<array<string, mixed>>
     */
    public function groupFields(string $groupKey): array
    {
        return $this->group($groupKey) ?? [];
    }

    /**
     * The source definitions a clone definition copies, one level deep: for
     * each entry of its "clone" list, that field (a field key) or that
     * group's top-level fields (a group key), in order. Unknown entries are
     * skipped.
     *
     * A clone among the sources is returned as it is (not expanded), with
     * the chain of clones it was reached through under the internal key
     * CLONE_CHAIN. Passing it back to cloneFields() expands it: a clone
     * already on that chain is left out, and so is any clone 16 clones deep.
     * The internal key is for the reader only; strip it before handing a
     * definition to user code.
     *
     * @param  array<array-key, mixed>  $clone
     * @return list<array<string, mixed>>
     */
    public function cloneFields(array $clone): array
    {
        $chain = [];

        foreach (is_array($clone[self::CLONE_CHAIN] ?? null) ? $clone[self::CLONE_CHAIN] : [] as $key) {
            $chain[] = (string) $key;
        }

        // A clone without a key still counts towards the depth.
        $key = $clone['key'] ?? null;
        $chain[] = is_string($key) ? $key : '';
        $expanded = [];

        foreach (self::cloneList($clone['clone'] ?? null) as $entry) {
            $group = $this->group($entry);
            $field = $group === null ? $this->field($entry) : null;

            foreach ($group ?? ($field === null ? [] : [$field]) as $source) {
                if ($source['type'] === 'clone') {
                    if (in_array($source['key'], $chain, true) || count($chain) >= self::MAX_CLONE_DEPTH) {
                        continue;
                    }

                    $source[self::CLONE_CHAIN] = $chain;
                }

                $expanded[] = $source;
            }
        }

        return $expanded;
    }

    /**
     * The number of distinct field keys across all sources (composite keys,
     * group keys and seamless clones rebuilt from an expanded export are
     * not counted).
     */
    public function count(): int
    {
        return count($this->database() + self::json()['fields'] + self::php()['fields']);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function field(string $key): ?array
    {
        return $this->database()[$key]
            ?? self::json()['fields'][$key]
            ?? self::php()['fields'][$key]
            ?? self::json()['clones'][$key]
            ?? self::php()['clones'][$key]
            ?? null;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function group(string $groupKey): ?array
    {
        $this->database();

        return $this->databaseGroups[$groupKey] ?? self::json()['groups'][$groupKey] ?? self::php()['groups'][$groupKey] ?? null;
    }

    /**
     * Resolves a composite key, "{clone key}_{source key}": for each
     * "_field_" in the key, left to right, when the left part is a clone
     * field and the right part a field, the right part's definition with
     * "key" set to the composite key and "parent_key" to the clone's parent
     * (none at the top level). Memoised.
     *
     * @return array<string, mixed>|null
     */
    private function resolveComposite(string $key): ?array
    {
        if (strpos($key, '_field_') === false) {
            return null;
        }

        $for = implode("\0", Acf::jsonPaths()).'|'.count(Acf::fieldGroups());

        if ($for !== $this->compositesFor) {
            $this->composites = [];
            $this->compositesFor = $for;
        }

        if (array_key_exists($key, $this->composites)) {
            return $this->composites[$key];
        }

        $resolved = null;
        $offset = 0;

        while (($position = strpos($key, '_field_', $offset)) !== false) {
            $clone = $this->field(substr($key, 0, $position));
            $source = $clone !== null && $clone['type'] === 'clone' ? $this->field(substr($key, $position + 1)) : null;

            if ($clone !== null && $source !== null) {
                $resolved = array_merge($source, ['key' => $key]);
                unset($resolved['parent_key'], $resolved['parent_layout']);

                if (is_string($clone['parent_key'] ?? null)) {
                    $resolved['parent_key'] = $clone['parent_key'];
                }

                if (is_string($clone['parent_layout'] ?? null)) {
                    $resolved['parent_layout'] = $clone['parent_layout'];
                }

                break;
            }

            $offset = $position + 1;
        }

        return $this->composites[$key] = $resolved;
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
            ->whereIn('post_type', ['acf-field', 'acf-field-group'])
            ->where('post_status', '!=', 'trash')
            ->orderBy('menu_order')
            ->orderBy('ID')
            ->get(['ID', 'post_type', 'post_parent', 'post_name', 'post_excerpt', 'post_title', 'post_content']);

        /** @var array<int, array<string, mixed>> $fields */
        $fields = [];
        /** @var array<int, list<int>> $children */
        $children = [];
        /** @var array<int, string> $groups group post ID => group key */
        $groups = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $key = $row['post_name'] ?? null;

            if (! is_string($key) || $key === '') {
                continue;
            }

            if (($row['post_type'] ?? null) === 'acf-field-group') {
                $groups[(int) $row['ID']] = $key;

                continue;
            }

            $definition = is_string($row['post_content'] ?? null) ? Serialization::maybeUnserialize($row['post_content']) : null;

            if (! is_array($definition)) {
                continue;
            }

            $id = (int) $row['ID'];
            unset($definition['parent_key'], $definition['sub_fields']);
            $fields[$id] = self::normalise(array_merge($definition, [
                'ID' => $id,
                'key' => $key,
                'name' => (string) ($row['post_excerpt'] ?? ''),
                'label' => (string) ($row['post_title'] ?? ''),
                'type' => is_string($definition['type'] ?? null) ? $definition['type'] : '',
            ]));
            $children[(int) $row['post_parent']][] = $id;
        }

        $index = [];
        $this->databaseGroups = [];

        foreach ($groups as $groupKey) {
            $this->databaseGroups[$groupKey] ??= [];
        }

        foreach ($children as $parent => $ids) {
            if (isset($fields[$parent])) {
                continue;
            }

            $list = [];

            foreach ($ids as $id) {
                $list[] = $this->indexRow($id, null, null, $fields, $children, $index, []);
            }

            if (isset($groups[$parent]) && $this->databaseGroups[$groups[$parent]] === []) {
                $this->databaseGroups[$groups[$parent]] = $list;
            }
        }

        return $this->database = $index;
    }

    /**
     * Adds a database field and, depth first, its sub-fields to the index.
     * The sub-fields of a flexible field go into the layout their
     * parent_layout names (dropped when the layout is gone).
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<int, list<int>>  $children
     * @param  array<string, array<string, mixed>>  $index
     * @param  array<int, true>  $ancestors
     * @return array<string, mixed>
     */
    private function indexRow(int $id, ?string $parentKey, ?string $parentLayout, array $fields, array $children, array &$index, array $ancestors): array
    {
        $definition = $fields[$id];
        $key = (string) $definition['key'];
        unset($definition['parent_layout']);

        if ($parentKey !== null) {
            $definition['parent_key'] = $parentKey;
        }

        if ($parentLayout !== null) {
            $definition['parent_layout'] = $parentLayout;
        }

        $ancestors[$id] = true;
        $subFields = [];
        $flexible = $definition['type'] === 'flexible_content';

        foreach ($children[$id] ?? [] as $child) {
            if (isset($ancestors[$child])) {
                continue;
            }

            $layout = $fields[$child]['parent_layout'] ?? null;

            if ($flexible && is_string($layout) && $layout !== '') {
                if (isset($definition['layouts'][$layout])) {
                    $definition['layouts'][$layout]['sub_fields'][] = $this->indexRow($child, $key, $layout, $fields, $children, $index, $ancestors);
                }

                continue;
            }

            $subFields[] = $this->indexRow($child, $key, null, $fields, $children, $index, $ancestors);
        }

        if ($subFields !== [] || self::hasSubFields($definition)) {
            $definition['sub_fields'] = $subFields;
        }

        $index[$key] ??= $definition;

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
     * @return array{fields: array<string, array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, clones: array<string, array<string, mixed>>}
     */
    private static function json(): array
    {
        $paths = Acf::jsonPaths();
        $id = implode("\0", $paths);

        if (isset(self::$jsonIndexes[$id])) {
            return self::$jsonIndexes[$id];
        }

        $groups = [];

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
                foreach (array_key_exists('fields', $decoded) ? [$decoded] : $decoded as $group) {
                    $groups[] = $group;
                }
            }
        }

        return self::$jsonIndexes[$id] = self::indexGroups($groups);
    }

    /**
     * Fields from the PHP-registered groups, indexed again when a group is added.
     *
     * @return array{fields: array<string, array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, clones: array<string, array<string, mixed>>}
     */
    private static function php(): array
    {
        $groups = Acf::fieldGroups();

        if (self::$phpIndex === null || self::$phpIndexedGroups !== count($groups)) {
            self::$phpIndex = self::indexGroups($groups);
            self::$phpIndexedGroups = count($groups);
        }

        return self::$phpIndex;
    }

    /**
     * Indexes the fields of field groups in JSON or PHP shape. The first
     * definition of a field key, and the first group of a group key, win.
     *
     * @param  array<array-key, mixed>  $groups
     * @return array{fields: array<string, array<string, mixed>>, groups: array<string, list<array<string, mixed>>>, clones: array<string, array<string, mixed>>}
     */
    private static function indexGroups(array $groups): array
    {
        $index = ['fields' => [], 'groups' => [], 'clones' => []];

        foreach ($groups as $group) {
            if (! is_array($group) || ! is_array($group['fields'] ?? null)) {
                continue;
            }

            $fields = self::indexFields($group['fields'], null, null, $index['fields'], true);
            $key = $group['key'] ?? null;

            if (is_string($key) && $key !== '') {
                $index['groups'][$key] ??= $fields;
            }
        }

        $index['clones'] = self::expandedClones($index['fields']);

        return $index;
    }

    /**
     * The seamless clones an expanded export replaced by their fields,
     * rebuilt from those fields: each field whose `_clone` names a clone K
     * and whose key is `{K}_…`, grouped by K in order, unless K has a
     * definition of its own. The rebuilt clone sits where its first field
     * does and is marked EXPANDED (its prefix setting is not exported).
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>>
     */
    private static function expandedClones(array $fields): array
    {
        $clones = [];

        foreach ($fields as $key => $field) {
            $clone = $field['_clone'] ?? null;

            if (! is_string($clone) || $clone === '' || isset($fields[$clone]) || ! str_starts_with($key, $clone.'_')) {
                continue;
            }

            if (! isset($clones[$clone])) {
                $clones[$clone] = ['key' => $clone, 'name' => '', 'type' => 'clone', 'clone' => [], 'display' => 'seamless', 'prefix_name' => 0];

                foreach (['parent_key', 'parent_layout'] as $parent) {
                    if (is_string($field[$parent] ?? null)) {
                        $clones[$clone][$parent] = $field[$parent];
                    }
                }

                $clones[$clone][self::EXPANDED] = true;
                $clones[$clone]['sub_fields'] = [];
            }

            $clones[$clone]['sub_fields'][] = $field;
        }

        return $clones;
    }

    /**
     * Normalises a list of field arrays (JSON or PHP shape) and, when
     * $register is true, adds them and their nested sub-fields and layout
     * sub-fields to the index. Entries without a string key are skipped; the
     * first definition of a key wins. The sub-fields of a clone are kept but
     * never registered.
     *
     * @param  array<array-key, mixed>  $fields
     * @param  array<string, array<string, mixed>>  $index
     * @return list<array<string, mixed>>
     */
    private static function indexFields(array $fields, ?string $parentKey, ?string $parentLayout, array &$index, bool $register): array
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
            unset($definition['parent_key'], $definition['parent_layout'], $definition['sub_fields']);

            if ($parentKey !== null) {
                $definition['parent_key'] = $parentKey;
            }

            if ($parentLayout !== null) {
                $definition['parent_layout'] = $parentLayout;
            }

            $definition = self::normalise($definition);

            if (is_array($field['sub_fields'] ?? null)) {
                $definition['sub_fields'] = self::indexFields($field['sub_fields'], $key, null, $index, $register && $definition['type'] !== 'clone');
            } elseif (self::hasSubFields($definition)) {
                $definition['sub_fields'] = [];
            }

            if ($definition['type'] === 'flexible_content') {
                $definition['layouts'] = self::indexLayouts($field['layouts'] ?? null, $key, $index, $register);
            }

            if ($register) {
                $index[$key] ??= $definition;
            }

            $list[] = $definition;
        }

        return $list;
    }

    /**
     * The layouts of a JSON or PHP flexible field, keyed by layout key (a
     * list is keyed by each layout's "key"), with their sub-fields indexed.
     *
     * @param  array<string, array<string, mixed>>  $index
     * @return array<string, array<string, mixed>>
     */
    private static function indexLayouts(mixed $layouts, string $flexibleKey, array &$index, bool $register): array
    {
        $normalised = self::layoutShells($layouts);
        $filled = [];

        foreach (is_array($layouts) ? $layouts : [] as $arrayKey => $layout) {
            $layoutKey = is_array($layout) ? self::layoutKey($arrayKey, $layout) : null;

            if ($layoutKey === null || isset($filled[$layoutKey])) {
                continue;
            }

            $filled[$layoutKey] = true;

            if (is_array($layout['sub_fields'] ?? null)) {
                $normalised[$layoutKey]['sub_fields'] = self::indexFields($layout['sub_fields'], $flexibleKey, $layoutKey, $index, $register);
            }
        }

        return $normalised;
    }

    /**
     * Layouts keyed by layout key, each with "key", "name", "label" and an
     * empty "sub_fields" list (other settings kept). Entries without a key
     * are skipped; the first layout of a key wins.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function layoutShells(mixed $layouts): array
    {
        $shells = [];

        foreach (is_array($layouts) ? $layouts : [] as $arrayKey => $layout) {
            if (! is_array($layout)) {
                continue;
            }

            $key = self::layoutKey($arrayKey, $layout);

            if ($key === null || isset($shells[$key])) {
                continue;
            }

            /** @var array<string, mixed> $shell */
            $shell = array_merge($layout, [
                'key' => $key,
                'name' => is_string($layout['name'] ?? null) ? $layout['name'] : '',
                'label' => is_string($layout['label'] ?? null) ? $layout['label'] : '',
                'sub_fields' => [],
            ]);
            $shells[$key] = $shell;
        }

        return $shells;
    }

    /**
     * @param  array<array-key, mixed>  $layout
     */
    private static function layoutKey(int|string $arrayKey, array $layout): ?string
    {
        if (is_string($layout['key'] ?? null) && $layout['key'] !== '') {
            return $layout['key'];
        }

        return is_string($arrayKey) && $arrayKey !== '' ? $arrayKey : null;
    }

    /**
     * Per-type settings every source shares: a clone's list, display and
     * prefix_name; a flexible field's layout shells (database shape). A
     * stored internal key (clone chain, path, budget, expanded mark) is
     * dropped.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private static function normalise(array $definition): array
    {
        unset($definition[self::CLONE_CHAIN], $definition[self::EXPANDED], $definition[ContainerTypes::PATH], $definition[ContainerTypes::BUDGET], $definition[ContainerTypes::ROWS]);

        if ($definition['type'] === 'clone') {
            $definition['clone'] = self::cloneList($definition['clone'] ?? null);
            $definition['display'] = ($definition['display'] ?? null) === 'group' ? 'group' : 'seamless';
            $definition['prefix_name'] = empty($definition['prefix_name']) ? 0 : 1;
        }

        if ($definition['type'] === 'flexible_content') {
            $definition['layouts'] = self::layoutShells($definition['layouts'] ?? null);
        }

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function hasSubFields(array $definition): bool
    {
        return $definition['type'] === 'group' || $definition['type'] === 'repeater';
    }

    /**
     * The string entries of a clone's "clone" setting.
     *
     * @return list<string>
     */
    private static function cloneList(mixed $list): array
    {
        $entries = [];

        foreach (is_array($list) ? $list : [] as $entry) {
            if (is_string($entry) && $entry !== '') {
                $entries[] = $entry;
            }
        }

        return $entries;
    }
}
