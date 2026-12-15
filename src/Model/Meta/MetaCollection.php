<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Meta rows of one object. Reading a property gives the value of the first
 * row with that meta_key (null when there is none), as WordPress's
 * single-value read does. Reads go through an index of the keys, built on
 * the first read and rebuilt when the rows, or a row's meta_key, change.
 *
 * A collection loaded by withMeta() with a list of keys holds only those
 * rows. Reading a key outside the list loads all of the owner's meta once,
 * then answers from it; iteration, count() and the other collection methods
 * see only the rows that were loaded.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @template TKey of array-key
 * @template TModel of Meta
 *
 * @extends Collection<TKey, TModel>
 */
class MetaCollection extends Collection
{
    /** @var list<string>|null */
    private ?array $loadedKeys = null;

    /** @var array<array-key, true> the loaded keys, as keys */
    private array $loadedKeySet = [];

    private ?Model $owner = null;

    /**
     * The position of the first row of each meta_key, built on the first
     * read and rebuilt when the rows or a row's meta_key change.
     *
     * @var array<array-key, array-key>|null
     */
    private ?array $keyIndex = null;

    /**
     * The rows the index was built from. Comparing it with the current rows
     * costs nothing while they are the same array.
     *
     * @var array<array-key, mixed>
     */
    private array $indexedItems = [];

    private int $indexedKeyVersion = -1;

    /**
     * Whether this collection was left whole: false only for a collection
     * that withMeta() marked partial and that has not loaded the rest yet.
     * Collections derived from one (filter(), where(), ...) and the result
     * of $post->meta()->where(...)->get() are never marked, so they report
     * true even when they hold only some rows.
     *
     * A partial collection keeps a reference to its post, which refers back
     * to it. PHP's cycle collector reclaims that pair, so it is safe in
     * long-running workers.
     */
    public function isComplete(): bool
    {
        return $this->loadedKeys === null;
    }

    /**
     * The meta keys a partial collection holds, or null when it is complete.
     *
     * @return list<string>|null
     */
    public function loadedKeys(): ?array
    {
        return $this->loadedKeys;
    }

    /**
     * Marks the collection as holding only these keys of the owner's meta.
     *
     * @internal Called by MetaRelation when it eager-loads some keys.
     *
     * @param  array<array-key, string>  $keys
     */
    public function markPartial(array $keys, Model $owner): static
    {
        $this->loadedKeys = array_values($keys);
        $this->loadedKeySet = array_fill_keys($this->loadedKeys, true);
        $this->owner = $owner;

        return $this;
    }

    /**
     * @param  string  $key
     */
    public function __get($key): mixed
    {
        return $this->findByKey((string) $key)?->value;
    }

    /**
     * The stored meta_value of the first row with this key, as read from
     * the database (not unserialized), or null.
     *
     * @internal
     */
    public function storedValue(string $key): mixed
    {
        return $this->findByKey($key)?->meta_value;
    }

    /**
     * @param  string  $key
     */
    public function __isset($key): bool
    {
        return $this->findByKey((string) $key) !== null;
    }

    /**
     * @return TModel|null
     */
    private function findByKey(string $key): ?Meta
    {
        if ($this->loadedKeys !== null && ! isset($this->loadedKeySet[$key])) {
            $this->loadMissingRows();
        }

        $position = $this->keyIndex()[$key] ?? null;
        $row = $position === null ? null : ($this->items[$position] ?? null);

        return $row instanceof Meta ? $row : null;
    }

    /**
     * The position of the first row of each meta_key.
     *
     * @return array<array-key, array-key>
     */
    private function keyIndex(): array
    {
        if ($this->keyIndex !== null && $this->indexedKeyVersion === Meta::keyVersion() && $this->indexedItems === $this->items) {
            // Equal rows in another array (an identity transform()): share
            // it again, so the next comparison is free.
            $this->indexedItems = $this->items;

            return $this->keyIndex;
        }

        $index = [];

        foreach ($this->items as $position => $row) {
            $rowKey = $row->keyForIndex();

            if (is_string($rowKey) && ! array_key_exists($rowKey, $index)) {
                $index[$rowKey] = $position;
            }
        }

        $this->indexedItems = $this->items;
        $this->indexedKeyVersion = Meta::keyVersion();

        return $this->keyIndex = $index;
    }

    /**
     * A collection restored from a cache builds its index again: the
     * change counter it was built against belongs to another process.
     */
    public function __wakeup(): void
    {
        $this->keyIndex = null;
        $this->indexedItems = [];
        $this->indexedKeyVersion = -1;
    }

    /**
     * Takes in every meta row of the owner and becomes complete.
     */
    private function loadMissingRows(): void
    {
        $owner = $this->owner;

        if ($owner !== null && method_exists($owner, 'resolveMissingMeta')) {
            $complete = $owner->resolveMissingMeta();

            if ($complete instanceof static) {
                $this->items = $complete->all();
            }
        }

        $this->loadedKeys = null;
        $this->loadedKeySet = [];
        $this->owner = null;
    }
}
