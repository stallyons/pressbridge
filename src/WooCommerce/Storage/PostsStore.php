<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Stallyons\PressBridge\Model\Meta\PostMeta;

/**
 * Orders kept as "shop_order" posts, their fields in postmeta (every
 * WooCommerce store before its own order tables, and stores that still use
 * posts).
 *
 * @internal
 */
final class PostsStore extends AbstractOrderStore
{
    public function name(): string
    {
        return 'posts';
    }

    public function table(): string
    {
        return 'posts';
    }

    public function keyName(): string
    {
        return 'ID';
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public function typeConstraint(EloquentBuilder|QueryBuilder $query): void
    {
        // Placeholder and refund posts have their own post types.
        $query->where($this->table().'.post_type', 'shop_order');
    }

    public function statusColumn(): string
    {
        return 'post_status';
    }

    public function dateCreatedColumn(): string
    {
        return 'post_date_gmt';
    }

    public function metaModel(): string
    {
        return PostMeta::class;
    }

    public function metaForeignKey(): string
    {
        return 'post_id';
    }

    protected function map(): array
    {
        return [
            'status' => FieldLocation::column('post_status'),
            'currency' => FieldLocation::meta('_order_currency'),
            'total' => FieldLocation::meta('_order_total'),
            'tax' => FieldLocation::meta('_order_tax'),
            'shipping' => FieldLocation::meta('_order_shipping'),
            'shipping_tax' => FieldLocation::meta('_order_shipping_tax'),
            'discount_total' => FieldLocation::meta('_cart_discount'),
            'customer_id' => FieldLocation::meta('_customer_user'),
            'billing_email' => FieldLocation::meta('_billing_email'),
            'payment_method' => FieldLocation::meta('_payment_method'),
            'payment_method_title' => FieldLocation::meta('_payment_method_title'),
            'transaction_id' => FieldLocation::meta('_transaction_id'),
            'date_created' => FieldLocation::column('post_date_gmt'),
            'date_paid' => FieldLocation::meta('_date_paid', '_paid_date'),
            'date_completed' => FieldLocation::meta('_date_completed', '_completed_date'),
            'parent_id' => FieldLocation::column('post_parent'),
            'customer_note' => FieldLocation::column('post_excerpt'),
        ];
    }
}
