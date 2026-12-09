<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The related rows whose meta row (meta key $metaKey) holds the parent's
 * key: order items whose "_product_id" is a product's ID, for example.
 *
 * - Reading it: related rows whose key is in a subquery on the meta table.
 *   No join, so the related rows keep their own columns only.
 * - Eager loading: one query for the related rows, each with its meta value
 *   selected as an extra column that is matched in PHP and then removed.
 * - has(), doesntHave(), whereHas() and withCount(): a correlated subquery
 *   on the meta table, so the existence query carries no constraint of the
 *   relation itself.
 *
 * Keys are matched as strings (meta values are strings). A related row that
 * holds several matching meta rows is given to one parent when eager loaded.
 * Existence queries compare the meta value with the parent's key column
 * (numerically on MySQL and SQLite), while loading compares strings; the
 * two agree on the canonical integers WooCommerce stores.
 *
 * An eager load binds the parents' keys twice (in the row filter and in the
 * selected meta value), so very large eager loads (tens of thousands of
 * parents) should be split with chunkById() to stay within the database's
 * limit on bound values.
 *
 * It is not a HasMany: it reads, and has no create(), save() or make().
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends Relation<TRelatedModel, TDeclaringModel, Collection<int, TRelatedModel>>
 */
class HasManyByMeta extends Relation
{
    /** The column the eager load selects each row's meta value as. */
    public const KEY_ALIAS = 'pressbridge_meta_key';

    /**
     * The parent keys of the current eager load, as strings.
     *
     * @var list<string>
     */
    private array $eagerKeys = [];

    /**
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $parent
     * @param  string  $metaTable  the meta table of the related model, without prefix
     * @param  string  $metaForeignKey  its column that holds the related key
     * @param  string  $metaKey  the meta key whose value is the parent key
     * @param  string  $relatedKey  the related model's column the meta rows point to
     * @param  string  $parentKey  the parent's column the meta value holds
     */
    public function __construct(
        Builder $query,
        Model $parent,
        private string $metaTable,
        private string $metaForeignKey,
        private string $metaKey,
        private string $relatedKey,
        private string $parentKey
    ) {
        parent::__construct($query, $parent);
    }

    /**
     * @return void
     */
    public function addConstraints()
    {
        if (! static::$constraints) {
            return;
        }

        $key = self::keyString($this->parent->getAttribute($this->parentKey));

        if ($key === null) {
            $this->query->whereIn($this->qualifiedRelatedKey(), []);

            return;
        }

        $this->query->whereIn($this->qualifiedRelatedKey(), $this->metaRows([$key]));
    }

    /**
     * @param  array<int, TDeclaringModel>  $models
     * @return void
     */
    public function addEagerConstraints(array $models)
    {
        $keys = [];

        foreach ($models as $model) {
            $key = self::keyString($model->getAttribute($this->parentKey));

            if ($key !== null) {
                $keys[$key] = $key;
            }
        }

        $this->eagerKeys = array_values($keys);
        $this->query->whereIn($this->qualifiedRelatedKey(), $this->metaRows($this->eagerKeys));
    }

    /**
     * @param  array<int, TDeclaringModel>  $models
     * @param  string  $relation
     * @return array<int, TDeclaringModel>
     */
    public function initRelation(array $models, $relation)
    {
        foreach ($models as $model) {
            $model->setRelation($relation, $this->related->newCollection());
        }

        return $models;
    }

    /**
     * The eager load also selects each row's matching meta value, after any
     * constraint the caller added.
     *
     * @return Collection<int, TRelatedModel>
     */
    public function getEager()
    {
        $value = $this->metaQuery()
            ->select($this->metaTable.'.meta_value')
            ->whereColumn($this->metaTable.'.'.$this->metaForeignKey, '=', $this->qualifiedRelatedKey())
            ->where($this->metaTable.'.meta_key', '=', $this->metaKey)
            ->whereIn($this->metaTable.'.meta_value', $this->eagerKeys)
            ->orderBy($this->metaTable.'.meta_value')
            ->limit(1);

        $this->query->addSelect([self::KEY_ALIAS => $value]);

        return parent::getEager();
    }

    /**
     * @param  array<int, TDeclaringModel>  $models
     * @param  Collection<int, TRelatedModel>  $results
     * @param  string  $relation
     * @return array<int, TDeclaringModel>
     */
    public function match(array $models, Collection $results, $relation)
    {
        $dictionary = [];

        foreach ($results as $result) {
            $attributes = $result->getAttributes();
            $key = self::keyString($attributes[self::KEY_ALIAS] ?? null);

            if (array_key_exists(self::KEY_ALIAS, $attributes)) {
                // The value was only there to match: it is not a column of the row.
                unset($attributes[self::KEY_ALIAS]);
                $result->setRawAttributes($attributes, true);
            }

            if ($key !== null) {
                $dictionary[$key][] = $result;
            }
        }

        foreach ($models as $model) {
            $key = self::keyString($model->getAttribute($this->parentKey));

            if ($key !== null && isset($dictionary[$key])) {
                $model->setRelation($relation, $this->related->newCollection($dictionary[$key]));
            }
        }

        return $models;
    }

    /**
     * @return Collection<int, TRelatedModel>
     */
    public function getResults()
    {
        if (self::keyString($this->parent->getAttribute($this->parentKey)) === null) {
            return $this->related->newCollection();
        }

        return $this->query->get();
    }

    /**
     * Related rows with a meta row that holds the outer query's key.
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  mixed  $columns
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
    {
        $relatedKey = $this->qualifiedRelatedKey();

        if ($query->getQuery()->from === $parentQuery->getQuery()->from) {
            // A table related to itself: the inner copy needs its own name.
            $hash = $this->getRelationCountHash();
            $query->from($query->getModel()->getTable().' as '.$hash);
            $query->getModel()->setTable($hash);
            $relatedKey = $hash.'.'.$this->relatedKey;
        }

        $rows = $this->metaQuery()
            ->select($this->metaTable.'.'.$this->metaForeignKey)
            ->where($this->metaTable.'.meta_key', '=', $this->metaKey)
            ->whereColumn($this->metaTable.'.meta_value', '=', $this->parent->qualifyColumn($this->parentKey));

        return $query->select($columns)->whereIn($relatedKey, $rows);
    }

    /**
     * The meta rows (their related key) whose value is one of these keys.
     *
     * @param  list<string>  $keys
     */
    private function metaRows(array $keys): QueryBuilder
    {
        return $this->metaQuery()
            ->select($this->metaTable.'.'.$this->metaForeignKey)
            ->where($this->metaTable.'.meta_key', '=', $this->metaKey)
            ->whereIn($this->metaTable.'.meta_value', $keys);
    }

    /**
     * A query on the meta table, on the related query's connection and
     * table prefix.
     */
    private function metaQuery(): QueryBuilder
    {
        return $this->query->getQuery()->newQuery()->from($this->metaTable);
    }

    private function qualifiedRelatedKey(): string
    {
        return $this->related->qualifyColumn($this->relatedKey);
    }

    /**
     * A key as the string a meta value holds, or null when there is none.
     */
    private static function keyString(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return null;
    }
}
