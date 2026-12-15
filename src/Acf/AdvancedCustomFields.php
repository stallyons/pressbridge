<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use BadMethodCallException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stallyons\PressBridge\Acf\Exception\MissingFieldNameException;
use Stallyons\PressBridge\Acf\Store\BlockStore;
use Stallyons\PressBridge\Acf\Store\MetaStore;
use Stallyons\PressBridge\Acf\Store\OptionsStore;
use Stallyons\PressBridge\Acf\Store\ValueStore;
use Stallyons\PressBridge\Acf\Support\FieldKey;
use Stallyons\PressBridge\Acf\Support\Prefetch;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Model\Post;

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
 * (`Post::with('meta')`) and reading fields runs no meta queries. Reading a
 * container (group, repeater, flexible content, clone) loads the objects its
 * rows point at once per type (attachments, posts, terms, users), not once
 * per row.
 */
class AdvancedCustomFields
{
    private Model $owner;

    private ValueStore $store;

    /**
     * A reader for the fields stored on this model (a post, term, user or
     * comment). The values come from the model's meta rows unless another
     * store is given; the model still gives the connection for definitions
     * and linked objects.
     */
    public function __construct(Model $owner, ?ValueStore $store = null)
    {
        $this->owner = $owner;
        $this->store = $store ?? new MetaStore($owner);
    }

    /**
     * A reader for an options page: the fields ACF stores in the options
     * table under the post_id ("options" and "option" read the same rows;
     * a custom or sub-page post_id reads its own). The connection is the
     * one models use when null; definitions and linked objects are read on
     * it, with its table prefix. All the post_id's rows load in one query,
     * on the first read: keep the reader to read several fields.
     *
     * @throws InvalidArgumentException when the post_id is empty, holds
     *                                  characters outside A-Z a-z 0-9 _ -, or names a post, term, user or
     *                                  comment (read those through $post->acf and the like)
     */
    public static function forOptions(string $postId = 'options', ?string $connection = null): self
    {
        $owner = new Option;
        $owner->setConnection($connection);

        return new self($owner, new OptionsStore($owner, $postId));
    }

    /**
     * A reader for an ACF block's fields: the values in its `data`
     * attribute, typed through their `_{name}` references as post fields
     * are. Definitions and linked objects are read on the post's
     * connection and table prefix (a new Post, so the default connection,
     * when none is given). Data that isn't a keyed array reads as a block
     * without fields; named data without references reads as null, its
     * stored value still at raw().
     */
    public static function forBlock(Block $block, ?Model $post = null): self
    {
        return new self($post ?? new Post, new BlockStore($block->attrs['data'] ?? null));
    }

    /**
     * The model whose fields this reader reads.
     */
    public function owner(): Model
    {
        return $this->owner;
    }

    /**
     * Where this reader finds its stored values.
     *
     * @internal
     */
    public function store(): ValueStore
    {
        return $this->store;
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
     * as $type. Null when the name has no ACF reference row (and no type is
     * given).
     *
     * A typed helper doesn't look the definition up, except for a built-in
     * container type (group, repeater): its sub-fields come from the
     * definition the reference row names, and without one its rows are
     * read from the stored names.
     */
    public function get(string $name, ?string $type = null): mixed
    {
        if ($type !== null) {
            $field = null;

            if (ContainerTypes::isNamed($type) && Types::isBuiltIn($type)) {
                $field = ContainerTypes::readAs(['type' => $type] + ($this->definition($name) ?? []), $name);
            }

            return $this->cast($type, $this->raw($name), $field);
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

        if (ContainerTypes::isNamed($fieldType)) {
            // A container's rows are named after the name it was read by
            // (a sub-field read by its full storage name reads its own rows).
            $field = ContainerTypes::readAs($field, $name);
        }

        return $this->cast($fieldType, $raw, $field);
    }

    /**
     * The value cast as $type. A built-in container is built within a
     * prefetch of the objects its rows point at, so they are read once per
     * type for the whole value.
     *
     * @param  array<array-key, mixed>|null  $field
     */
    private function cast(string $type, mixed $raw, ?array $field): mixed
    {
        $name = $field['name'] ?? null;

        if (! $this->owner instanceof PressBridgeModel || ! is_string($name) || ! ContainerTypes::isNamed($type) || ! Types::isBuiltIn($type)) {
            return Types::cast($type, $raw, $field, $this->owner, $this);
        }

        $prefetch = Prefetch::for($this->owner);
        ContainerTypes::collectIds(['type' => $type] + $field, $name, $this, $prefetch);
        $prefetch->load($this->owner);

        return Prefetch::within($prefetch, fn (): mixed => Types::cast($type, $raw, $field, $this->owner, $this));
    }

    /**
     * The stored value of the field, unserialized safely, or null when
     * there is no row. No type cast.
     */
    public function raw(string $name): mixed
    {
        return $this->store->raw($name);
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

        foreach ($this->store->referenceNames() as $name) {
            if (array_key_exists($name, $values)) {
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

        return FieldKey::is($key) ? $key : null;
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
}
