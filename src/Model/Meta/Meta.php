<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Support\Serialization;

/**
 * A row of a WordPress meta table (postmeta, termmeta, usermeta, commentmeta).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property string|null $meta_key
 * @property string|null $meta_value
 * @property-read mixed $value
 */
abstract class Meta extends Model
{
    protected $primaryKey = 'meta_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['meta_key', 'meta_value'];

    /** @var list<string> */
    protected $appends = ['value'];

    /**
     * The stored value, unserialized when WordPress serialized it. Objects
     * are never instantiated: they read back as __PHP_Incomplete_Class.
     */
    public function getValueAttribute(): mixed
    {
        $value = $this->getAttribute('meta_value');

        return is_string($value) ? Serialization::maybeUnserialize($value) : $value;
    }

    /**
     * @param  array<array-key, static>  $models
     * @return MetaCollection<array-key, static>
     */
    public function newCollection(array $models = [])
    {
        /** @var MetaCollection<array-key, static> $collection */
        $collection = new MetaCollection($models);

        return $collection;
    }
}
