<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The parent of a taxonomy row: the row whose term_id is this row's parent
 * column, in the same taxonomy. Eager loads match on the (taxonomy, term_id)
 * pair, so a term with rows in two taxonomies never crosses over.
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends BelongsTo<TRelatedModel, TDeclaringModel>
 */
class TaxonomyParent extends BelongsTo
{
    use MatchesWithinTaxonomy;

    /** A lazy load also keeps to the taxonomy of the row it starts from. */
    public function addConstraints(): void
    {
        parent::addConstraints();

        $taxonomy = static::taxonomyOf($this->child);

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
        $dictionary = [];

        foreach ($results as $result) {
            $termId = $result->getAttribute($this->ownerKey);

            foreach ([static::taxonomyOf($result), null] as $taxonomy) {
                $key = static::pairKey($taxonomy, $termId);

                if ($key !== null && ! isset($dictionary[$key])) {
                    $dictionary[$key] = $result;
                }
            }
        }

        foreach ($models as $model) {
            $key = static::pairKey(static::taxonomyOf($model), $model->getAttributes()[$this->foreignKey] ?? null);

            if ($key !== null && isset($dictionary[$key])) {
                $model->setRelation($relation, $dictionary[$key]);
            }
        }

        return $models;
    }

    /**
     * has('parent') and whereHas('parent') keep to the row's taxonomy too.
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  Builder<TDeclaringModel>  $parentQuery
     * @param  mixed  $columns
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*']): Builder
    {
        return parent::getRelationExistenceQuery($query, $parentQuery, $columns)
            ->whereColumn($query->qualifyColumn('taxonomy'), '=', $this->child->qualifyColumn('taxonomy'));
    }
}
