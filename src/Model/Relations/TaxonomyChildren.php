<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The direct children of a taxonomy row: the rows whose parent column is
 * this row's term_id, in the same taxonomy. Eager loads match on the
 * (taxonomy, term_id) pair, so a term with rows in two taxonomies never
 * crosses over.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends HasMany<TRelatedModel, TDeclaringModel>
 */
class TaxonomyChildren extends HasMany
{
    use MatchesWithinTaxonomy;

    /** A lazy load also keeps to the taxonomy of the row it starts from. */
    public function addConstraints(): void
    {
        parent::addConstraints();

        $taxonomy = static::taxonomyOf($this->parent);

        if (static::$constraints && $taxonomy !== null) {
            $this->query->where($this->related->qualifyColumn('taxonomy'), '=', $taxonomy);
        }
    }

    /**
     * An eager load reads only the taxonomies of the rows it loads for.
     *
     * @param  array<int, TDeclaringModel>  $models
     */
    public function addEagerConstraints(array $models): void
    {
        parent::addEagerConstraints($models);

        static::whereTaxonomyOf($this->query, $models);
    }

    /**
     * Matches on the (taxonomy, term_id) pair.
     *
     * @param  array<int, TDeclaringModel>  $models
     * @param  Collection<int, TRelatedModel>  $results
     * @param  string  $relation
     * @return array<int, TDeclaringModel>
     */
    public function match(array $models, Collection $results, $relation): array
    {
        $foreign = $this->getForeignKeyName();
        $dictionary = [];

        foreach ($results as $result) {
            $parentId = $result->getAttributes()[$foreign] ?? null;

            foreach ([static::taxonomyOf($result), null] as $taxonomy) {
                $key = static::pairKey($taxonomy, $parentId);

                if ($key !== null) {
                    $dictionary[$key][] = $result;
                }
            }
        }

        foreach ($models as $model) {
            $key = static::pairKey(static::taxonomyOf($model), $model->getAttribute($this->localKey));

            if ($key !== null && isset($dictionary[$key])) {
                $model->setRelation($relation, $this->related->newCollection($dictionary[$key]));
            }
        }

        return $models;
    }

    /**
     * has('children') and whereHas('children') keep to the row's taxonomy too.
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  mixed  $columns
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*']): Builder
    {
        return parent::getRelationExistenceQuery($query, $parentQuery, $columns)
            ->whereColumn($query->qualifyColumn('taxonomy'), '=', $this->parent->qualifyColumn('taxonomy'));
    }
}
