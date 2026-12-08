<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;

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
