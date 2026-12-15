<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Store;

use Stallyons\PressBridge\Acf\Support\FieldKey;
use Stallyons\PressBridge\Support\Serialization;

/**
 * Values stored in an ACF block's `data` attribute: the same names and
 * `_{name}` references as meta rows (`members_0_name`, `_members_0_name`),
 * with the JSON types kept (a repeater count may be the integer 2).
 *
 * The data comes from post content, so anything but a keyed array (a
 * missing attribute, null, a string, a list) reads as a block without
 * values. String values that look serialized are unserialized as meta
 * values are, never into objects.
 *
 * @internal
 */
final class BlockStore implements ValueStore
{
    /** @var array<array-key, mixed> */
    private array $data;

    public function __construct(mixed $data)
    {
        $this->data = is_array($data) && ! self::isList($data) ? $data : [];
    }

    public function raw(string $name): mixed
    {
        if (! array_key_exists($name, $this->data)) {
            return null;
        }

        $value = $this->data[$name];

        return is_string($value) ? Serialization::maybeUnserialize($value) : $value;
    }

    /**
     * @return iterable<int, string>
     */
    public function referenceNames(): iterable
    {
        foreach ($this->data as $storedName => $value) {
            $name = FieldKey::referencedName($storedName, $value);

            if ($name !== null) {
                yield $name;
            }
        }
    }

    public function size(): int
    {
        return count($this->data);
    }

    public function knownSize(): int
    {
        return $this->size();
    }

    /**
     * Whether the keys are 0..n-1 in order (a JSON array, not an object).
     *
     * @param  array<array-key, mixed>  $data
     */
    private static function isList(array $data): bool
    {
        $expected = 0;

        foreach (array_keys($data) as $key) {
            if ($key !== $expected++) {
                return false;
            }
        }

        return true;
    }
}
