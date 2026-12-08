<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The meta relation of a model. Eager-loaded through withMeta() with a list
 * of keys, it reads only the rows with those keys and marks each model's
 * collection as partial, so a key outside the list still answers correctly.
 *
 * @template TRelatedModel of Meta
 * @template TDeclaringModel of Model
 *
 * @extends HasMany<TRelatedModel, TDeclaringModel>
 */
class MetaRelation extends HasMany
{
    /** @var list<string>|null */
    private ?array $keys = null;

    /**
     * Every load reads the rows in meta id order, so the first row of a key
     * is the same on every path, as in WordPress.
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $parent
     * @param  string  $foreignKey
     * @param  string  $localKey
     */
    public function __construct(Builder $query, Model $parent, $foreignKey, $localKey)
    {
        parent::__construct($query, $parent, $foreignKey, $localKey);

        $this->query->orderBy($this->related->getQualifiedKeyName());
    }

    /**
     * Limits the rows to these meta keys; null means all meta. Meant for the eager load that withMeta() sets up.
     *
     * @param  list<string>|null  $keys
     */
    public function onlyKeys(?array $keys): static
    {
        $this->keys = $keys;

        if ($keys !== null) {
            $this->query->whereIn($this->related->qualifyColumn('meta_key'), $keys);
        }

        return $this;
    }

    /**
     * The meta keys this relation reads, or null for all meta.
     *
     * @return list<string>|null
     */
    public function loadedKeys(): ?array
    {
        return $this->keys;
    }

    /**
     * @param  array<int, TDeclaringModel>  $models
     * @param  Collection<int, TRelatedModel>  $results
     * @param  string  $relation
     * @return array<int, TDeclaringModel>
     */
    public function match(array $models, Collection $results, $relation): array
    {
        $models = parent::match($models, $results, $relation);

        if ($this->keys === null) {
            return $models;
        }

        foreach ($models as $model) {
            $loaded = $model->relationLoaded($relation) ? $model->getRelation($relation) : null;

            if ($loaded instanceof MetaCollection) {
                $loaded->markPartial($this->keys, $model);
            }
        }

        return $models;
    }
}
