<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Builder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStore;

/**
 * Query scopes for WooCommerce orders. Each one works on both order
 * storages; a raw where() on a column name depends on the storage.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @template TModel of Order
 *
 * @extends Builder<TModel>
 */
class OrderBuilder extends Builder
{
    /** The prefix WooCommerce stores order statuses with. */
    private const STATUS_PREFIX = 'wc-';

    /** Relations the accessors read, loaded before any other eager load. */
    private const DETAILS = ['meta', 'operationalData'];

    /**
     * Orders with this status, or any of these statuses. A status may be
     * given with or without its "wc-" prefix ("completed" or
     * "wc-completed"). An empty list matches nothing.
     *
     * @param  string|array<array-key, string|int>  $status
     * @return $this
     */
    public function status(string|array $status): static
    {
        $values = [];

        foreach ((array) $status as $name) {
            $name = (string) $name;
            $name = str_starts_with($name, self::STATUS_PREFIX) ? substr($name, strlen(self::STATUS_PREFIX)) : $name;
            $values[] = self::STATUS_PREFIX.$name;
            $values[] = $name;
        }

        $this->whereIn($this->store()->qualifiedStatusColumn(), array_values(array_unique($values)));

        return $this;
    }

    /**
     * @return $this
     */
    public function cancelled(): static
    {
        return $this->status('cancelled');
    }

    /**
     * @return $this
     */
    public function completed(): static
    {
        return $this->status('completed');
    }

    /**
     * @return $this
     */
    public function failed(): static
    {
        return $this->status('failed');
    }

    /**
     * @return $this
     */
    public function onHold(): static
    {
        return $this->status('on-hold');
    }

    /**
     * @return $this
     */
    public function pending(): static
    {
        return $this->status('pending');
    }

    /**
     * @return $this
     */
    public function processing(): static
    {
        return $this->status('processing');
    }

    /**
     * @return $this
     */
    public function refunded(): static
    {
        return $this->status('refunded');
    }

    /**
     * Orders placed by the user with this ID.
     *
     * @return $this
     */
    public function customer(int $userId): static
    {
        $store = $this->store();
        $location = $store->field('customer_id');

        if ($location->isMeta()) {
            $this->whereHas('meta', static function (Builder $meta) use ($location, $userId): void {
                $meta->where($meta->qualifyColumn('meta_key'), $location->name())
                    ->where($meta->qualifyColumn('meta_value'), (string) $userId);
            });

            return $this;
        }

        $this->where($store->table().'.'.$location->name(), $userId);

        return $this;
    }

    /**
     * Newest first. Without a column, or with "date_created", by the
     * creation date.
     *
     * @param  Expression<literal-string|int|float>|string|null  $column
     * @return $this
     */
    public function latest($column = null)
    {
        return parent::latest($this->dateColumn($column));
    }

    /**
     * Oldest first. Without a column, or with "date_created", by the
     * creation date.
     *
     * @param  Expression<literal-string|int|float>|string|null  $column
     * @return $this
     */
    public function oldest($column = null)
    {
        return parent::oldest($this->dateColumn($column));
    }

    /**
     * Eager-loads what the accessors read, so reading them (and toArray())
     * runs no further queries: the meta, plus the operational data and the
     * address rows where the store keeps orders in its own tables.
     *
     * @return $this
     */
    public function withDetails(): static
    {
        $this->with('meta');

        if ($this->store()->name() === OrderStorage::HPOS) {
            $this->with(['operationalData', 'addresses']);
        }

        return $this;
    }

    /**
     * The details load first, so relations keyed on an accessor (customer)
     * read them instead of querying per order.
     *
     * @param  array<int, TModel>  $models
     * @return array<int, TModel>
     */
    public function eagerLoadRelations(array $models)
    {
        $this->eagerLoad = array_intersect_key($this->eagerLoad, array_flip(self::DETAILS)) + $this->eagerLoad;

        return parent::eagerLoadRelations($models);
    }

    private function store(): OrderStore
    {
        return $this->getModel()->orderStore();
    }

    /**
     * @param  Expression<literal-string|int|float>|string|null  $column
     * @return Expression<literal-string|int|float>|string
     */
    private function dateColumn($column)
    {
        return $column === null || $column === 'date_created' ? $this->store()->qualifiedDateCreatedColumn() : $column;
    }
}
