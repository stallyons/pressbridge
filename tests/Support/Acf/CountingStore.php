<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Acf;

use Stallyons\PressBridge\Acf\Store\ValueStore;

/**
 * A value store that counts what is asked of the store it wraps.
 */
final class CountingStore implements ValueStore
{
    public int $reads = 0;

    public int $sizes = 0;

    public function __construct(private ValueStore $store) {}

    public function raw(string $name): mixed
    {
        $this->reads++;

        return $this->store->raw($name);
    }

    public function referenceNames(): iterable
    {
        return $this->store->referenceNames();
    }

    public function size(): int
    {
        $this->sizes++;

        return $this->store->size();
    }

    public function knownSize(): int
    {
        return $this->store->knownSize();
    }
}
