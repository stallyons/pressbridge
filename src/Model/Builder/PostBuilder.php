<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Stallyons\PressBridge\Model\Taxonomy;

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
    /** How many category levels inCategories() and notInCategories() walk at most. */
    private const MAX_TREE_DEPTH = 100;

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
     * Posts in at least one of the categories. An int is a term_id, a string
     * is a slug (so "2024" is a slug). A category that does not exist matches
     * nothing, so a list of only unknown categories gives no posts.
     *
     * With $includeChildren, the posts of every category below them match too.
     * The categories and their trees are read when the scope is applied (one
     * query for the categories, then one per level below them), so a query
     * run later uses the tree as it was then. Without it, no query runs
     * until the posts are fetched.
     *
     * @param  int|string|array<int, int|string>  $categories
     * @return $this
     */
    public function inCategories(int|string|array $categories, bool $includeChildren = false): static
    {
        return $this->whereExists($this->categoryLinks((array) $categories, $includeChildren));
    }

    /**
     * Posts in none of the categories (an int is a term_id, a string a slug).
     * An unknown category excludes nothing. With $includeChildren, posts of
     * every category below them are excluded too; see inCategories().
     *
     * @param  int|string|array<int, int|string>  $categories
     * @return $this
     */
    public function notInCategories(int|string|array $categories, bool $includeChildren = false): static
    {
        return $this->whereNotExists($this->categoryLinks((array) $categories, $includeChildren));
    }

    /**
     * Posts written by any of the users.
     *
     * @param  int|array<int, int>  $ids
     * @return $this
     */
    public function byAuthors(int|array $ids): static
    {
        return $this->whereIn($this->getModel()->qualifyColumn('post_author'), (array) $ids);
    }

    /**
     * Posts written by none of the users.
     *
     * @param  int|array<int, int>  $ids
     * @return $this
     */
    public function notByAuthors(int|array $ids): static
    {
        return $this->whereNotIn($this->getModel()->qualifyColumn('post_author'), (array) $ids);
    }

    /**
     * The subquery that finds a link between the post and one of the
     * categories.
     *
     * @param  array<int|string, int|string>  $categories
     * @return Closure(QueryBuilder): void
     */
    private function categoryLinks(array $categories, bool $includeChildren): Closure
    {
        $ids = [];
        $slugs = [];

        foreach ($categories as $category) {
            if (is_int($category)) {
                $ids[] = $category;
            } else {
                $slugs[] = $category;
            }
        }

        $postKey = $this->getModel()->qualifyColumn('ID');

        if ($includeChildren) {
            $taxonomyIds = $this->categoryTreeIds($ids, $slugs);

            return static function (QueryBuilder $query) use ($taxonomyIds, $postKey): void {
                $query->selectRaw('1')
                    ->from('term_relationships')
                    ->whereColumn('term_relationships.object_id', $postKey)
                    ->whereIn('term_relationships.term_taxonomy_id', $taxonomyIds);
            };
        }

        return static function (QueryBuilder $query) use ($ids, $slugs, $postKey): void {
            $query->selectRaw('1')
                ->from('term_relationships')
                ->join('term_taxonomy', 'term_taxonomy.term_taxonomy_id', '=', 'term_relationships.term_taxonomy_id')
                ->whereColumn('term_relationships.object_id', $postKey)
                ->where('term_taxonomy.taxonomy', 'category');

            if ($slugs === []) {
                $query->whereIn('term_taxonomy.term_id', $ids);

                return;
            }

            $query->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id');

            if ($ids === []) {
                $query->whereIn('terms.slug', $slugs);

                return;
            }

            $query->where(static function (QueryBuilder $query) use ($ids, $slugs): void {
                $query->whereIn('term_taxonomy.term_id', $ids)->orWhereIn('terms.slug', $slugs);
            });
        };
    }

    /**
     * The term_taxonomy_ids of the categories and of every category below
     * them, read from the post's database (connection and table prefix): one
     * query for the categories, then one query per level below them, all
     * branches at once. A category already seen (overlapping lists, a cycle)
     * is walked once, and the walk stops after 100 levels.
     *
     * @param  list<int>  $ids
     * @param  list<string>  $slugs
     * @return list<int>
     */
    private function categoryTreeIds(array $ids, array $slugs): array
    {
        if ($ids === [] && $slugs === []) {
            return [];
        }

        $model = $this->getModel();
        $category = (new Taxonomy)
            ->setConnection($model->getConnectionName())
            ->setTablePrefix($model->getTablePrefix());
        $rows = static fn (): QueryBuilder => $category->newModelQuery()->toBase()
            ->select(['term_taxonomy_id', Taxonomy::PARENT_KEY])
            ->where('taxonomy', 'category');

        $found = $rows()
            ->where(static function (QueryBuilder $query) use ($ids, $slugs): void {
                if ($ids !== []) {
                    $query->orWhereIn('term_id', $ids);
                }

                if ($slugs !== []) {
                    $query->orWhereIn('term_id', static function (QueryBuilder $query) use ($slugs): void {
                        $query->select('term_id')->from('terms')->whereIn('slug', $slugs);
                    });
                }
            })
            ->get();

        $taxonomyIds = [];
        $seen = [];

        for ($depth = 0; $depth <= self::MAX_TREE_DEPTH; $depth++) {
            $level = [];

            foreach ($found as $row) {
                $row = (array) $row;
                $key = (int) $row[Taxonomy::PARENT_KEY];

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $taxonomyIds[(int) $row['term_taxonomy_id']] = true;
                $level[] = $key;
            }

            if ($level === [] || $depth === self::MAX_TREE_DEPTH) {
                break;
            }

            $found = $rows()->whereIn('parent', $level)->orderBy('term_taxonomy_id')->get();
        }

        return array_keys($taxonomyIds);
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

    /**
     * Posts whose ACF field (the meta key $name; a group's sub-field is
     * "group_sub") matches. With two arguments the operator is "=".
     *
     * "contains" finds an ID in a serialized list (relationship, taxonomy,
     * multiple post objects or users): the value is an ID of 1 or more (an
     * int, a string of digits, or a model, whose key is used), matched in its
     * string form s:N:"42"; and its integer form i:42;, so 42 never matches
     * 142. "contains" with no value throws InvalidArgumentException rather
     * than compare the field to the string "contains". On MySQL and
     * MariaDB only list values match, in lists of digit
     * IDs: a list holding a non-digit value before the ID does not match. On
     * SQLite "contains N" can also match any list with more than N entries,
     * whatever its values (i:N; is also the key of entry N + 1).
     *
     * Every other operator is hasMeta()'s, with its semantics: for example
     * "!=" matches posts that have the field with another value, not posts
     * without the field. An unknown operator throws InvalidArgumentException.
     *
     * @return $this
     */
    public function whereAcf(string $name, mixed $operatorOrValue, mixed $value = null): static
    {
        if (func_num_args() < 3) {
            if (is_string($operatorOrValue) && strtolower(trim($operatorOrValue)) === 'contains') {
                throw new InvalidArgumentException('whereAcf(): "contains" needs a value, the ID to find: whereAcf($name, \'contains\', $id).');
            }

            $this->hasMeta($name, $operatorOrValue);

            return $this;
        }

        if (! is_string($operatorOrValue)) {
            throw new InvalidArgumentException('The whereAcf() operator must be a string.');
        }

        if (strtolower(trim($operatorOrValue)) !== 'contains') {
            $this->hasMeta($name, $value, $operatorOrValue);

            return $this;
        }

        $id = $this->acfId($value);

        // The ID is digits only, so the patterns hold no wildcards, regex
        // metacharacters or escapes; they are bound, never put in the SQL.
        return $this->whereHas('meta', static function (Builder $meta) use ($name, $id): void {
            $column = $meta->qualifyColumn('meta_value');
            $meta->where($meta->qualifyColumn('meta_key'), $name);
            $connection = $meta->getConnection();
            $driver = $connection instanceof Connection ? $connection->getDriverName() : '';

            if ($driver === 'mysql' || $driver === 'mariadb') {
                // Walks the list from the start, key then value, so the ID is
                // only found as a value, never as a list position. [{] reads
                // the same on MySQL 5.7, MySQL 8 and MariaDB regex engines.
                $meta->where($column, 'regexp', '^a:[0-9]+:[{](i:[0-9]+;(i:[0-9]+|s:[0-9]+:"[0-9]+");)*i:[0-9]+;(i:'.$id.'|s:'.strlen($id).':"'.$id.'");');

                return;
            }

            // Elsewhere (SQLite) LIKE can also match a list position i:ID;.
            $meta->where(static function (Builder $query) use ($column, $id): void {
                $query->where($column, 'like', '%s:'.strlen($id).':"'.$id.'";%')
                    ->orWhere($column, 'like', '%i:'.$id.';%');
            });
        });
    }

    /**
     * The ID a whereAcf() "contains" looks for, as a string of digits.
     */
    private function acfId(mixed $value): string
    {
        if ($value instanceof Model) {
            $value = $value->getKey();
        }

        if (is_int($value) && $value >= 1) {
            return (string) $value;
        }

        if (is_string($value) && preg_match('/^0*[1-9][0-9]*$/', $value) === 1) {
            return ltrim($value, '0');
        }

        throw new InvalidArgumentException('whereAcf() "contains" needs an ID of 1 or more: an integer, a string of digits or a model.');
    }
}
