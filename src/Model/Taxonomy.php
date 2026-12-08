<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Stallyons\PressBridge\Concerns\TaxonomyScope;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\TaxonomyBuilder;
use Stallyons\PressBridge\Model\Meta\TermMeta;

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
 * @property-read Collection<int, Post> $posts
 * @property-read Collection<int, TermMeta> $meta
 *
 * @method static TaxonomyBuilder<static> query()
 * @method static TaxonomyBuilder<static> category()
 * @method static TaxonomyBuilder<static> menu()
 * @method static TaxonomyBuilder<static> name(string $taxonomy)
 * @method static TaxonomyBuilder<static> slug(?string $slug = null)
 */
class Taxonomy extends Model
{
    use TaxonomyScope;

    /** The name of the global scope that constrains subclasses to their taxonomy. */
    public const SCOPE = 'taxonomy';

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
     * The parent taxonomy row. $taxonomy->parent is the parent column (its
     * term_taxonomy_id); this relation gives the model.
     *
     * @return BelongsTo<Taxonomy, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Taxonomy::class, 'parent', 'term_taxonomy_id');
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
