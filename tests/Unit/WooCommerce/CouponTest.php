<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\WooCommerce;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Model\Coupon;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

/**
 * @group TC-106
 */
#[Group('TC-106')]
class CouponTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        // Coupon 58 as the store dumps hold it.
        $this->coupon(58, 'pbsave10', [
            'discount_type' => 'percent',
            'coupon_amount' => '10',
            'individual_use' => 'no',
            'usage_limit' => '100',
            'usage_limit_per_user' => '0',
            'usage_count' => '1',
            'date_expires' => '2114294400',
            'free_shipping' => 'no',
            'exclude_sale_items' => 'no',
        ]);
    }

    protected function tearDown(): void
    {
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function coupon(int $id, string $code, array $meta = [], string $type = 'shop_coupon'): void
    {
        $this->db()->table('posts')->insert(['ID' => $id, 'post_type' => $type, 'post_title' => $code, 'post_name' => strtolower($code), 'post_status' => 'publish']);

        foreach ($meta as $key => $value) {
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    private function find(int $id): Coupon
    {
        $coupon = Coupon::query()->find($id);
        $this->assertInstanceOf(Coupon::class, $coupon);

        return $coupon;
    }

    public function test_a_coupon_reads_its_fields(): void
    {
        // Dates are UTC whatever the site's timezone.
        $this->db()->table('options')->insert(['option_name' => 'timezone_string', 'option_value' => 'Asia/Karachi']);

        $coupon = $this->find(58);

        $this->assertSame('pbsave10', $coupon->code);
        $this->assertSame('10.00', $coupon->amount);
        $this->assertSame('percent', $coupon->discount_type);
        $this->assertSame(1, $coupon->usage_count);
        $this->assertSame(100, $coupon->usage_limit);
        $this->assertFalse($coupon->individual_use);
        $this->assertFalse($coupon->free_shipping);
        $this->assertInstanceOf(Carbon::class, $coupon->expiry_date);
        $this->assertSame(2114294400, $coupon->expiry_date->getTimestamp());
        $this->assertSame('UTC', $coupon->expiry_date->getTimezone()->getName());
        $this->assertSame('2036-12-31 00:00:00', $coupon->expiry_date->format('Y-m-d H:i:s'));
    }

    public function test_yes_flags_are_true(): void
    {
        $this->coupon(70, 'freeship', ['individual_use' => 'yes', 'free_shipping' => 'yes']);

        $coupon = $this->find(70);

        $this->assertTrue($coupon->individual_use);
        $this->assertTrue($coupon->free_shipping);
    }

    public function test_missing_fields_have_their_defaults(): void
    {
        $this->coupon(71, 'bare');

        $coupon = $this->find(71);

        $this->assertNull($coupon->amount);
        $this->assertNull($coupon->discount_type);
        $this->assertSame(0, $coupon->usage_count);
        $this->assertNull($coupon->usage_limit);
        $this->assertNull($coupon->expiry_date);
        $this->assertFalse($coupon->individual_use);
        $this->assertFalse($coupon->free_shipping);
    }

    public function test_empty_and_zero_values_mean_no_limit_and_no_expiry(): void
    {
        $this->coupon(72, 'open', ['usage_limit' => '0', 'date_expires' => '', 'discount_type' => '', 'usage_count' => '']);
        $this->coupon(73, 'open2', ['usage_limit' => '', 'date_expires' => '0']);
        $this->coupon(74, 'odd', ['usage_limit' => 'abc', 'date_expires' => '99999999999999', 'coupon_amount' => 'abc']);

        foreach ([72, 73, 74] as $id) {
            $coupon = $this->find($id);
            $this->assertNull($coupon->usage_limit);
            $this->assertNull($coupon->expiry_date);
            $this->assertNull($coupon->discount_type);
            $this->assertSame(0, $coupon->usage_count);
            $this->assertNull($coupon->amount);
        }
    }

    public function test_the_amount_uses_the_sites_price_decimals(): void
    {
        $this->db()->table('options')->insert(['option_name' => 'woocommerce_price_num_decimals', 'option_value' => '0']);
        $this->coupon(75, 'half', ['coupon_amount' => '5.5']);

        $this->assertSame('10', $this->find(58)->amount);
        $this->assertSame('6', $this->find(75)->amount);
    }

    public function test_code_matches_case_insensitively(): void
    {
        $this->coupon(76, 'SUMMER');
        // Another post type with the same title is never a coupon.
        $this->coupon(77, 'pbsave10', [], 'post');

        $this->assertSame([58], Coupon::code('PBSAVE10')->get()->modelKeys());
        $this->assertSame([58], Coupon::code('PbSave10')->get()->modelKeys());
        $this->assertSame([58], Coupon::query()->code('pbsave10')->get()->modelKeys());
        $this->assertSame([76], Coupon::code('summer')->get()->modelKeys());
        $this->assertSame([], Coupon::code('nothing')->get()->modelKeys());
    }

    public function test_coupon_queries_only_return_coupons(): void
    {
        $this->coupon(78, 'a post', [], 'post');

        $this->assertSame([58], Coupon::all()->modelKeys());
    }

    public function test_post_loads_coupons_as_coupon_once_registered(): void
    {
        $this->assertNotInstanceOf(Coupon::class, Post::query()->find(58));

        Post::registerPostType('shop_coupon', Coupon::class);

        $this->assertInstanceOf(Coupon::class, Post::query()->find(58));
    }

    public function test_a_multisite_prefix_reads_its_own_coupons(): void
    {
        WordPressSchema::create($this->db()->getPdo(), 'wp_2_');
        $this->db()->table('2_posts')->insert(['ID' => 58, 'post_type' => 'shop_coupon', 'post_title' => 'sitetwo', 'post_status' => 'publish']);
        $this->db()->table('2_postmeta')->insert(['post_id' => 58, 'meta_key' => 'coupon_amount', 'meta_value' => '1.2345']);
        $this->db()->table('2_options')->insert(['option_name' => 'woocommerce_price_num_decimals', 'option_value' => '3']);

        $coupon = (new Coupon)->setTablePrefix('wp_2_')->newQuery()->code('SITETWO')->first();

        $this->assertInstanceOf(Coupon::class, $coupon);
        $this->assertSame('sitetwo', $coupon->code);
        $this->assertSame('1.235', $coupon->amount);
        $this->assertSame('10.00', $this->find(58)->amount);
    }
}
