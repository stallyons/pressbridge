<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

/**
 * Where an order storage keeps one public order field: a column of the
 * orders table, a column of a one-to-one side table, or a meta key.
 *
 * Dates: columns hold UTC. A meta date's key holds a Unix timestamp; its
 * fallback key (read only when the first is missing) holds the older
 * site-time string form.
 *
 * @internal
 */
final class FieldLocation
{
    private const COLUMN = 'column';

    private const SIDE_COLUMN = 'side';

    private const META = 'meta';

    private function __construct(
        private string $kind,
        private string $name,
        private ?string $table = null,
        private ?string $joinKey = null,
        private ?string $fallback = null,
    ) {}

    /**
     * A column of the orders table itself.
     */
    public static function column(string $column): self
    {
        return new self(self::COLUMN, $column);
    }

    /**
     * A column of a side table holding one row per order, joined on its
     * $joinKey column (the order id).
     */
    public static function sideColumn(string $table, string $column, string $joinKey): self
    {
        return new self(self::SIDE_COLUMN, $column, $table, $joinKey);
    }

    /**
     * A meta key, with an optional older key read when the first is missing.
     */
    public static function meta(string $key, ?string $fallback = null): self
    {
        return new self(self::META, $key, null, null, $fallback);
    }

    public function isColumn(): bool
    {
        return $this->kind === self::COLUMN;
    }

    public function isSideColumn(): bool
    {
        return $this->kind === self::SIDE_COLUMN;
    }

    public function isMeta(): bool
    {
        return $this->kind === self::META;
    }

    /**
     * The column name, or the meta key.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * The side table (unprefixed), or null for a column or meta key.
     */
    public function table(): ?string
    {
        return $this->table;
    }

    /**
     * The side table's column holding the order id, or null.
     */
    public function joinKey(): ?string
    {
        return $this->joinKey;
    }

    /**
     * The older meta key read when the first one is missing, or null.
     */
    public function fallback(): ?string
    {
        return $this->fallback;
    }
}
