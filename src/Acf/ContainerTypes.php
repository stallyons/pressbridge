<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Support\Prefetch;
use Stallyons\PressBridge\Acf\Value\Deferred;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Model as PressBridgeModel;

/**
 * The casters of the ACF types that hold other fields' values in rows of
 * their own (repeater, flexible content) or copy other fields (clone), and
 * the sub-value resolution they share with groups; and the gallery's
 * caster, a Collection of attachments.
 *
 * A sub-field's value is stored under its full storage name: the container's
 * storage name, the row index and the sub-field name (`team_0_name`; a
 * nested repeater's rows are `team_0_skills_1_label`). Its definition comes
 * from the reference row of that name, else from the sub-field definition
 * the container holds.
 *
 * A clone's fields are stored under `{clone}_{source}` when the clone
 * prefixes names, else under the source name in the container the clone
 * sits in (`{path}{source}`). A seamless clone inside a row or group puts
 * its fields straight into it. A clone that reaches itself again, through
 * other clones or through containers, stops there; the containers a clone
 * copies are built when they are read.
 *
 * @internal
 */
final class ContainerTypes
{
    /**
     * The internal definition key holding the storage path a container
     * sits in ('' at the top level, `{repeater}_{i}_` in a row). Registered
     * casters never see it.
     */
    public const PATH = '_pb_path';

    /**
     * The internal definition key holding the ExpansionBudget shared by
     * everything read within one field value (the clones and containers it
     * reaches, including those built later when read). Registered casters
     * never see it.
     */
    public const BUDGET = '_pb_budget';

    /**
     * The internal definition key holding the row budget shared by every
     * repeater within one field value: in all, they build no more rows
     * than the store holds, so corrupt counts nested in each other can't
     * multiply. Stored rows always cover it: each row a repeater really
     * has stores at least one value. Registered casters never see it.
     */
    public const ROWS = '_pb_rows';

    /** The types whose rows are named after the field's full storage name. */
    private const NAMED = ['group', 'repeater', 'flexible_content', 'clone'];

    /** How deep containers may nest before the stored value is returned as is. */
    private const MAX_DEPTH = 32;

    /**
     * How many clones within clones one field value expands, beyond one
     * per stored row. Clones reached through no other clone don't count:
     * there are only as many of those as stored rows allow.
     */
    private const MAX_EXPANSIONS = 256;

    private static int $depth = 0;

    /**
     * @return array<string, callable>
     */
    public static function casters(): array
    {
        return [
            'repeater' => static fn (mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed => self::nested(
                $raw,
                static fn (): Collection => self::repeater($raw, $field, $owner, $reader)
            ),
            'flexible_content' => static fn (mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed => self::nested(
                $raw,
                static fn (): Collection => self::flexible($raw, $field, $owner, $reader)
            ),
            'clone' => static fn (mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed => self::nested(
                $raw,
                static fn (): Group => self::cloned($field, $owner, $reader)
            ),
            'gallery' => static fn (mixed $raw, ?array $field, Model $owner): Gallery => self::gallery($raw, $owner),
        ];
    }

    /**
     * Queues in $into the object targets (attachments, posts, terms, users)
     * that casting this container value builds now: in its rows, layouts
     * and group sub-fields at any depth, and in the fields of the clones
     * it splices in. Reads the stored values only; builds nothing.
     *
     * What a clone defers (a container among its source fields, built when
     * it is read) is left out: it is built after this read, and its
     * targets are looked up then. The walk has its own depth limit and
     * clone budget, the same limits the cast has.
     *
     * @param  array<array-key, mixed>  $definition  the container's definition as read by $storageName
     */
    public static function collectIds(array $definition, string $storageName, AdvancedCustomFields $reader, Prefetch $into): void
    {
        $path = $definition[self::PATH] ?? null;
        $budget = new ExpansionBudget(self::MAX_EXPANSIONS, $reader->store());
        $rows = new ExpansionBudget(0, $reader->store());

        self::collectValue($definition, $storageName, is_string($path) ? $path : '', $reader, $into, $budget, $rows, 0);
    }

    /**
     * @param  array<array-key, mixed>  $definition
     */
    private static function collectValue(array $definition, string $storageName, string $parentPath, AdvancedCustomFields $reader, Prefetch $into, ExpansionBudget $budget, ExpansionBudget $rows, int $depth): void
    {
        $type = $definition['type'] ?? null;

        if (! is_string($type) || ! Types::isBuiltIn($type)) {
            return;
        }

        // Only object types read the stored value here: a row of plain
        // fields costs the walk one lookup per field, its reference row.
        if (ObjectTypes::targets($type, null) !== null) {
            $targets = ObjectTypes::targets($type, $reader->raw($storageName));

            if ($targets !== null) {
                $into->add($targets[0], $targets[1]);
            }

            return;
        }

        if (! self::isNamed($type) || $depth >= self::MAX_DEPTH) {
            return;
        }

        if ($type === 'clone') {
            self::collectClone($definition, $storageName, $parentPath, $reader, $into, $budget, $rows, $depth + 1);

            return;
        }

        foreach (self::rowPaths($type, $definition, $storageName, $reader, $rows) as [$rowPath, $subFields]) {
            self::collectRow($subFields, $rowPath, $reader, $into, $budget, $rows, $depth + 1);
        }
    }

    /**
     * The rows a group, repeater or flexible value builds from its
     * definition, as [row path, sub-fields] pairs.
     *
     * @param  array<array-key, mixed>  $definition
     * @return list<array{string, array<array-key, mixed>}>
     */
    private static function rowPaths(string $type, array $definition, string $name, AdvancedCustomFields $reader, ExpansionBudget $budget): array
    {
        if ($type === 'group') {
            return is_array($definition['sub_fields'] ?? null) ? [[$name.'_', $definition['sub_fields']]] : [];
        }

        $rows = [];

        if ($type === 'repeater' && is_array($definition['sub_fields'] ?? null)) {
            $count = self::rowCount($reader->raw($name), $budget);

            for ($i = 0; $i < $count; $i++) {
                $rows[] = ["{$name}_{$i}_", $definition['sub_fields']];
            }
        }

        if ($type === 'flexible_content' && is_array($definition['layouts'] ?? null)) {
            $hidden = self::hiddenRows($reader->raw('_'.$name.'_layout_meta'));

            foreach (array_diff_key(self::layoutList($reader->raw($name)), $hidden) as $i => $layoutName) {
                $subFields = self::layoutSubFields($definition['layouts'], $layoutName);

                if ($subFields !== null) {
                    $rows[] = ["{$name}_{$i}_", $subFields];
                }
            }
        }

        return $rows;
    }

    /**
     * The targets of one row's sub-fields, as rowValues() reads them.
     *
     * @param  array<array-key, mixed>  $subFields
     */
    private static function collectRow(array $subFields, string $rowPath, AdvancedCustomFields $reader, Prefetch $into, ExpansionBudget $budget, ExpansionBudget $rows, int $depth): void
    {
        foreach ($subFields as $sub) {
            $name = is_array($sub) ? ($sub['name'] ?? null) : null;

            if (! is_array($sub) || ! is_string($name) || $name === '') {
                continue;
            }

            if (self::isSeamless($sub)) {
                self::collectClone($sub, $rowPath.$name, $rowPath, $reader, $into, $budget, $rows, $depth);

                continue;
            }

            self::collectValue($reader->definition($rowPath.$name) ?? $sub, $rowPath.$name, $rowPath, $reader, $into, $budget, $rows, $depth);
        }
    }

    /**
     * The targets of a clone's fields that cloneValues() builds at once:
     * its object source fields (by the source's type) and the seamless
     * clones it splices in. Each clone reached through another clone
     * spends from $budget.
     *
     * @param  array<array-key, mixed>  $clone
     */
    private static function collectClone(array $clone, string $storageName, string $path, AdvancedCustomFields $reader, Prefetch $into, ExpansionBudget $budget, ExpansionBudget $rows, int $depth): void
    {
        if ($depth >= self::MAX_DEPTH || self::isCycle($clone) || (self::chain($clone) !== [] && ! $budget->spend())) {
            return;
        }

        $prefixed = self::prefixesNames($clone, $storageName, $path);
        $base = $prefixed ? $storageName.'_' : $path;
        $key = $clone['key'] ?? null;
        $chain = array_merge(self::chain($clone), [is_string($key) ? $key : '']);

        foreach (self::cloneSources($clone, $storageName, $path, $prefixed, $reader->owner()) as [$name, $source]) {
            $type = $source['type'] ?? null;

            if (self::isSeamless($source)) {
                if (! isset($source[FieldDefinitions::CLONE_CHAIN])) {
                    $source[FieldDefinitions::CLONE_CHAIN] = $chain;
                }

                self::collectClone($source, $base.$name, $base, $reader, $into, $budget, $rows, $depth + 1);
            } elseif (is_string($type) && ObjectTypes::targets($type, null) !== null) {
                // Only object sources touch the store here: a clone of
                // many plain fields costs the walk no reads.
                self::collectValue($reader->definition($base.$name) ?? $source, $base.$name, $base, $reader, $into, $budget, $rows, $depth);
            }
        }
    }

    /**
     * The gallery's attachments in stored order, missing ones skipped: an
     * Image for an image (`image/*` MIME type), a File for anything else.
     */
    private static function gallery(mixed $raw, Model $owner): Gallery
    {
        $items = [];

        foreach (ObjectTypes::attachments($owner, $raw) as $attachment) {
            $mime = $attachment->getAttribute('post_mime_type');

            $items[] = is_string($mime) && str_starts_with(strtolower($mime), 'image/')
                ? new Image($attachment)
                : new File($attachment);
        }

        return new Gallery($items);
    }

    /**
     * A container's definition as read by $storageName: `name` set to it
     * and, unless it has one, the path it sits in: what $storageName holds
     * before the definition's own name (`team_0_` for `team_0_card` named
     * `card`), else ''.
     *
     * @param  array<array-key, mixed>  $definition
     * @return array<array-key, mixed>
     */
    public static function readAs(array $definition, string $storageName): array
    {
        if (! is_string($definition[self::PATH] ?? null)) {
            $own = $definition['name'] ?? null;
            $definition[self::PATH] = is_string($own) && $own !== '' && str_ends_with($storageName, '_'.$own)
                ? substr($storageName, 0, -strlen($own))
                : '';
        }

        $definition['name'] = $storageName;

        return $definition;
    }

    /**
     * Whether a value of this type reads rows named after its own storage name.
     */
    public static function isNamed(string $type): bool
    {
        return in_array($type, self::NAMED, true);
    }

    /**
     * The typed value of a sub-field stored under $storageName. Its
     * definition is the one its reference row names, else $sub. A container
     * sub-field is cast with `name` = $storageName, the path it sits in, and
     * the clone chain and expansion budget $sub carries.
     *
     * @param  array<array-key, mixed>  $sub  the sub-field definition the container holds
     */
    public static function subValue(string $storageName, array $sub, Model $owner, AdvancedCustomFields $reader, string $parentPath): mixed
    {
        $definition = $reader->definition($storageName) ?? $sub;
        $type = $definition['type'] ?? null;
        $raw = $reader->raw($storageName);

        if (! is_string($type) || $type === '') {
            return $raw;
        }

        if (self::isNamed($type)) {
            $definition['name'] = $storageName;
            $definition[self::PATH] = $parentPath;
            $definition = self::carry($sub, $definition);
        }

        return Types::cast($type, $raw, $definition, $owner, $reader);
    }

    /**
     * One row's values by sub-field name: each sub-field read at
     * `{$rowPath}{name}`, except that a seamless clone puts its fields in
     * the row by their source names. A container in the row carries the
     * clone chain and expansion budget of the container holding the row
     * (a new budget when it has none: the start of a field value).
     *
     * @param  array<array-key, mixed>  $subFields
     * @param  array<array-key, mixed>  $container  the definition of the container holding the row
     * @return array<string, mixed>
     */
    public static function rowValues(array $subFields, string $rowPath, Model $owner, AdvancedCustomFields $reader, array $container = []): array
    {
        $container = self::withBudget($container, $reader);
        $values = [];
        $spliced = [];

        foreach ($subFields as $sub) {
            $name = is_array($sub) ? ($sub['name'] ?? null) : null;

            if (! is_array($sub) || ! is_string($name) || $name === '') {
                continue;
            }

            if (is_string($sub['type'] ?? null) && self::isNamed($sub['type'])) {
                $sub = self::carry($container, $sub);
            }

            if (self::isSeamless($sub)) {
                $values = self::splice($values, $sub, $name, $rowPath, $owner, $reader, $spliced);

                continue;
            }

            $values[$name] = self::subValue($rowPath.$name, $sub, $owner, $reader, $rowPath);
        }

        return $values;
    }

    /**
     * The clone chain a container's definition carries (none outside clones).
     *
     * @param  array<array-key, mixed>|null  $field
     * @return list<string>
     */
    private static function chain(?array $field): array
    {
        $chain = [];

        foreach (is_array($field[FieldDefinitions::CLONE_CHAIN] ?? null) ? $field[FieldDefinitions::CLONE_CHAIN] : [] as $key) {
            if (is_string($key)) {
                $chain[] = $key;
            }
        }

        return $chain;
    }

    /**
     * The definition with an expansion budget and a row budget: those it
     * carries, else new ones for a field value starting here
     * (MAX_EXPANSIONS plus the number of stored rows, and the number of
     * stored rows). The store is counted only when a budget is spent.
     *
     * @param  array<array-key, mixed>  $definition
     * @return array<array-key, mixed>
     */
    private static function withBudget(array $definition, AdvancedCustomFields $reader): array
    {
        if (! ($definition[self::BUDGET] ?? null) instanceof ExpansionBudget) {
            $definition[self::BUDGET] = new ExpansionBudget(self::MAX_EXPANSIONS, $reader->store());
        }

        if (! ($definition[self::ROWS] ?? null) instanceof ExpansionBudget) {
            $definition[self::ROWS] = new ExpansionBudget(0, $reader->store());
        }

        return $definition;
    }

    /**
     * The row budget the definition carries.
     *
     * @param  array<array-key, mixed>  $definition  a definition from withBudget()
     */
    private static function rowBudget(array $definition): ExpansionBudget
    {
        $rows = $definition[self::ROWS] ?? null;

        return $rows instanceof ExpansionBudget ? $rows : new ExpansionBudget(0);
    }

    /**
     * $to with the clone chain, expansion budget and row budget $from carries.
     *
     * @param  array<array-key, mixed>  $from
     * @param  array<array-key, mixed>  $to
     * @return array<array-key, mixed>
     */
    private static function carry(array $from, array $to): array
    {
        if (is_array($from[FieldDefinitions::CLONE_CHAIN] ?? null)) {
            $to[FieldDefinitions::CLONE_CHAIN] = $from[FieldDefinitions::CLONE_CHAIN];
        }

        if (($from[self::BUDGET] ?? null) instanceof ExpansionBudget) {
            $to[self::BUDGET] = $from[self::BUDGET];
        }

        if (($from[self::ROWS] ?? null) instanceof ExpansionBudget) {
            $to[self::ROWS] = $from[self::ROWS];
        }

        return $to;
    }

    /**
     * The number of rows a stored count stands for: a whole number (an int
     * or a string of digits), else 0; never more than the row budget of the
     * value has left (spent here), so a corrupt count can't loop and
     * corrupt counts nested in each other can't multiply.
     */
    public static function rowCount(mixed $raw, ExpansionBudget $rows): int
    {
        if (is_int($raw)) {
            $count = max($raw, 0);
        } elseif (is_string($raw) && preg_match('/\A\d+\z/', $raw) === 1) {
            // A count past PHP_INT_MAX converts to PHP_INT_MAX.
            $count = (int) $raw;
        } else {
            $count = 0;
        }

        return $count === 0 ? 0 : $rows->take($count);
    }

    /**
     * The value $cast builds, one container level deeper; past MAX_DEPTH
     * levels (repeaters, flexible content and groups counted together), the
     * stored value.
     *
     * @param  callable(): mixed  $cast
     */
    public static function nested(mixed $raw, callable $cast): mixed
    {
        if (self::$depth >= self::MAX_DEPTH) {
            return $raw;
        }

        self::$depth++;

        try {
            return $cast();
        } finally {
            self::$depth--;
        }
    }

    /**
     * The repeater's rows 0..n-1, n from the stored count. With a definition,
     * each row holds its sub-fields; without one, each value under
     * `{name}_{i}_` that has a reference row, keyed by the rest of its name.
     *
     * @param  array<array-key, mixed>|null  $field
     * @return Collection<int, Row>
     */
    private static function repeater(mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): Collection
    {
        $name = $field['name'] ?? null;

        if (! is_string($name) || $name === '') {
            return new Collection;
        }

        $field = self::withBudget($field ?? [], $reader);
        $count = self::rowCount($raw, self::rowBudget($field));

        if ($count === 0) {
            return new Collection;
        }

        $subFields = $field['sub_fields'] ?? null;
        $rows = [];

        if (is_array($subFields)) {
            for ($i = 0; $i < $count; $i++) {
                $rows[$i] = new Row(self::rowValues($subFields, "{$name}_{$i}_", $owner, $reader, $field), $i);
            }

            return new Collection($rows);
        }

        foreach (self::storedRows($name, range(0, $count - 1), $owner, $reader) as $i => $row) {
            $rows[$i] = new Row($row, $i);
        }

        return new Collection($rows);
    }

    /**
     * The flexible field's layouts, keyed by stored row index: one per
     * name in the stored layout list, except the rows hidden in the admin.
     * A layout the definition holds gets its sub-fields' values; a layout
     * it doesn't (deleted since) keeps only its name. Without any layouts
     * in the definition, each layout holds the values under `{name}_{i}_`
     * that have a reference row, keyed by the rest of their name.
     *
     * @param  array<array-key, mixed>|null  $field
     * @return Collection<int, Layout>
     */
    private static function flexible(mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): Collection
    {
        $name = $field['name'] ?? null;

        if (! is_string($name) || $name === '') {
            return new Collection;
        }

        $hidden = self::hiddenRows($reader->raw('_'.$name.'_layout_meta'));
        $names = array_diff_key(self::layoutList($raw), $hidden);

        if ($names === []) {
            return new Collection;
        }

        $layouts = $field['layouts'] ?? null;
        $rows = [];

        if (is_array($layouts)) {
            $field = self::withBudget($field ?? [], $reader);

            foreach ($names as $i => $layoutName) {
                $subFields = self::layoutSubFields($layouts, $layoutName);
                $values = $subFields === null ? [] : self::rowValues($subFields, "{$name}_{$i}_", $owner, $reader, $field);
                $rows[$i] = new Layout($layoutName, $values, $i);
            }

            return new Collection($rows);
        }

        $stored = self::storedRows($name, array_keys($names), $owner, $reader);

        foreach ($names as $i => $layoutName) {
            $rows[$i] = new Layout($layoutName, $stored[$i], $i);
        }

        return new Collection($rows);
    }

    /**
     * The clone's value: its source fields' values by source name, in both
     * display modes. A clone met again inside its own value is empty.
     *
     * @param  array<array-key, mixed>|null  $field
     */
    private static function cloned(?array $field, Model $owner, AdvancedCustomFields $reader): Group
    {
        $name = $field['name'] ?? null;

        if ($field === null || ! is_string($name) || $name === '' || self::isCycle($field)) {
            return new Group([]);
        }

        $path = $field[self::PATH] ?? null;
        $spliced = [];

        return new Group(self::cloneValues(self::withBudget($field, $reader), $name, is_string($path) ? $path : '', $owner, $reader, $spliced));
    }

    /**
     * The values of a clone's source fields by source name. Each is read at
     * `{$storageName}_{source}` when the clone prefixes names, else at
     * `{$path}{source}`. A seamless clone among the sources adds its own
     * fields (each clone once per storage path); a container among them is
     * built when it is read. Later sources win over earlier ones of the
     * same name. A clone reached through another clone spends one
     * expansion from the value's budget: with none left, or for a clone
     * met again inside its own value, there are no values.
     *
     * @param  array<array-key, mixed>  $clone
     * @param  array<string, true>  $spliced  the seamless clones already added, as "key|path"
     * @return array<string, mixed>
     */
    private static function cloneValues(array $clone, string $storageName, string $path, Model $owner, AdvancedCustomFields $reader, array &$spliced): array
    {
        $clone = self::withBudget($clone, $reader);
        $budget = $clone[self::BUDGET];

        if (self::isCycle($clone) || ! $budget instanceof ExpansionBudget || (self::chain($clone) !== [] && ! $budget->spend())) {
            return [];
        }

        $prefixed = self::prefixesNames($clone, $storageName, $path);
        $base = $prefixed ? $storageName.'_' : $path;
        $key = $clone['key'] ?? null;
        $carried = [
            FieldDefinitions::CLONE_CHAIN => array_merge(self::chain($clone), [is_string($key) ? $key : '']),
            self::BUDGET => $budget,
            self::ROWS => self::rowBudget($clone),
        ];
        $values = [];

        foreach (self::cloneSources($clone, $storageName, $path, $prefixed, $owner) as [$name, $source]) {
            $type = $source['type'] ?? null;

            if (is_string($type) && self::isNamed($type)) {
                // A clone source from cloneFields() already has its chain.
                $source = isset($source[FieldDefinitions::CLONE_CHAIN])
                    ? self::carry([self::BUDGET => $budget, self::ROWS => self::rowBudget($clone)], $source)
                    : self::carry($carried, $source);
            }

            if (self::isSeamless($source)) {
                $id = ($source['key'] ?? '').'|'.$base.$name;

                if (isset($spliced[$id])) {
                    continue;
                }

                $spliced[$id] = true;
                $values = self::splice($values, $source, $name, $base, $owner, $reader, $spliced);

                continue;
            }

            $values[$name] = is_string($type) && self::isNamed($type)
                ? self::defer(static fn (): mixed => self::subValue($base.$name, $source, $owner, $reader, $base))
                : self::subValue($base.$name, $source, $owner, $reader, $base);
        }

        return $values;
    }

    /**
     * $values with a seamless clone's fields added (later ones win): keyed
     * by source name, or by `{clone}_{source}` when the clone prefixes
     * names, as get_field() names them in the row or group holding it.
     *
     * @param  array<string, mixed>  $values
     * @param  array<array-key, mixed>  $clone
     * @param  array<string, true>  $spliced
     * @return array<string, mixed>
     */
    private static function splice(array $values, array $clone, string $name, string $path, Model $owner, AdvancedCustomFields $reader, array &$spliced): array
    {
        $prefix = self::prefixesNames($clone, $path.$name, $path) ? $name.'_' : '';

        foreach (self::cloneValues($clone, $path.$name, $path, $owner, $reader, $spliced) as $source => $value) {
            $values[$prefix.$source] = $value;
        }

        return $values;
    }

    /**
     * Whether the clone stores its fields under `{clone}_{source}`: its
     * prefix setting, or, for a seamless clone rebuilt from an expanded
     * export (which keeps no setting), whether every field it holds is
     * named `{clone}_…`.
     *
     * @param  array<array-key, mixed>  $clone
     */
    private static function prefixesNames(array $clone, string $storageName, string $path): bool
    {
        $subFields = $clone['sub_fields'] ?? null;

        if (empty($clone[FieldDefinitions::EXPANDED]) || ! is_array($subFields) || $subFields === []) {
            return ! empty($clone['prefix_name']);
        }

        $prefix = self::ownName($storageName, $path).'_';

        foreach ($subFields as $sub) {
            $name = is_array($sub) ? ($sub['name'] ?? null) : null;

            if (! is_string($name) || ! str_starts_with($name, $prefix) || $name === $prefix) {
                return false;
            }
        }

        return true;
    }

    /**
     * The field's own name: its storage name without the path it sits in.
     */
    private static function ownName(string $storageName, string $path): string
    {
        return $path !== '' && str_starts_with($storageName, $path) ? substr($storageName, strlen($path)) : $storageName;
    }

    /**
     * A clone's source fields as [source name, definition] pairs, in order.
     * The fields an expanded JSON export holds under the clone (named
     * `{clone}_{source}` when the clone prefixes names) when it has them,
     * else the fields the clone list names.
     *
     * @param  array<array-key, mixed>  $clone
     * @return list<array{string, array<array-key, mixed>}>
     */
    private static function cloneSources(array $clone, string $storageName, string $path, bool $prefixed, Model $owner): array
    {
        $subFields = $clone['sub_fields'] ?? null;

        if (is_array($subFields)) {
            $prefix = $prefixed ? self::ownName($storageName, $path).'_' : null;
        } elseif ($owner instanceof PressBridgeModel) {
            $subFields = FieldDefinitions::forModel($owner)->cloneFields($clone);
            $prefix = null;
        } else {
            return [];
        }

        $sources = [];

        foreach ($subFields as $source) {
            $name = is_array($source) ? ($source['name'] ?? null) : null;

            if (! is_array($source) || ! is_string($name) || $name === '') {
                continue;
            }

            if ($prefix !== null && str_starts_with($name, $prefix) && $name !== $prefix) {
                $name = substr($name, strlen($prefix));
            }

            $sources[] = [$name, $source];
        }

        return $sources;
    }

    /**
     * Whether the definition is a seamless clone read by the built-in
     * caster (its fields go straight into the row holding it).
     *
     * @param  array<array-key, mixed>  $definition
     */
    private static function isSeamless(array $definition): bool
    {
        return ($definition['type'] ?? null) === 'clone'
            && ($definition['display'] ?? null) !== 'group'
            && Types::isBuiltIn('clone');
    }

    /**
     * Whether the clone was reached through itself, or is past the clone
     * depth limit.
     *
     * @param  array<array-key, mixed>  $clone
     */
    private static function isCycle(array $clone): bool
    {
        $chain = self::chain($clone);
        $key = $clone['key'] ?? null;

        return (is_string($key) && in_array($key, $chain, true)) || count($chain) >= FieldDefinitions::MAX_CLONE_DEPTH;
    }

    /**
     * A value built on first read, at the container depth it would have
     * been built at now.
     *
     * @param  callable(): mixed  $build
     */
    private static function defer(callable $build): Deferred
    {
        $depth = self::$depth;

        return new Deferred(static function () use ($build, $depth): mixed {
            $outer = self::$depth;
            self::$depth = $depth;

            try {
                return $build();
            } finally {
                self::$depth = $outer;
            }
        });
    }

    /**
     * The stored layout list: the layout name of each row, when the value
     * is a list of strings; else no rows.
     *
     * @return array<int, string>
     */
    private static function layoutList(mixed $raw): array
    {
        if (! is_array($raw) || $raw === [] || array_keys($raw) !== range(0, count($raw) - 1)) {
            return [];
        }

        foreach ($raw as $layoutName) {
            if (! is_string($layoutName)) {
                return [];
            }
        }

        /** @var array<int, string> $raw */
        return $raw;
    }

    /**
     * The indexes of the rows hidden in the admin, as keys: the integer
     * values of the layout meta's "disabled" list.
     *
     * @return array<int, true>
     */
    private static function hiddenRows(mixed $layoutMeta): array
    {
        $disabled = is_array($layoutMeta) ? ($layoutMeta['disabled'] ?? null) : null;
        $hidden = [];

        foreach (is_array($disabled) ? $disabled : [] as $index) {
            if (is_int($index)) {
                $hidden[$index] = true;
            }
        }

        return $hidden;
    }

    /**
     * The sub-fields of the first layout with this name, or null when the
     * definition has no such layout.
     *
     * @param  array<array-key, mixed>  $layouts
     * @return array<array-key, mixed>|null
     */
    private static function layoutSubFields(array $layouts, string $layoutName): ?array
    {
        foreach ($layouts as $layout) {
            if (is_array($layout) && ($layout['name'] ?? null) === $layoutName) {
                return is_array($layout['sub_fields'] ?? null) ? $layout['sub_fields'] : [];
            }
        }

        return null;
    }

    /**
     * Rows read without a definition: for each of $indexes, every value
     * stored under `{name}_{i}_` that has a reference row, typed through
     * it and keyed by the rest of its name.
     *
     * @param  list<int>  $indexes
     * @return array<int, array<string, mixed>>
     */
    private static function storedRows(string $name, array $indexes, Model $owner, AdvancedCustomFields $reader): array
    {
        $values = array_fill_keys($indexes, []);

        foreach ($reader->store()->referenceNames() as $stored) {
            if (preg_match('/\A'.preg_quote($name, '/').'_(\d+)_(.+)\z/s', $stored, $match) !== 1) {
                continue;
            }

            $i = (int) $match[1];

            if ($match[1] === (string) $i && array_key_exists($i, $values)) {
                $values[$i][$match[2]] = self::subValue($stored, ['name' => $match[2]], $owner, $reader, "{$name}_{$i}_");
            }
        }

        return $values;
    }
}
