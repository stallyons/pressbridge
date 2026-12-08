<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Stallyons\PressBridge\Model;

/**
 * Recomputes the count column of term_taxonomy rows the way WordPress
 * stores it, on a model's connection and table prefix.
 *
 * - Post rule (every taxonomy not listed below): related posts rows, of
 *   any post type, that are published, plus attachments (status inherit)
 *   whose parent post is published.
 * - Generic rule (GENERIC_TAXONOMIES): every relationship row counts,
 *   whatever the related object's status.
 *
 * Every read is a locking read (shared lock), so inside a transaction it
 * sees the rows other transactions committed, not an older snapshot, and
 * two writers on the same term never store a count that misses the other's
 * link. Databases without row locks (SQLite) ignore the lock.
 *
 * @internal
 */
final class TermCounter
{
    /**
     * Taxonomies counted with the generic rule. Extended only when the
     * fixtures show WordPress counting a taxonomy that way.
     *
     * @var list<string>
     */
    public const GENERIC_TAXONOMIES = ['nav_menu', 'link_category'];

    /**
     * Writes the recomputed count of each given term_taxonomy row. Rows
     * not listed are left alone; an empty list makes no query.
     *
     * @param  list<int>  $termTaxonomyIds
     */
    public static function recount(Model $context, array $termTaxonomyIds): void
    {
        if ($termTaxonomyIds === []) {
            return;
        }

        $rows = self::rows($context, $termTaxonomyIds);
        $counts = self::counts($context, $rows);

        foreach ($rows as $id => $row) {
            $count = $counts[$id] ?? 0;

            if ($count === $row['count']) {
                continue;
            }

            self::query($context)
                ->from('term_taxonomy')
                ->where('term_taxonomy_id', $id)
                ->update(['count' => $count]);
        }
    }

    /**
     * The count WordPress would store for one term_taxonomy row (0 for a
     * row that does not exist). It reads that single row and its links;
     * it is not a batch API: use recount() for many rows.
     */
    public static function count(Model $context, int $termTaxonomyId): int
    {
        $rows = self::rows($context, [$termTaxonomyId]);

        return self::counts($context, $rows)[$termTaxonomyId] ?? 0;
    }

    /**
     * The taxonomy and stored count of each existing row, by term_taxonomy_id.
     *
     * @param  list<int>  $ids
     * @return array<int, array{taxonomy: string, count: int}>
     */
    private static function rows(Model $context, array $ids): array
    {
        $rows = [];

        $found = self::query($context)
            ->from('term_taxonomy')
            ->whereIn('term_taxonomy_id', array_values(array_unique($ids)))
            ->sharedLock()
            ->get(['term_taxonomy_id', 'taxonomy', 'count']);

        foreach ($found as $row) {
            $row = (array) $row;
            $rows[(int) $row['term_taxonomy_id']] = [
                'taxonomy' => (string) $row['taxonomy'],
                'count' => (int) $row['count'],
            ];
        }

        return $rows;
    }

    /**
     * Recomputed counts by term_taxonomy_id; rows with nothing to count are absent.
     *
     * @param  array<int, array{taxonomy: string, count: int}>  $rows
     * @return array<int, int>
     */
    private static function counts(Model $context, array $rows): array
    {
        $generic = [];
        $posts = [];

        foreach ($rows as $id => $row) {
            if (in_array($row['taxonomy'], self::GENERIC_TAXONOMIES, true)) {
                $generic[] = $id;
            } else {
                $posts[] = $id;
            }
        }

        $counts = [];

        if ($generic !== []) {
            $query = self::query($context)
                ->from('term_relationships')
                ->whereIn('term_taxonomy_id', $generic);
            $counts = self::grouped($query, 'term_taxonomy_id');
        }

        if ($posts !== []) {
            $query = self::query($context)
                ->from('term_relationships as tr')
                ->join('posts as p', 'p.ID', '=', 'tr.object_id')
                ->leftJoin('posts as parent', function (JoinClause $join): void {
                    $join->on('parent.ID', '=', 'p.post_parent');
                })
                ->whereIn('tr.term_taxonomy_id', $posts)
                // An attachment counts through its parent: an inherit
                // attachment with post_parent = 0 has no parent row, so
                // parent.post_status is NULL and it never counts.
                ->where(function (Builder $query): void {
                    $query->where('p.post_status', 'publish')
                        ->orWhere(function (Builder $query): void {
                            $query->where('p.post_status', 'inherit')
                                ->where('p.post_type', 'attachment')
                                ->where('parent.post_status', 'publish');
                        });
                });
            $counts += self::grouped($query, 'tr.term_taxonomy_id');
        }

        return $counts;
    }

    /**
     * Runs the query grouped by the term_taxonomy_id column.
     *
     * @return array<int, int>
     */
    private static function grouped(Builder $query, string $column): array
    {
        $counts = [];

        $found = $query
            ->select([$column.' as id'])
            ->selectRaw('count(*) as aggregate')
            ->groupBy($column)
            ->sharedLock()
            ->get();

        foreach ($found as $row) {
            $row = (array) $row;
            $counts[(int) $row['id']] = (int) $row['aggregate'];
        }

        return $counts;
    }

    /**
     * A fresh query on the model's connection that writes its table prefix.
     */
    private static function query(Model $context): Builder
    {
        return $context->newQueryWithoutScopes()->getQuery()->newQuery();
    }
}
