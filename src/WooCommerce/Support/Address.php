<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * A billing or shipping address, read once from its source (an order or a
 * customer). Each field is text, or null when it is missing or empty.
 * Billing addresses also have email and phone.
 *
 * Fields read as properties ($address->city); reading a field the address
 * does not have throws, as in Corcel.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @implements Arrayable<string, string|null>
 */
class Address implements Arrayable, Jsonable, JsonSerializable
{
    public const BILLING = 'billing';

    public const SHIPPING = 'shipping';

    /** The fields of every address. */
    private const FIELDS = [
        'first_name',
        'last_name',
        'company',
        'address_1',
        'address_2',
        'city',
        'state',
        'postcode',
        'country',
    ];

    /** The fields only billing addresses have. */
    private const BILLING_FIELDS = ['email', 'phone'];

    protected string $type;

    /** @var array<string, string|null> */
    protected array $attributes = [];

    /**
     * @param  string  $type  "billing" or "shipping"
     *
     * @throws InvalidArgumentException for any other type
     */
    public function __construct(AddressSource $source, string $type)
    {
        if ($type !== self::BILLING && $type !== self::SHIPPING) {
            throw new InvalidArgumentException('An address type must be "billing" or "shipping".');
        }

        $this->type = $type;
        $keys = $type === self::BILLING ? [...self::FIELDS, ...self::BILLING_FIELDS] : self::FIELDS;

        foreach ($keys as $key) {
            $this->attributes[$key] = self::text($source->addressField($type, $key));
        }
    }

    /**
     * "billing" or "shipping".
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * @param  int  $options
     */
    public function toJson($options = 0): string
    {
        $json = json_encode($this->toArray(), $options);

        if ($json === false) {
            throw new InvalidArgumentException('The address could not be converted to JSON: '.json_last_error_msg());
        }

        return $json;
    }

    /**
     * @return array<string, string|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @throws InvalidArgumentException when the address has no such field
     */
    public function __get(string $key): ?string
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->attributes[$key];
        }

        throw new InvalidArgumentException("The address has no field \"{$key}\".");
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    /**
     * Text, or null for a missing or empty value or one that is not text.
     */
    private static function text(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
