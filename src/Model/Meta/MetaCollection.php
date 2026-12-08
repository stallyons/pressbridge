<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Illuminate\Database\Eloquent\Collection;

/**
 * Meta rows of one object. Reading a property gives the value of the first
 * row with that meta_key (null when there is none), as WordPress's
 * single-value read does.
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
    /**
     * @param  string  $key
     */
    public function __get($key): mixed
    {
        return $this->findByKey((string) $key)?->value;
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
        return $this->first(static fn (Meta $meta): bool => $meta->meta_key === $key);
    }
}
