<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\TermMeta;

/**
 * A row of the WordPress terms table: the name and slug of a category, tag
 * or other taxonomy term.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $term_id
 * @property string $name
 * @property string $slug
 * @property int $term_group
 * @property-read Taxonomy|null $taxonomy
 * @property-read MetaCollection<int, TermMeta> $meta
 * @property-read MetaCollection<int, TermMeta> $fields
 */
class Term extends Model
{
    use AdvancedCustomFields;
    use MetaFields;

    protected $table = 'terms';

    protected $primaryKey = 'term_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'slug',
        'term_group',
    ];

    /** @var class-string<TermMeta> */
    protected string $metaClass = TermMeta::class;

    protected string $metaForeignKey = 'term_id';

    /**
     * The term_taxonomy row of this term.
     *
     * @return HasOne<Taxonomy, $this>
     */
    public function taxonomy(): HasOne
    {
        return $this->hasOne(Taxonomy::class, 'term_id');
    }

    /**
     * Terms that have a term_taxonomy row in the given taxonomy, or in any
     * taxonomy of a list. A term in several listed taxonomies appears once.
     * It is not named taxonomy() because that is the relation.
     *
     * @param  Builder<static>  $query
     * @param  string|list<string>  $taxonomy
     */
    public function scopeInTaxonomy(Builder $query, string|array $taxonomy): void
    {
        $query->whereHas('taxonomy', function (Builder $rows) use ($taxonomy): void {
            $column = $rows->getModel()->qualifyColumn('taxonomy');

            if (is_array($taxonomy)) {
                $rows->whereIn($column, $taxonomy);
            } else {
                $rows->where($column, $taxonomy);
            }
        });
    }
}
