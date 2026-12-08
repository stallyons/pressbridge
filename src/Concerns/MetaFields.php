<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Support\Serialization;

/**
 * Meta of a WordPress object (post, term, user, comment), read through
 * $model->meta, $model->fields or getMeta(). The using class names its meta
 * model in a $metaClass property and the meta table's foreign key in
 * $metaForeignKey, or overrides metaClass() and metaForeignKey().
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait MetaFields
{
    /**
     * @return HasMany<Meta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany($this->metaClass(), $this->metaForeignKey());
    }

    /**
     * Corcel's other name for meta().
     *
     * @return HasMany<Meta, $this>
     */
    public function fields(): HasMany
    {
        return $this->meta();
    }

    /**
     * The value of the first meta row with this key, or null.
     */
    public function getMeta(string $key): mixed
    {
        $meta = $this->getRelationValue('meta');

        return $meta instanceof MetaCollection ? $meta->__get($key) : null;
    }

    /**
     * Sets a meta value the way WordPress's update_*_meta does: every row with
     * the key gets the value, or one row is inserted when there is none. Pass
     * an array of key => value pairs to save several. Always true on success,
     * even when the value did not change.
     *
     * Every key and value is checked before the first query: an empty key,
     * a list instead of key => value pairs, or a value that cannot be stored
     * (a closure, a resource) throws InvalidArgumentException and nothing
     * is written.
     *
     * @param  string|array<string, mixed>  $key
     */
    public function saveMeta(string|array $key, mixed $value = null): bool
    {
        $this->requireSavedForMeta();

        $pairs = $this->metaPairs($key, $value);

        try {
            foreach ($pairs as [$name, $stored]) {
                $rows = $this->meta()->where('meta_key', $name)->get();

                if ($rows->isEmpty()) {
                    $this->meta()->create(['meta_key' => $name, 'meta_value' => $stored]);

                    continue;
                }

                foreach ($rows as $row) {
                    $row->meta_value = $stored;

                    if (! $row->save()) {
                        return false;
                    }
                }
            }
        } finally {
            $this->forgetLoadedMeta();
        }

        return true;
    }

    /**
     * Adds a meta row even when the key exists (WordPress's add_*_meta with
     * unique = false). An array of key => value pairs adds one row each.
     * Keys and values are checked first, as in saveMeta().
     *
     * @param  string|array<string, mixed>  $key
     * @return Meta|Collection<int, Meta>
     */
    public function createMeta(string|array $key, mixed $value = null): Meta|Collection
    {
        $this->requireSavedForMeta();

        $pairs = $this->metaPairs($key, $value);

        try {
            if (is_array($key)) {
                $created = new Collection;

                foreach ($pairs as [$name, $stored]) {
                    $created->push($this->meta()->create(['meta_key' => $name, 'meta_value' => $stored]));
                }

                return $created;
            }

            return $this->meta()->create(['meta_key' => $pairs[0][0], 'meta_value' => $pairs[0][1]]);
        } finally {
            $this->forgetLoadedMeta();
        }
    }

    /**
     * Deletes every meta row with the key, or only those whose stored value
     * equals the storage form of $value. As in WordPress, a null, '' or
     * false $value means no value filter. Returns the number of rows deleted.
     */
    public function deleteMeta(string $key, mixed $value = null): int
    {
        $this->requireSavedForMeta();
        $this->checkMetaKey($key);

        $query = $this->meta()->where('meta_key', $key);

        if ($value !== null && $value !== '' && $value !== false) {
            $query->where('meta_value', Serialization::toStorage($value));
        }

        try {
            return (int) $query->delete();
        } finally {
            $this->forgetLoadedMeta();
        }
    }

    /**
     * Keys checked and values in their storage form, before any query runs.
     *
     * @param  string|array<array-key, mixed>  $key
     * @return list<array{string, string}>
     */
    private function metaPairs(string|array $key, mixed $value): array
    {
        if (! is_array($key)) {
            $this->checkMetaKey($key);

            return [[$key, Serialization::toStorage($value)]];
        }

        $pairs = [];

        foreach ($key as $name => $item) {
            // PHP turns numeric string keys into integers: those cannot be told apart from a list.
            if (! is_string($name)) {
                throw new InvalidArgumentException('Meta keys must be strings: pass key => value pairs, not a list (save numeric keys one at a time).');
            }

            $this->checkMetaKey($name);
            $pairs[] = [$name, Serialization::toStorage($item)];
        }

        return $pairs;
    }

    /**
     * WordPress refuses empty meta keys ('' and '0').
     */
    private function checkMetaKey(string $key): void
    {
        if ($key === '' || $key === '0') {
            throw new InvalidArgumentException('A meta key cannot be empty.');
        }
    }

    private function requireSavedForMeta(): void
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Save the model before writing its meta.');
        }
    }

    private function forgetLoadedMeta(): void
    {
        $this->unsetRelation('meta');
        $this->unsetRelation('fields');
    }

    /**
     * @return class-string<Meta>
     */
    protected function metaClass(): string
    {
        $class = $this->metaSetting('metaClass');

        if (! is_string($class) || ! is_a($class, Meta::class, true)) {
            throw new LogicException(sprintf('%s must name its meta model in $metaClass.', static::class));
        }

        return $class;
    }

    protected function metaForeignKey(): string
    {
        $key = $this->metaSetting('metaForeignKey');

        if (! is_string($key) || $key === '') {
            throw new LogicException(sprintf('%s must name its meta foreign key in $metaForeignKey.', static::class));
        }

        return $key;
    }

    /**
     * A meta setting property of the using class, when it declares one.
     */
    private function metaSetting(string $name): mixed
    {
        return get_object_vars($this)[$name] ?? null;
    }

    /**
     * Whether $model->$key may fall back to meta: the model exists and the
     * key is not a column, cast, accessor, method, relation or declared
     * property. Classes with aliases also rule those out (see Post).
     */
    protected function usesMetaFallback(mixed $key): bool
    {
        if (! $this->exists || ! is_string($key) || $key === '') {
            return false;
        }

        return ! (array_key_exists($key, $this->attributes)
            || array_key_exists($key, $this->getCasts())
            || method_exists($this, $key)
            || property_exists($this, $key)
            || $this->relationLoaded($key)
            || $this->hasGetMutator($key)
            || $this->hasAttributeMutator($key));
    }
}
