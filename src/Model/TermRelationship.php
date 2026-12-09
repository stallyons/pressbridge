<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Model;

/**
 * A row of the WordPress term_relationships table: one object (post)
 * in one taxonomy term. The key is the pair (object_id, term_taxonomy_id);
 * getKeyName() gives object_id, as in Corcel, but saves and deletes match
 * both columns. find(), getKey() and is() look only at object_id, as in
 * Corcel: find(5) gives one of object 5's rows, and two rows of the same
 * object compare equal with is().
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $object_id
 * @property int $term_taxonomy_id
 * @property int $term_order
 * @property-read Post|null $post
 * @property-read Taxonomy|null $taxonomy
 */
class TermRelationship extends Model
{
    /** The columns that together identify a row. */
    private const KEY_COLUMNS = ['object_id', 'term_taxonomy_id'];

    protected $table = 'term_relationships';

    protected $primaryKey = 'object_id';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'object_id');
    }

    /**
     * @return BelongsTo<Taxonomy, $this>
     */
    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(Taxonomy::class, 'term_taxonomy_id');
    }

    /**
     * Updates and deletes match the whole key, so they never touch the
     * object's other rows.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        foreach (self::KEY_COLUMNS as $column) {
            $query->where($column, '=', $this->keyValueForQuery($column));
        }

        return $query;
    }

    /**
     * refresh() and fresh() read the same row.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query)
    {
        return $this->setKeysForSaveQuery($query);
    }

    private function keyValueForQuery(string $column): mixed
    {
        return array_key_exists($column, $this->original) ? $this->original[$column] : $this->getAttribute($column);
    }
}
