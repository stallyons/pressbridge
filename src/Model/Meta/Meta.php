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
     * Changes each time the meta_key of a row that a key index has read
     * changes, so the key indexes of meta collections know to rebuild.
     */
    private static int $keyVersion = 0;

    /** Whether a key index has read this row's meta_key. */
    private bool $keyIndexed = false;

    /**
     * @internal Read by MetaCollection.
     */
    public static function keyVersion(): int
    {
        return self::$keyVersion;
    }

    /**
     * The row's meta_key, read for a key index: a later change to it
     * makes every index rebuild.
     *
     * @internal Called by MetaCollection.
     */
    public function keyForIndex(): mixed
    {
        $this->keyIndexed = true;

        return $this->getAttribute('meta_key');
    }

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        if ($key === 'meta_key') {
            $this->keyChanged();
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $sync
     * @return $this
     */
    public function setRawAttributes(array $attributes, $sync = false)
    {
        if (($attributes['meta_key'] ?? null) !== ($this->attributes['meta_key'] ?? null)) {
            $this->keyChanged();
        }

        return parent::setRawAttributes($attributes, $sync);
    }

    /**
     * @return $this
     */
    public function discardChanges()
    {
        if (($this->original['meta_key'] ?? null) !== ($this->attributes['meta_key'] ?? null)) {
            $this->keyChanged();
        }

        return parent::discardChanges();
    }

    /**
     * @param  mixed  $offset
     */
    public function offsetUnset($offset): void
    {
        if ($offset === 'meta_key') {
            $this->keyChanged();
        }

        parent::offsetUnset($offset);
    }

    /**
     * Tells the key indexes that read this row to rebuild. Rows no index
     * has read (being hydrated or created) change nothing.
     */
    private function keyChanged(): void
    {
        if ($this->keyIndexed) {
            self::$keyVersion++;
        }
    }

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
