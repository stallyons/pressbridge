<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Illuminate\Database\Eloquent\Builder;

/**
 * Query scopes for taxonomies.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @template TModel of \Stallyons\PressBridge\Model\Taxonomy
 *
 * @extends Builder<TModel>
 */
class TaxonomyBuilder extends Builder
{
    /**
     * Categories (taxonomy = 'category').
     *
     * @return $this
     */
    public function category(): static
    {
        return $this->name('category');
    }

    /**
     * Navigation menus (taxonomy = 'nav_menu').
     *
     * @return $this
     */
    public function menu(): static
    {
        return $this->name('nav_menu');
    }

    /**
     * Rows of the given taxonomy.
     *
     * @return $this
     */
    public function name(string $taxonomy): static
    {
        return $this->where($this->getModel()->qualifyColumn('taxonomy'), $taxonomy);
    }

    /**
     * Rows whose term has this slug. A null or empty slug adds no condition.
     * A row without a term never matches.
     *
     * @return $this
     */
    public function slug(?string $slug = null): static
    {
        if ($slug === null || $slug === '') {
            return $this;
        }

        return $this->whereHas('term', static function (Builder $query) use ($slug): void {
            $query->where($query->getModel()->qualifyColumn('slug'), $slug);
        });
    }

    /**
     * Another name for slug(). On a model instance, term() is the relation.
     *
     * @return $this
     */
    public function term(?string $slug = null): static
    {
        return $this->slug($slug);
    }
}
