<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Stallyons\PressBridge\Model\Taxonomy;

/**
 * Registers the global scope that constrains a taxonomy class to its
 * $taxonomy. It boots as a trait, so it applies to every subclass even
 * when the subclass overrides booted() without calling the parent.
 *
 * @internal
 */
trait TaxonomyScope
{
    protected static function bootTaxonomyScope(): void
    {
        static::addGlobalScope(Taxonomy::SCOPE, static function (Builder $query): void {
            $model = $query->getModel();
            $taxonomy = $model->taxonomy;

            if (is_string($taxonomy) && $taxonomy !== '') {
                $query->where($model->qualifyColumn('taxonomy'), $taxonomy);
            }
        });
    }
}
