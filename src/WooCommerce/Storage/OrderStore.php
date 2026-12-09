<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Stallyons\PressBridge\Model\Meta\Meta;

/**
 * One way WooCommerce keeps orders: in posts, or in its own order tables.
 * Table names are unprefixed; queries add the model's table prefix.
 *
 * @internal
 */
interface OrderStore
{
    /** The public order fields every store maps. */
    public const FIELDS = [
        'status',
        'currency',
        'total',
        'tax',
        'shipping',
        'shipping_tax',
        'discount_total',
        'customer_id',
        'billing_email',
        'payment_method',
        'payment_method_title',
        'transaction_id',
        'date_created',
        'date_paid',
        'date_completed',
        'parent_id',
        'customer_note',
    ];

    /**
     * "hpos" or "posts".
     */
    public function name(): string;

    /**
     * The table holding one row per order.
     */
    public function table(): string;

    /**
     * The primary key of that table.
     */
    public function keyName(): string;

    /**
     * Limits a query on table() to orders: no refunds, placeholders or
     * other rows.
     *
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public function typeConstraint(EloquentBuilder|QueryBuilder $query): void;

    /**
     * The column holding the status, stored with its "wc-" prefix.
     */
    public function statusColumn(): string;

    /**
     * The column holding the creation date, in UTC.
     */
    public function dateCreatedColumn(): string;

    /**
     * @return class-string<Meta>
     */
    public function metaModel(): string;

    /**
     * The meta table's column holding the order id.
     */
    public function metaForeignKey(): string;

    /**
     * Where this store keeps a public field (one of FIELDS).
     *
     * @throws InvalidArgumentException for any other name
     */
    public function field(string $public): FieldLocation;

    /**
     * The number of decimals the site shows prices with.
     */
    public function priceDecimals(): int;
}
