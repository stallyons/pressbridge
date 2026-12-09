<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields;
use Stallyons\PressBridge\Concerns\TaxonomyScope;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\TaxonomyBuilder;
use Stallyons\PressBridge\Model\Meta\TermMeta;
use Stallyons\PressBridge\Model\Relations\TaxonomyChildren;
use Stallyons\PressBridge\Model\Relations\TaxonomyParent;

/**
 * A row of the WordPress term_taxonomy table: a term in one taxonomy
 * (category, post_tag, nav_menu, a custom taxonomy...). The term's name,
 * slug and term_group read through it ($taxonomy->name).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $term_taxonomy_id
 * @property int $term_id
 * @property string $description
 * @property int $parent
 * @property int $count
 * @property-read string|null $name
 * @property-read string|null $slug
 * @property-read int|null $term_group
 * @property-read Term|null $term
 * @property-read Collection<int, static> $children
 * @property-read Collection<int, Post> $posts
 * @property-read Collection<int, TermMeta> $meta
 *
 * @method static TaxonomyBuilder<static> query()
 * @method static TaxonomyBuilder<static> category()
 * @method static TaxonomyBuilder<static> menu()
 * @method static TaxonomyBuilder<static> name(string|list<string> $taxonomy)
 * @method static TaxonomyBuilder<static> childrenOf(Taxonomy|int $termId)
 * @method static TaxonomyBuilder<static> slug(?string $slug = null)
 */
class Taxonomy extends Model
{
    use AdvancedCustomFields;
    use TaxonomyScope;

    /** The name of the global scope that constrains subclasses to their taxonomy. */
    public const SCOPE = 'taxonomy';

    /**
     * The column the parent column points at. WordPress stores the parent
     * term's term_id in term_taxonomy.parent (not its term_taxonomy_id).
     */
    public const PARENT_KEY = 'term_id';

    /** How many levels ancestors() and descendants() walk at most. */
    private const MAX_DEPTH = 100;

    /** The columns of the WordPress term_taxonomy table (the same from WordPress 4.4 to 7.1). */
    private const COLUMNS = ['term_taxonomy_id', 'term_id', 'taxonomy', 'description', 'parent', 'count'];

    /** The term columns read through the taxonomy. */
    private const TERM_COLUMNS = ['name', 'slug', 'term_group'];

    protected $table = 'term_taxonomy';

    protected $primaryKey = 'term_taxonomy_id';

    public $timestamps = false;

    /**
     * Defaults for the columns WordPress declares NOT NULL without a database
     * default (description), so a new row saves on a strict-mode connection.
     * parent and count have database defaults too; they are listed to match.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['description' => '', 'parent' => 0, 'count' => 0];

    /** @var list<string> */
    protected $with = ['term'];

    /**
     * The taxonomy every instance of this class has (null: any taxonomy).
     * Untyped, so subclasses can declare it as Corcel subclasses do. Inside
     * the class, $this->taxonomy is this property; the column is read with
     * getAttribute('taxonomy').
     *
     * @var string|null
     */
    protected $taxonomy = null;

    /**
     * @param  QueryBuilder  $query
     * @return TaxonomyBuilder<static>
     */
    public function newEloquentBuilder($query)
    {
        /** @var TaxonomyBuilder<static> $builder */
        $builder = new TaxonomyBuilder($query);

        return $builder;
    }

    /**
     * The term (name, slug) of this row, or null for a row whose term is missing.
     *
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'term_id');
    }

    /**
     * The parent taxonomy row: the row of the same taxonomy whose term_id is
     * this row's parent column. $taxonomy->parent is still the column (the
     * parent term's term_id); this relation gives the model. Subclasses
     * (Category, Tag...) get parents of their own class.
     *
     * @return BelongsTo<static, $this>
     */
    public function parent(): BelongsTo
    {
        $instance = $this->newRelatedInstance(static::class);

        return new TaxonomyParent($instance->newQuery(), $this, 'parent', self::PARENT_KEY, 'parent');
    }

    /**
     * The direct children: rows of the same taxonomy whose parent column is
     * this row's term_id.
     *
     * @return HasMany<static, $this>
     */
    public function children(): HasMany
    {
        $instance = $this->newRelatedInstance(static::class);

        return new TaxonomyChildren($instance->newQuery(), $this, $instance->qualifyColumn('parent'), self::PARENT_KEY);
    }

    /**
     * The ancestors, from the parent up to the root, read one query per
     * level. The walk stops at a top-level row (parent 0), a parent that
     * does not exist, a term already seen (a cycle), or after 100 levels.
     *
     * @return Collection<int, static>
     */
    public function ancestors(): Collection
    {
        $ancestors = [];
        $seen = [(int) $this->getAttribute('term_id') => true];
        $current = $this;

        while (count($ancestors) < self::MAX_DEPTH) {
            $parentId = (int) ($current->getAttributes()['parent'] ?? 0);

            if ($parentId === 0 || isset($seen[$parentId])) {
                break;
            }

            $parent = $current->parent()->first();

            if (! $parent instanceof static) {
                break;
            }

            $ancestors[] = $parent;
            $seen[$parentId] = true;
            $current = $parent;
        }

        return $this->newCollection($ancestors);
    }

    /**
     * Every row below this one in the same taxonomy, breadth-first: level by
     * level, and inside a level in the order of their parents. One query per
     * level. A term already seen (a cycle) is skipped, and the walk stops
     * after 100 levels.
     *
     * @return Collection<int, static>
     */
    public function descendants(): Collection
    {
        $descendants = [];
        $termId = (int) $this->getAttribute('term_id');

        if ($termId <= 0) {
            return $this->newCollection([]);
        }

        $seen = [$termId => true];
        $level = [$termId];
        $taxonomy = $this->getAttribute('taxonomy');
        $related = $this->newRelatedInstance(static::class);

        for ($depth = 0; $depth < self::MAX_DEPTH && $level !== []; $depth++) {
            $query = $related->newQuery()
                ->whereIn($related->qualifyColumn('parent'), $level)
                ->orderBy($related->getQualifiedKeyName());

            if (is_string($taxonomy) && $taxonomy !== '') {
                $query->where($related->qualifyColumn('taxonomy'), $taxonomy);
            }

            $byParent = [];

            foreach ($query->get() as $row) {
                $byParent[(int) ($row->getAttributes()['parent'] ?? 0)][] = $row;
            }

            $next = [];

            foreach ($level as $parentId) {
                foreach ($byParent[$parentId] ?? [] as $row) {
                    $childId = (int) $row->getAttribute('term_id');

                    if (isset($seen[$childId])) {
                        continue;
                    }

                    $seen[$childId] = true;
                    $descendants[] = $row;
                    $next[] = $childId;
                }
            }

            $level = $next;
        }

        return $this->newCollection($descendants);
    }

    /**
     * Posts (of any post type) in this taxonomy term. Registered post types
     * load as their classes.
     *
     * @return BelongsToMany<Post, $this>
     */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'term_relationships', 'term_taxonomy_id', 'object_id');
    }

    /**
     * The term's meta rows, joined on term_id.
     *
     * @return HasMany<TermMeta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany(TermMeta::class, 'term_id', 'term_id');
    }

    /**
     * Keys that are not the taxonomy's own read the term's attribute
     * ($taxonomy->name). A row without a term reads null for them.
     *
     * @param  string  $key
     * @return mixed
     */
    public function __get($key)
    {
        if (! $this->forwardsToTerm($key)) {
            return parent::__get($key);
        }

        $term = $this->getRelationValue('term');

        if ($term instanceof Term) {
            return $term->getAttribute((string) $key);
        }

        return null;
    }

    /**
     * isset() and empty() agree with __get().
     *
     * @param  string  $key
     * @return bool
     */
    public function __isset($key)
    {
        if (! $this->forwardsToTerm($key)) {
            return parent::__isset($key);
        }

        $term = $this->getRelationValue('term');

        return $term instanceof Term && $term->getAttribute((string) $key) !== null;
    }

    /**
     * Whether the key reads the term: it is not an attribute, column,
     * accessor, method or loaded relation of the taxonomy, and it is a term
     * column or an attribute of the loaded term.
     */
    private function forwardsToTerm(mixed $key): bool
    {
        if (! is_string($key)
            || $key === ''
            || array_key_exists($key, $this->attributes)
            || in_array($key, self::COLUMNS, true)
            || method_exists($this, $key)
            || $this->relationLoaded($key)
            || $this->hasGetMutator($key)
            || $this->hasAttributeMutator($key)) {
            return false;
        }

        if (in_array($key, self::TERM_COLUMNS, true)) {
            return true;
        }

        $term = $this->relationLoaded('term') ? $this->getRelation('term') : null;

        return $term instanceof Term
            && (array_key_exists($key, $term->getAttributes()) || $term->hasGetMutator($key) || $term->hasAttributeMutator($key));
    }

    /**
     * Classes with a fixed taxonomy write it on insert when none was set.
     * Done here rather than in a model event, so it also works without an
     * event dispatcher (plain PHP through Database::connect()).
     *
     * @param  Builder<static>  $query
     * @return bool
     */
    protected function performInsert(Builder $query)
    {
        if (is_string($this->taxonomy) && $this->taxonomy !== '' && (string) $this->getAttribute('taxonomy') === '') {
            $this->setAttribute('taxonomy', $this->taxonomy);
        }

        return parent::performInsert($query);
    }
}
