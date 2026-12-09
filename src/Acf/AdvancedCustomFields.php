<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use BadMethodCallException;
use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Acf\Exception\MissingFieldNameException;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;

/**
 * Reads a model's ACF fields: `$post->acf->field_name` and the typed helpers.
 *
 * A field's value lives in the meta row named after the field, and ACF
 * writes a reference row `_{name}` beside it holding the field key
 * (`field_…`). Without that reference the name is not an ACF field and
 * reads as null. With it, the value is typed by the field's definition; a
 * field whose definition can't be found, or whose type PressBridge does not
 * know, reads as the stored value (unserialized safely).
 *
 * Typed helpers name the type to cast as, without a definition lookup:
 * `$post->acf->image('hero')`, `$post->acf->datePicker('starts')`, plus
 * Corcel's aliases (`img`, `boolean`, `post`, `term`, `editor`, `embed`).
 *
 * The meta rows come from the model's meta relation: eager-load it
 * (`Post::with('meta')`) and reading fields runs no meta queries.
 */
class AdvancedCustomFields
{
    private Model $owner;

    /**
     * A reader for the fields stored on this model (a post, term, user or comment).
     */
    public function __construct(Model $owner)
    {
        $this->owner = $owner;
    }

    /**
     * The model whose fields this reader reads.
     */
    public function owner(): Model
    {
        return $this->owner;
    }

    /**
     * The typed value of a field, or null when the name is not an ACF field.
     */
    public function __get(string $name): mixed
    {
        return $this->get($name);
    }

    /**
     * Whether the field has a value that isn't null, as `$acf->name` reads it.
     */
    public function __isset(string $name): bool
    {
        return $this->get($name) !== null;
    }

    /**
     * A typed helper: `$acf->image('hero')` reads the field `hero` as an
     * image, whatever its definition says.
     *
     * @param  array<array-key, mixed>  $args
     *
     * @throws MissingFieldNameException when no field name is given
     * @throws BadMethodCallException when the method names no known type
     */
    public function __call(string $method, array $args): mixed
    {
        $name = $args[0] ?? null;

        if (! is_string($name) || $name === '') {
            throw new MissingFieldNameException('The field name is missing');
        }

        $type = Types::normalise($method);

        if (! Types::has($type)) {
            throw new BadMethodCallException(sprintf(
                'Call to undefined method %s::%s(): "%s" is not a registered ACF field type.',
                static::class,
                $method,
                $type
            ));
        }

        return $this->get($name, $type);
    }

    /**
     * A field's value: typed by its definition when $type is null, else cast
     * as $type without a definition lookup. Null when the name has no ACF
     * reference row (and no type is given).
     */
    public function get(string $name, ?string $type = null): mixed
    {
        if ($type !== null) {
            return Types::cast($type, $this->raw($name), null, $this->owner, $this);
        }

        $key = $this->reference($name);

        if ($key === null) {
            return null;
        }

        $raw = $this->raw($name);
        $field = $this->find($key);
        $fieldType = $field['type'] ?? null;

        if ($field === null || ! is_string($fieldType)) {
            return $raw;
        }

        return Types::cast($fieldType, $raw, $field, $this->owner, $this);
    }

    /**
     * The stored meta value of the field, unserialized safely, or null when
     * there is no row. No type cast.
     */
    public function raw(string $name): mixed
    {
        if (method_exists($this->owner, 'getRawMeta')) {
            return $this->owner->getRawMeta($name);
        }

        $meta = $this->meta();

        return $meta?->__get($name);
    }

    /**
     * Whether the model has the field: its `_{name}` reference row holds a field key.
     */
    public function has(string $name): bool
    {
        return $this->reference($name) !== null;
    }

    /**
     * The field's definition array (at least "key", "name" and "type"), or
     * null when the name is not an ACF field or no definition was found.
     *
     * @return array<string, mixed>|null
     */
    public function definition(string $name): ?array
    {
        $key = $this->reference($name);

        return $key === null ? null : $this->find($key);
    }

    /**
     * Every ACF field on the model, by name, typed as `$acf->name` reads it.
     * Sub-fields of a group are left out: they are read through their group.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];

        foreach ($this->completeMeta() ?? [] as $row) {
            $metaKey = $row->getAttribute('meta_key');

            if (! is_string($metaKey) || strlen($metaKey) < 2 || $metaKey[0] !== '_') {
                continue;
            }

            $name = substr($metaKey, 1);

            if (array_key_exists($name, $values) || ! self::isFieldKey($row->getAttribute('meta_value'))) {
                continue;
            }

            $key = $this->reference($name);
            $parent = $key === null ? null : ($this->find($key)['parent_key'] ?? null);

            if ($key === null || (is_string($parent) && $parent !== '')) {
                continue;
            }

            $values[$name] = $this->get($name);
        }

        return $values;
    }

    /**
     * The field key in the `_{name}` reference row, or null when there is none.
     */
    private function reference(string $name): ?string
    {
        $key = $this->raw('_'.$name);

        return self::isFieldKey($key) ? $key : null;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private static function isFieldKey(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, 'field_');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function find(string $key): ?array
    {
        if (! $this->owner instanceof PressBridgeModel) {
            return null;
        }

        return FieldDefinitions::forModel($this->owner)->find($key);
    }

    /**
     * The owner's meta rows as loaded (loading them once when they are not).
     *
     * @return MetaCollection<array-key, Meta>|null
     */
    private function meta(): ?MetaCollection
    {
        $meta = $this->owner->getRelationValue('meta');

        return $meta instanceof MetaCollection ? $meta : null;
    }

    /**
     * Every meta row of the owner: a partial withMeta() load is completed first.
     *
     * @return MetaCollection<array-key, Meta>|null
     */
    private function completeMeta(): ?MetaCollection
    {
        $meta = $this->meta();

        if ($meta !== null && ! $meta->isComplete() && method_exists($this->owner, 'resolveMissingMeta')) {
            $complete = $this->owner->resolveMissingMeta();

            return $complete instanceof MetaCollection ? $complete : $meta;
        }

        return $meta;
    }
}
