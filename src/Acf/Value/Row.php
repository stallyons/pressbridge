<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Value;

/**
 * One row of an ACF repeater: its sub-field values by sub-field name, read
 * like a group (`$row->name`, `$row['name']`, iteration, toArray()), plus
 * the row's stored index. Read-only.
 */
class Row extends Group
{
    private int $index;

    /**
     * A row holding these sub-field values, stored at this index.
     *
     * @param  array<string, mixed>  $values  sub-field values by sub-field name
     */
    public function __construct(array $values, int $index)
    {
        parent::__construct($values);
        $this->index = $index;
    }

    /**
     * The row's stored index (0 for the first row).
     */
    public function index(): int
    {
        return $this->index;
    }

    /**
     * The values and the row index for serialize().
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return parent::__serialize() + ['index' => $this->index];
    }

    /**
     * Restores the values and the row index serialize() kept.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        parent::__unserialize($data);
        $this->index = is_int($data['index'] ?? null) ? $data['index'] : 0;
    }
}
