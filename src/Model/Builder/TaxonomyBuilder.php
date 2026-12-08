<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Illuminate\Database\Eloquent\Builder;
use Stallyons\PressBridge\Model\Taxonomy;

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
     * Rows of the given taxonomy, or of any taxonomy in a list.
     *
     * @param  string|list<string>  $taxonomy
     * @return $this
     */
    public function name(string|array $taxonomy): static
    {
        $column = $this->getModel()->qualifyColumn('taxonomy');

        return is_array($taxonomy)
            ? $this->whereIn($column, $taxonomy)
            : $this->where($column, $taxonomy);
    }

    /**
     * The direct children of a term: rows whose parent column is its term_id.
     * Given a term id, children in every taxonomy match (chain category() or
     * use a taxonomy class to narrow it). Given a taxonomy row, only rows of
     * its taxonomy match.
     *
     * @return $this
     */
    public function childrenOf(Taxonomy|int $termId): static
    {
        $model = $this->getModel();

        if (! $termId instanceof Taxonomy) {
            return $this->where($model->qualifyColumn('parent'), $termId);
        }

        $id = (int) $termId->getAttribute(Taxonomy::PARENT_KEY);

        if ($id <= 0) {
            return $this->whereRaw('1 = 0');
        }

        $this->where($model->qualifyColumn('parent'), $id);

        $taxonomy = $termId->getAttribute('taxonomy');

        return is_string($taxonomy) && $taxonomy !== '' ? $this->name($taxonomy) : $this;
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
