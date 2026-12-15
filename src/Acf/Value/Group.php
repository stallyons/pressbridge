<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Value;

use ArrayAccess;
use ArrayIterator;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;

/**
 * The value of an ACF group field: its sub-field values by sub-field name,
 * each typed by its own definition. Read them as properties
 * (`$group->title`), as array keys (`$group['title']`), by iterating, or
 * with toArray(). A sub-field without a value reads as null. Read-only.
 *
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 * @implements Arrayable<string, mixed>
 */
class Group implements Arrayable, ArrayAccess, IteratorAggregate, JsonSerializable
{
    /**
     * A group holding these sub-field values.
     *
     * @param  array<string, mixed>  $values  sub-field values by sub-field name
     */
    public function __construct(private array $values) {}

    /**
     * A sub-field's value, or null when the group has no such sub-field.
     */
    public function __get(string $name): mixed
    {
        return $this->value($name);
    }

    /**
     * Whether the sub-field has a value that isn't null.
     */
    public function __isset(string $name): bool
    {
        return $this->value($name) !== null;
    }

    /**
     * Whether the sub-field has a value that isn't null.
     *
     * @param  mixed  $offset
     */
    public function offsetExists($offset): bool
    {
        return is_string($offset) && $this->value($offset) !== null;
    }

    /**
     * A sub-field's value, or null when the group has no such sub-field.
     *
     * @param  mixed  $offset
     */
    public function offsetGet($offset): mixed
    {
        return is_string($offset) ? $this->value($offset) : null;
    }

    /**
     * Always throws: a group value is read-only.
     *
     * @param  mixed  $offset
     * @param  mixed  $value
     *
     * @throws LogicException
     */
    public function offsetSet($offset, $value): void
    {
        throw new LogicException('An ACF group value is read-only.');
    }

    /**
     * Always throws: a group value is read-only.
     *
     * @param  mixed  $offset
     *
     * @throws LogicException
     */
    public function offsetUnset($offset): void
    {
        throw new LogicException('An ACF group value is read-only.');
    }

    /**
     * The sub-field values by name, in the definition's order.
     *
     * @return ArrayIterator<string, mixed>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->values());
    }

    /**
     * The sub-field values by name, in the definition's order.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->values();
    }

    /**
     * The sub-field values by name, for json_encode().
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->values();
    }

    /**
     * The sub-field values for serialize(), every value built.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return ['values' => $this->values()];
    }

    /**
     * Restores the values serialize() kept.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        $values = $data['values'] ?? [];
        /** @var array<string, mixed> $values */
        $values = is_array($values) ? $values : [];
        $this->values = $values;
    }

    /**
     * What var_dump(), print_r() and dd() show: toArray().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->toArray();
    }

    /**
     * Whether the value holds this sub-field (its value may be null).
     */
    protected function hasValue(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    /**
     * A sub-field's value (built now if it was deferred), or null when the
     * group has no such sub-field.
     */
    private function value(string $name): mixed
    {
        $value = $this->values[$name] ?? null;

        if ($value instanceof Deferred) {
            $value = $this->values[$name] = $value->value();
        }

        return $value;
    }

    /**
     * Every sub-field value, deferred ones built.
     *
     * @return array<string, mixed>
     */
    private function values(): array
    {
        foreach ($this->values as $name => $value) {
            if ($value instanceof Deferred) {
                $this->values[$name] = $value->value();
            }
        }

        return $this->values;
    }
}
