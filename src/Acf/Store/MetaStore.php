<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Store;

use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;

/**
 * Values stored in a model's meta rows (posts, terms, users, comments),
 * read through its `meta` relation: eager-load it (`Post::with('meta')`)
 * and reading runs no meta queries.
 *
 * @internal
 */
final class MetaStore implements ValueStore
{
    private Model $owner;

    public function __construct(Model $owner)
    {
        $this->owner = $owner;
    }

    public function raw(string $name): mixed
    {
        if (method_exists($this->owner, 'getRawMeta')) {
            return $this->owner->getRawMeta($name);
        }

        return $this->meta()?->__get($name);
    }

    /**
     * @return iterable<int, string>
     */
    public function referenceNames(): iterable
    {
        $seen = [];

        foreach ($this->completeMeta() ?? [] as $row) {
            $metaKey = $row->getAttribute('meta_key');

            if (! is_string($metaKey) || strlen($metaKey) < 2 || $metaKey[0] !== '_') {
                continue;
            }

            $name = substr($metaKey, 1);
            $value = $row->getAttribute('meta_value');

            if (isset($seen[$name]) || ! is_string($value) || ! str_starts_with($value, 'field_')) {
                continue;
            }

            $seen[$name] = true;

            yield $name;
        }
    }

    public function size(): int
    {
        return $this->completeMeta()?->count() ?? 0;
    }

    /**
     * The owner's meta rows as loaded (loading them once when they are not).
     *
     * @return MetaCollection<array-key, Meta>|null
     */
    private function meta(): ?MetaCollection
    {
        $meta = $this->owner->getRelationValue('meta');

        return $meta instanceof MetaCollection ? $meta : null;
    }

    /**
     * Every meta row of the owner: a partial withMeta() load is completed first.
     *
     * @return MetaCollection<array-key, Meta>|null
     */
    private function completeMeta(): ?MetaCollection
    {
        $meta = $this->meta();

        if ($meta !== null && ! $meta->isComplete() && method_exists($this->owner, 'resolveMissingMeta')) {
            $complete = $this->owner->resolveMissingMeta();

            return $complete instanceof MetaCollection ? $complete : $meta;
        }

        return $meta;
    }
}
