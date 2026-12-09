<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Stallyons\PressBridge\WooCommerce\Model\Meta\OrderMeta;

/**
 * Orders kept in WooCommerce's own order tables ("High-Performance Order
 * Storage"): wc_orders, with wc_order_operational_data alongside (one row
 * per order), wc_order_addresses (a row per address) and wc_orders_meta.
 *
 * @internal
 */
final class HposStore extends AbstractOrderStore
{
    /** The side table holding one row per order. */
    public const OPERATIONAL_TABLE = 'wc_order_operational_data';

    /** The table holding an order's billing and shipping address rows. */
    public const ADDRESS_TABLE = 'wc_order_addresses';

    public function name(): string
    {
        return 'hpos';
    }

    public function table(): string
    {
        return 'wc_orders';
    }

    public function keyName(): string
    {
        return 'id';
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public function typeConstraint(EloquentBuilder|QueryBuilder $query): void
    {
        // Refunds share the table with type "shop_order_refund".
        $query->where($this->table().'.type', 'shop_order');
    }

    public function statusColumn(): string
    {
        return 'status';
    }

    public function dateCreatedColumn(): string
    {
        return 'date_created_gmt';
    }

    public function metaModel(): string
    {
        return OrderMeta::class;
    }

    public function metaForeignKey(): string
    {
        return 'order_id';
    }

    protected function map(): array
    {
        $operational = fn (string $column): FieldLocation => FieldLocation::sideColumn(self::OPERATIONAL_TABLE, $column, 'order_id');

        return [
            'status' => FieldLocation::column('status'),
            'currency' => FieldLocation::column('currency'),
            'total' => FieldLocation::column('total_amount'),
            'tax' => FieldLocation::column('tax_amount'),
            'shipping' => $operational('shipping_total_amount'),
            'shipping_tax' => $operational('shipping_tax_amount'),
            'discount_total' => $operational('discount_total_amount'),
            'customer_id' => FieldLocation::column('customer_id'),
            'billing_email' => FieldLocation::column('billing_email'),
            'payment_method' => FieldLocation::column('payment_method'),
            'payment_method_title' => FieldLocation::column('payment_method_title'),
            'transaction_id' => FieldLocation::column('transaction_id'),
            'date_created' => FieldLocation::column('date_created_gmt'),
            'date_paid' => $operational('date_paid_gmt'),
            'date_completed' => $operational('date_completed_gmt'),
            'parent_id' => FieldLocation::column('parent_order_id'),
            'customer_note' => FieldLocation::column('customer_note'),
        ];
    }
}
