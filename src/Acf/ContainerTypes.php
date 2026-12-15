<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Stallyons\PressBridge\Acf\Value\Row;

/**
 * The casters of the ACF types that hold other fields' values in rows of
 * their own (repeater), and the sub-value resolution they share with
 * groups.
 *
 * A sub-field's value is stored under its full storage name: the container's
 * storage name, the row index and the sub-field name (`team_0_name`; a
 * nested repeater's rows are `team_0_skills_1_label`). Its definition comes
 * from the reference row of that name, else from the sub-field definition
 * the container holds.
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

    /** The types whose rows are named after the field's full storage name. */
    private const NAMED = ['group', 'repeater', 'flexible_content', 'clone'];

    /** How deep containers may nest before the stored value is returned as is. */
    private const MAX_DEPTH = 32;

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
        ];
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
     * sub-field is cast with `name` = $storageName and the path it sits in.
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
        }

        return Types::cast($type, $raw, $definition, $owner, $reader);
    }

    /**
     * One row's values by sub-field name: each sub-field read at
     * `{$rowPath}{name}`.
     *
     * @param  array<array-key, mixed>  $subFields
     * @return array<string, mixed>
     */
    public static function rowValues(array $subFields, string $rowPath, Model $owner, AdvancedCustomFields $reader): array
    {
        $values = [];

        foreach ($subFields as $sub) {
            $name = is_array($sub) ? ($sub['name'] ?? null) : null;

            if (! is_array($sub) || ! is_string($name) || $name === '') {
                continue;
            }

            $values[$name] = self::subValue($rowPath.$name, $sub, $owner, $reader, $rowPath);
        }

        return $values;
    }

    /**
     * The number of rows a stored count stands for: a whole number (an int
     * or a string of digits), else 0; never more than the store holds rows,
     * so a corrupt count can't loop.
     */
    public static function rowCount(mixed $raw, AdvancedCustomFields $reader): int
    {
        if (is_int($raw)) {
            $count = max($raw, 0);
        } elseif (is_string($raw) && preg_match('/\A\d+\z/', $raw) === 1) {
            // A count past PHP_INT_MAX converts to PHP_INT_MAX.
            $count = (int) $raw;
        } else {
            $count = 0;
        }

        return $count === 0 ? 0 : min($count, $reader->store()->size());
    }

    /**
     * The value $cast builds, one container level deeper; past MAX_DEPTH
     * levels (repeaters and groups counted together), the stored value.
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

        $count = self::rowCount($raw, $reader);

        if ($count === 0) {
            return new Collection;
        }

        $subFields = $field['sub_fields'] ?? null;
        $rows = [];

        if (is_array($subFields)) {
            for ($i = 0; $i < $count; $i++) {
                $rows[$i] = new Row(self::rowValues($subFields, "{$name}_{$i}_", $owner, $reader), $i);
            }

            return new Collection($rows);
        }

        $values = array_fill(0, $count, []);

        foreach ($reader->store()->referenceNames() as $stored) {
            if (preg_match('/\A'.preg_quote($name, '/').'_(\d+)_(.+)\z/s', $stored, $match) !== 1) {
                continue;
            }

            $i = (int) $match[1];

            if ($match[1] === (string) $i && $i < $count) {
                $values[$i][$match[2]] = self::subValue($stored, ['name' => $match[2]], $owner, $reader, "{$name}_{$i}_");
            }
        }

        foreach ($values as $i => $row) {
            $rows[$i] = new Row($row, $i);
        }

        return new Collection($rows);
    }
}
