<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Query\Builder;
use IteratorAggregate;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;

/**
 * The term_taxonomy rows whose counts depend on a post: the terms linked to
 * the post and to its attachment children.
 *
 * @internal
 */
final class LinkedTerms
{
    /**
     * The term_taxonomy_ids linked to the post or to its attachment
     * children, sorted. With $locking, the links are read with a shared
     * lock, so the read sees links other transactions committed since this
     * one began, and they stay until it ends.
     *
     * @return list<int>
     */
    public static function ids(Post $post, bool $locking = false): array
    {
        $id = (int) $post->getKey();

        $query = $post->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from('term_relationships as tr')
            ->where(function (Builder $query) use ($id): void {
                $query->where('tr.object_id', $id)
                    ->orWhereIn('tr.object_id', function (Builder $children) use ($id): void {
                        $children->from('posts')->select('ID')
                            ->where('post_parent', $id)
                            ->where('post_type', 'attachment');
                    });
            })
            ->distinct()
            ->orderBy('tr.term_taxonomy_id');

        if ($locking) {
            $query->sharedLock();
        }

        $ids = $query
            ->pluck('tr.term_taxonomy_id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * The existing term_taxonomy_ids of the given terms in the taxonomy,
     * sorted, for terms given as a term ID (int), a Term model or a Taxonomy
     * model of that taxonomy. Slugs and names are not resolved here (term
     * writes match them by their own rules), and neither are one-pass
     * iterators, which would be used up.
     *
     * @return list<int>
     */
    public static function targetIds(Post $post, string $taxonomy, mixed $terms): array
    {
        if (is_array($terms)) {
            $items = $terms;
        } elseif ($terms instanceof IteratorAggregate) {
            $items = iterator_to_array($terms->getIterator(), false);
        } elseif (is_iterable($terms)) {
            return [];
        } else {
            $items = [$terms];
        }

        $ids = [];
        $termIds = [];

        foreach ($items as $item) {
            if (is_int($item)) {
                $termIds[] = $item;
            } elseif ($item instanceof Term && is_numeric($item->getKey())) {
                $termIds[] = (int) $item->getKey();
            } elseif ($item instanceof Taxonomy && $item->exists && is_numeric($item->getKey())
                && (string) $item->getAttribute('taxonomy') === $taxonomy) {
                $ids[] = (int) $item->getKey();
            }
        }

        if ($termIds !== []) {
            $found = $post->newQueryWithoutScopes()->getQuery()->newQuery()
                ->from('term_taxonomy')
                ->where('taxonomy', $taxonomy)
                ->whereIn('term_id', $termIds)
                ->pluck('term_taxonomy_id')
                ->map(static fn ($value): int => (int) $value)
                ->all();
            $ids = array_merge($ids, $found);
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Locks the term_taxonomy rows (FOR UPDATE) in term_taxonomy_id order,
     * the order term writes use, until the current transaction ends.
     *
     * @param  list<int>  $ids
     */
    public static function lock(Post $post, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        $post->newQueryWithoutScopes()->getQuery()->newQuery()->from('term_taxonomy')
            ->whereIn('term_taxonomy_id', $ids)
            ->orderBy('term_taxonomy_id')
            ->lockForUpdate()
            ->pluck('term_taxonomy_id');
    }
}
