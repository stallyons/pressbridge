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
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Support\AcfKeyPattern;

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

    /** How many path segments findByPath() reads at most. */
    private const MAX_PATH_SEGMENTS = 64;

    /**
     * The page at a URL path such as "about/team", or null. The rule follows
     * the paths WordPress resolved on the content fixture
     * (tests/fixtures/content/paths.json, sample names in brackets):
     *
     * - Leading and trailing slashes are ignored ("child-outer-slashes"), but
     *   an empty segment inside the path finds nothing ("child-double-slash",
     *   "child-extra-slashes"); an empty path finds nothing ("empty"). A path
     *   of more than 64 segments finds nothing, without a query.
     * - The walk starts at a top-level page (post_parent = 0) and each segment
     *   must be a child of the page found for the one before it: a child's slug
     *   on its own ("child-slug-alone", "grandchild-slug-alone") or under the
     *   wrong parent ("wrong-parent", "missing-child") finds nothing, a deeper
     *   path works ("grandchild"), and pages that share a slug are told apart
     *   by their parents ("duplicate-top-level", "duplicate-under-about",
     *   "duplicate-under-other").
     * - A segment matches a post_name equal to the segment, to the segment
     *   percent-decoded, or to the decoded segment percent-encoded with
     *   lowercase hex, which is how WordPress stores non-Latin slugs: the raw
     *   UTF-8, upper- and lowercase encoded forms all find the page
     *   ("non-latin-slug", "non-latin-slug-encoded-upper",
     *   "non-latin-slug-encoded-lower"). ASCII letters match in any case
     *   ("mixed-case-child", "mixed-case-top-level"). Accents are not folded:
     *   "café" is stored as "cafe" and only "cafe" finds it ("accented-slug",
     *   "accented-slug-encoded", "accented-slug-stored"), whatever the
     *   database collation. A slug stored with capitals (WordPress never
     *   stores one) is found by other cases only where the collation ignores
     *   case, as MySQL's and MariaDB's defaults do.
     * - No status filter: drafts, private, trashed and auto-draft pages are found
     *   ("draft-child", "private", "trashed", "auto-draft"). A page trashed
     *   through WordPress has its slug renamed to "<slug>__trashed", so only that
     *   slug finds it ("trashed-by-wordpress", "trashed-by-wordpress-stored").
     * - The post type: $type when given (a string or a list), else the class's
     *   own post type (Page: "page"), else "page" ("post-type" finds the post
     *   "pb-about" with $type "post"). type() called earlier is not read. On a
     *   class with a fixed post type, a $type naming any other type throws
     *   InvalidArgumentException: Page::findByPath($path, 'post') could never
     *   find anything; use Post::findByPath($path, 'post').
     *
     * The path is walked on a bare query: this builder's connection and
     * table prefix (the query's own, so on() and a per-instance prefix are
     * kept), the post type above, and nothing else: no global or local
     * scopes, columns, limit, offset or order. The scopes and columns of this
     * builder (global scopes included, minus any removed with
     * withoutGlobalScope()) then apply to the posts the path leads to, by ID
     * after any order of their own; its limit and offset are dropped there,
     * as the posts are already known. So Page::published()->findByPath('a/b')
     * finds a published "b" under a draft "a", and not a draft "b", and a
     * global status scope behaves the same way. Both queries run on the same
     * connection. Two queries in all. When the path leads
     * to several posts (not possible through WordPress's own editor), the
     * first by ID that passes the scopes wins.
     *
     * @param  string|array<int, string>|null  $type
     * @return TModel|null
     *
     * @throws InvalidArgumentException when $type contradicts the class's post type
     */
    public function findByPath(string $path, string|array|null $type = null): ?Post
    {
        $model = $this->getModel();
        $fixed = $model->fixedPostType();
        $types = $type === null ? [$fixed ?? 'page'] : array_values(array_map('strval', (array) $type));

        if ($fixed !== null && array_diff($types, [$fixed]) !== []) {
            throw new InvalidArgumentException(sprintf(
                '%s only reads "%s" posts; call findByPath() on Post (or a class of that type) to find another type.',
                get_class($model),
                $fixed
            ));
        }

        $segments = self::pathSegments($path);
        if ($segments === null) {
            return null;
        }

        $names = array_map([self::class, 'slugForms'], $segments);
        $queried = [];
        foreach ($names as $forms) {
            foreach ($forms as $form) {
                $queried[$form] = true;
                $queried[self::asciiLower($form)] = true;
            }
        }

        $key = $model->getKeyName();
        // A bare builder on this query's connection and grammar (so its table
        // prefix): no global or local scopes, columns, limit, offset or order.
        $candidates = $model->newEloquentBuilder($this->getQuery()->newQuery())
            ->setModel($model)
            ->whereIn($model->qualifyColumn('post_name'), array_keys($queried))
            ->whereIn($model->qualifyColumn('post_type'), $types)
            ->toBase()
            ->get([$model->qualifyColumn($key), $model->qualifyColumn('post_parent'), $model->qualifyColumn('post_name')]);

        $parents = [0];
        foreach ($names as $forms) {
            $lowered = array_map([self::class, 'asciiLower'], $forms);
            $found = [];
            foreach ($candidates as $candidate) {
                $row = (array) $candidate;
                if (in_array((int) $row['post_parent'], $parents, true)
                    && in_array(self::asciiLower((string) $row['post_name']), $lowered, true)) {
                    $found[] = (int) $row[$key];
                }
            }

            if ($found === []) {
                return null;
            }

            $parents = array_values(array_unique($found));
        }

        // The posts the path leads to are known, so a limit or offset chained
        // before this call has nothing to page through.
        $final = (clone $this)->whereKey($parents)->orderBy($model->qualifyColumn($key));
        $final->getQuery()->limit = null;
        $final->getQuery()->offset = null;

        /** @var TModel|null $post */
        $post = $final->first();

        return $post;
    }

    /**
     * The segments of a path, or null when it is empty, has an empty segment
     * between two slashes, or has more than MAX_PATH_SEGMENTS segments.
     *
     * @return list<string>|null
     */
    private static function pathSegments(string $path): ?array
    {
        $path = trim($path, '/');
        if ($path === '') {
            return null;
        }

        $segments = explode('/', $path);
        if (count($segments) > self::MAX_PATH_SEGMENTS || in_array('', $segments, true)) {
            return null;
        }

        return $segments;
    }

    /**
     * The post_name values a path segment matches: itself, decoded, and
     * decoded then encoded with lowercase hex.
     *
     * @return list<string>
     */
    private static function slugForms(string $segment): array
    {
        $decoded = rawurldecode($segment);
        $encoded = (string) preg_replace_callback(
            '/%[0-9A-F]{2}/',
            static fn (array $match): string => strtolower($match[0]),
            rawurlencode($decoded)
        );

        return array_values(array_unique([$segment, $decoded, $encoded]));
    }

    /**
     * Lowercases A-Z only, whatever the locale, so accents and other bytes
     * stay as they are.
     */
    private static function asciiLower(string $value): string
    {
        return strtr($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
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
     * A * in the name stands for a repeater or flexible content row number
     * ("team_*_name", also nested), with every operator; the rest of the
     * name is literal. It matches stored rows, so a row past the stored
     * count or a hidden flexible row can match too. It needs MySQL, MariaDB
     * (REGEXP) or SQLite (GLOB, where * is a digit followed by anything);
     * other drivers throw InvalidArgumentException.
     *
     * @return $this
     */
    public function whereAcf(string $name, mixed $operatorOrValue, mixed $value = null): static
    {
        if (func_num_args() < 3) {
            if (is_string($operatorOrValue) && strtolower(trim($operatorOrValue)) === 'contains') {
                throw new InvalidArgumentException('whereAcf(): "contains" needs a value, the ID to find: whereAcf($name, \'contains\', $id).');
            }

            if (AcfKeyPattern::has($name)) {
                $this->hasMetaPattern($name, $operatorOrValue);
            } else {
                $this->hasMeta($name, $operatorOrValue);
            }

            return $this;
        }

        if (! is_string($operatorOrValue)) {
            throw new InvalidArgumentException('The whereAcf() operator must be a string.');
        }

        if (strtolower(trim($operatorOrValue)) !== 'contains') {
            if (AcfKeyPattern::has($name)) {
                $this->hasMetaPattern($name, $value, $operatorOrValue);
            } else {
                $this->hasMeta($name, $value, $operatorOrValue);
            }

            return $this;
        }

        $id = $this->acfId($value);

        // The ID is digits only, so the patterns hold no wildcards, regex
        // metacharacters or escapes; they are bound, never put in the SQL.
        return $this->whereHas('meta', static function (Builder $meta) use ($name, $id): void {
            $column = $meta->qualifyColumn('meta_value');
            AcfKeyPattern::apply($meta, $meta->qualifyColumn('meta_key'), $name);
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
