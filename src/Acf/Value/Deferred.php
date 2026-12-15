<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Value;

/**
 * A sub-field value built the first time it is read. A group, row or
 * layout holds one in place of a value that is costly to build (a clone's
 * nested containers) and swaps in the built value on first access.
 *
 * @internal
 */
final class Deferred
{
    /** @var callable(): mixed */
    private $build;

    /**
     * @param  callable(): mixed  $build
     */
    public function __construct(callable $build)
    {
        $this->build = $build;
    }

    /**
     * The built value.
     */
    public function value(): mixed
    {
        return ($this->build)();
    }
}
