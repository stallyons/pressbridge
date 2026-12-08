<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Relations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared by the taxonomy tree relations. A term can have a row in more than
 * one taxonomy (terms shared before WordPress 4.2), so a parent or child is
 * the row with the right term_id in the same taxonomy as the row it starts
 * from. A row whose taxonomy column was not loaded matches on term_id alone.
 *
 * @internal
 */
trait MatchesWithinTaxonomy
{
    /** The taxonomy column of a row, or null when it is not loaded. */
    protected static function taxonomyOf(Model $model): ?string
    {
        $taxonomy = $model->getAttribute('taxonomy');

        return is_string($taxonomy) && $taxonomy !== '' ? $taxonomy : null;
    }

    /** A dictionary key for a term id within a taxonomy, or null for no id. */
    protected static function pairKey(?string $taxonomy, mixed $termId): ?string
    {
        if (! is_int($termId) && ! (is_string($termId) && ctype_digit($termId))) {
            return null;
        }

        return ($taxonomy ?? '').'|'.(string) (int) $termId;
    }

    /**
     * Limits an eager query to the taxonomies of the rows being loaded for,
     * unless one of them has no taxonomy loaded.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, Model>  $models
     */
    protected static function whereTaxonomyOf(Builder $query, array $models): void
    {
        $taxonomies = [];

        foreach ($models as $model) {
            $taxonomy = static::taxonomyOf($model);

            if ($taxonomy === null) {
                return;
            }

            $taxonomies[$taxonomy] = true;
        }

        $query->whereIn($query->getModel()->qualifyColumn('taxonomy'), array_keys($taxonomies));
    }
}
