<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Query scopes for posts.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @template TModel of \Stallyons\PressBridge\Model\Post
 *
 * @extends Builder<TModel>
 */
class PostBuilder extends Builder
{
    /**
     * @return $this
     */
    public function status(string $status): static
    {
        return $this->where('post_status', $status);
    }

    /**
     * Published posts: post_status = 'publish'. Scheduled posts whose date has
     * passed are not included; use publishedIncludingOverdue() for those.
     *
     * @return $this
     */
    public function published(): static
    {
        return $this->status('publish');
    }

    /**
     * Published posts plus scheduled ("future") posts whose date has passed,
     * which WordPress publishes on its next cron run. The date is compared
     * in GMT (post_date_gmt), so the app and site time zones may differ.
     *
     * @return $this
     */
    public function publishedIncludingOverdue(): static
    {
        return $this->where(function (Builder $query): void {
            $query->where('post_status', 'publish')
                ->orWhere(function (Builder $query): void {
                    $query->where('post_status', 'future')
                        ->where('post_date_gmt', '<=', Carbon::now('UTC')->format('Y-m-d H:i:s'));
                });
        });
    }

    /**
     * @return $this
     */
    public function type(string $type): static
    {
        return $this->where('post_type', $type);
    }

    /**
     * @param  array<int, string>  $types
     * @return $this
     */
    public function typeIn(array $types): static
    {
        return $this->whereIn('post_type', $types);
    }

    /**
     * @return $this
     */
    public function slug(string $slug): static
    {
        return $this->where('post_name', $slug);
    }

    /**
     * @return $this
     */
    public function parent(int|string $id): static
    {
        return $this->where('post_parent', $id);
    }

    /**
     * Posts that have at least one of the given terms (by slug) in a taxonomy.
     *
     * @param  string|array<int, string>  $terms
     * @return $this
     */
    public function taxonomy(string $taxonomy, string|array $terms): static
    {
        $postKey = $this->getModel()->qualifyColumn('ID');

        return $this->whereExists(function (QueryBuilder $query) use ($taxonomy, $terms, $postKey): void {
            $query->selectRaw('1')
                ->from('term_relationships')
                ->join('term_taxonomy', 'term_taxonomy.term_taxonomy_id', '=', 'term_relationships.term_taxonomy_id')
                ->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
                ->whereColumn('term_relationships.object_id', $postKey)
                ->where('term_taxonomy.taxonomy', $taxonomy)
                ->whereIn('terms.slug', (array) $terms);
        });
    }

    /**
     * Posts whose title, excerpt or content contains any of the words.
     *
     * @param  string|array<int, string>|bool|null  $terms
     * @return $this
     */
    public function search(string|array|bool|null $terms = null): static
    {
        if (! is_string($terms) && ! is_array($terms)) {
            return $this;
        }

        $words = is_string($terms) ? explode(' ', $terms) : $terms;
        $words = array_values(array_filter(array_map(
            fn ($word): string => trim(str_replace('%', '', (string) $word)),
            $words
        ), fn (string $word): bool => $word !== ''));

        if ($words === []) {
            return $this;
        }

        return $this->where(function (Builder $query) use ($words): void {
            foreach ($words as $word) {
                $like = '%'.$word.'%';
                $query->orWhere('post_title', 'like', $like)
                    ->orWhere('post_excerpt', 'like', $like)
                    ->orWhere('post_content', 'like', $like);
            }
        });
    }
}
