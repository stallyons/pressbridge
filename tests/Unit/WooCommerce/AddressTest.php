<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Support\Address;
use Stallyons\PressBridge\WooCommerce\Support\AddressSource;
use Stallyons\PressBridge\WooCommerce\Support\BillingAddress;
use Stallyons\PressBridge\WooCommerce\Support\ShippingAddress;

/**
 * The address value objects, read from any source. Orders and customers
 * are tested with their own models.
 *
 * @group TC-106
 */
#[Group('TC-106')]
class AddressTest extends TestCase
{
    private const FIELDS = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'];

    /**
     * A source holding the given values, keyed "type.key", that records
     * what it was asked for.
     *
     * @param  array<string, mixed>  $values
     */
    private static function source(array $values): AddressSource
    {
        return new class($values) implements AddressSource
        {
            /** @var list<string> */
            public array $asked = [];

            /**
             * @param  array<string, mixed>  $values
             */
            public function __construct(private array $values) {}

            public function addressField(string $type, string $key): mixed
            {
                $this->asked[] = $type.'.'.$key;

                return $this->values[$type.'.'.$key] ?? null;
            }
        };
    }

    public function test_billing_has_corcels_keys_plus_email_and_phone(): void
    {
        $address = new BillingAddress(self::source(['billing.city' => 'San Francisco', 'billing.email' => 'a@example.test']));

        $this->assertSame([...self::FIELDS, 'email', 'phone'], array_keys($address->toArray()));
        $this->assertSame('San Francisco', $address->city);
        $this->assertSame('a@example.test', $address->email);
        $this->assertNull($address->phone);
        $this->assertSame('billing', $address->type());
        $this->assertInstanceOf(Address::class, $address);
    }

    public function test_shipping_has_corcels_keys_without_email_or_phone(): void
    {
        $source = self::source(['shipping.city' => 'Austin', 'shipping.email' => 'never@example.test']);
        $address = new ShippingAddress($source);

        $this->assertSame(self::FIELDS, array_keys($address->toArray()));
        $this->assertSame('Austin', $address->city);
        $this->assertSame('shipping', $address->type());
        $this->assertNotContains('shipping.email', $source->asked);
    }

    public function test_empty_and_missing_values_are_null(): void
    {
        $address = new BillingAddress(self::source(['billing.first_name' => '', 'billing.city' => null, 'billing.state' => ['not', 'text']]));

        $this->assertSame(array_fill_keys([...self::FIELDS, 'email', 'phone'], null), $address->toArray());
    }

    public function test_numbers_are_read_as_text(): void
    {
        $address = new ShippingAddress(self::source(['shipping.postcode' => 94103, 'shipping.address_1' => '0']));

        $this->assertSame('94103', $address->postcode);
        $this->assertSame('0', $address->address_1);
    }

    public function test_it_is_json_and_isset_aware(): void
    {
        $address = new ShippingAddress(self::source(['shipping.city' => 'Austin']));

        $this->assertSame($address->toArray(), json_decode($address->toJson(), true));
        $this->assertSame($address->toJson(), json_encode($address));
        $this->assertTrue(isset($address->city));
        $this->assertFalse(isset($address->state));
        $this->assertFalse(isset($address->email));
    }

    public function test_an_unknown_key_throws_like_corcel(): void
    {
        $address = new ShippingAddress(self::source([]));

        $this->expectException(InvalidArgumentException::class);
        $address->email;
    }

    public function test_the_type_must_be_billing_or_shipping(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Address(self::source([]), 'home');
    }
}
