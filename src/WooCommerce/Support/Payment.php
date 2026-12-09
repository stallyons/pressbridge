<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use InvalidArgumentException;
use Stallyons\PressBridge\WooCommerce\Model\Order;

/**
 * How an order was paid: the payment method's id and title, and the
 * gateway's transaction id. Each is null when the order has none.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @implements Arrayable<string, string|null>
 */
class Payment implements Arrayable, Jsonable
{
    /** The payment method's id ("bacs", "stripe"...). */
    public ?string $method = null;

    /** The payment method's title, as the customer saw it. */
    public ?string $method_title = null;

    /** The payment gateway's transaction id. */
    public ?string $transaction_id = null;

    /**
     * Reads the payment fields of the order, from either storage. Empty
     * fields are null.
     */
    public function __construct(Order $order)
    {
        $this->method = $order->fieldText('payment_method');
        $this->method_title = $order->fieldText('payment_method_title');
        $this->transaction_id = $order->fieldText('transaction_id');
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'method_title' => $this->method_title,
            'transaction_id' => $this->transaction_id,
        ];
    }

    /**
     * @param  int  $options
     */
    public function toJson($options = 0): string
    {
        $json = json_encode($this->toArray(), $options);

        if ($json === false) {
            throw new InvalidArgumentException('The order payment could not be converted to JSON: '.json_last_error_msg());
        }

        return $json;
    }
}
