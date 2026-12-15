<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Value;

/**
 * One row of an ACF flexible content field: the name of its layout, its
 * sub-field values by sub-field name (read like a repeater row), and the
 * row's stored index. Read-only.
 *
 * `layout()` and `getType()` give the layout name. For code written for
 * Corcel's ACF add-on, `$layout->type` gives the layout name and
 * `$layout->fields` a Group of the values, unless the layout has a
 * sub-field of that name: a sub-field always wins. toArray() and JSON put
 * the layout name first under `acf_fc_layout`, as get_field() does.
 */
class Layout extends Row
{
    /** The key get_field() gives the layout name under. */
    private const LAYOUT_KEY = 'acf_fc_layout';

    private string $layout;

    /**
     * A row of this layout holding these sub-field values, stored at this index.
     *
     * @param  array<string, mixed>  $values  sub-field values by sub-field name
     */
    public function __construct(string $layout, array $values, int $index)
    {
        parent::__construct($values, $index);
        $this->layout = $layout;
    }

    /**
     * The layout's name.
     */
    public function layout(): string
    {
        return $this->layout;
    }

    /**
     * The layout's name (the name tbruckmaier/corcel-acf uses).
     */
    public function getType(): string
    {
        return $this->layout;
    }

    /**
     * The values, row index and layout name for serialize().
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return parent::__serialize() + ['layout' => $this->layout];
    }

    /**
     * Restores the values, row index and layout name serialize() kept.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        parent::__unserialize($data);
        $this->layout = is_string($data['layout'] ?? null) ? $data['layout'] : '';
    }

    /**
     * A sub-field's value. Without a sub-field of that name, `type` gives
     * the layout name and `fields` a Group of the values.
     */
    public function __get(string $name): mixed
    {
        if ($name === 'type' && ! $this->hasValue('type')) {
            return $this->layout;
        }

        if ($name === 'fields' && ! $this->hasValue('fields')) {
            return new Group(parent::toArray());
        }

        return parent::__get($name);
    }

    /**
     * Whether `$layout->{$name}` reads a value that isn't null.
     */
    public function __isset(string $name): bool
    {
        if (($name === 'type' || $name === 'fields') && ! $this->hasValue($name)) {
            return true;
        }

        return parent::__isset($name);
    }

    /**
     * Whether the sub-field has a value that isn't null; `acf_fc_layout` is
     * always set.
     *
     * @param  mixed  $offset
     */
    public function offsetExists($offset): bool
    {
        return $offset === self::LAYOUT_KEY || parent::offsetExists($offset);
    }

    /**
     * A sub-field's value, or the layout name for `acf_fc_layout`.
     *
     * @param  mixed  $offset
     */
    public function offsetGet($offset): mixed
    {
        return $offset === self::LAYOUT_KEY ? $this->layout : parent::offsetGet($offset);
    }

    /**
     * The layout name under `acf_fc_layout`, then the sub-field values by
     * name, as get_field() returns a layout.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [self::LAYOUT_KEY => $this->layout] + parent::toArray();
    }

    /**
     * The layout name under `acf_fc_layout`, then the sub-field values by
     * name, for json_encode().
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
