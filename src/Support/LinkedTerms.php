<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Query\Builder;
use Stallyons\PressBridge\Model\Post;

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
     * children, sorted.
     *
     * @return list<int>
     */
    public static function ids(Post $post): array
    {
        $id = (int) $post->getKey();

        $ids = $post->newQueryWithoutScopes()->getQuery()->newQuery()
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
            ->orderBy('tr.term_taxonomy_id')
            ->pluck('tr.term_taxonomy_id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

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

        sort($ids);

        $post->newQueryWithoutScopes()->getQuery()->newQuery()->from('term_taxonomy')
            ->whereIn('term_taxonomy_id', $ids)
            ->orderBy('term_taxonomy_id')
            ->lockForUpdate()
            ->pluck('term_taxonomy_id');
    }
}
