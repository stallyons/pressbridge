<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Store;

/**
 * Where an ACF reader finds its stored values: meta rows, option rows or a
 * block's data. Names are stored names (`hero`, `_hero`), not field keys.
 *
 * @internal
 */
interface ValueStore
{
    /**
     * The stored value of the name, unserialized safely, or null when absent.
     */
    public function raw(string $name): mixed;

    /**
     * Every name whose `_{name}` reference row holds a field key (`field_…`),
     * in stored order, each once.
     *
     * @return iterable<int, string>
     */
    public function referenceNames(): iterable;

    /**
     * The number of stored rows.
     */
    public function size(): int;

    /**
     * The number of stored rows loaded so far, without loading more: at
     * most size(), and equal to it once every row is loaded.
     */
    public function knownSize(): int;
}
