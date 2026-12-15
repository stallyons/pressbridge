<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Carbon\CarbonInterface;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\FieldType;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The type registry and the scalar casters.
 */
class TypesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Acf::resetTypes();
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Carbon::setTestNow();
        Container::getInstance()->forgetInstance(UppercaseType::class);
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>|null  $field
     */
    private function cast(string $type, mixed $raw, ?array $field = null): mixed
    {
        $post = new Post;

        return Types::cast($type, $raw, $field ?? ['type' => $type], $post, new AdvancedCustomFields($post));
    }

    public function test_numbers_are_typed(): void
    {
        foreach (['number', 'range'] as $type) {
            $this->assertSame(42, $this->cast($type, '42'));
            $this->assertSame(-3, $this->cast($type, '-3'));
            $this->assertSame(7.5, $this->cast($type, '7.5'));
            $this->assertNull($this->cast($type, ''));
            $this->assertNull($this->cast($type, null));
            $this->assertNull($this->cast($type, 'abc'));
        }
    }

    public function test_true_false(): void
    {
        $this->assertTrue($this->cast('true_false', '1'));
        $this->assertFalse($this->cast('true_false', '0'));
        $this->assertFalse($this->cast('true_false', ''));
        $this->assertFalse($this->cast('true_false', null));
    }

    public function test_text_types_return_the_stored_string(): void
    {
        foreach (['text', 'textarea', 'email', 'url', 'password', 'wysiwyg', 'oembed', 'color_picker'] as $type) {
            $this->assertSame('stored', $this->cast($type, 'stored'), $type);
            $this->assertSame('', $this->cast($type, ''), $type);
            $this->assertNull($this->cast($type, null), $type);
        }
    }

    public function test_choice_fields(): void
    {
        foreach (['select', 'radio', 'button_group'] as $type) {
            $this->assertSame('green', $this->cast($type, 'green'), $type);
            $this->assertNull($this->cast($type, null), $type);
            $this->assertNull($this->cast($type, ''), $type);
        }

        $multiple = ['type' => 'select', 'multiple' => 1];
        $this->assertSame(['red', 'blue'], $this->cast('select', ['red', 'blue'], $multiple));
        $this->assertSame([], $this->cast('select', null, $multiple));
        $this->assertSame([], $this->cast('select', '', $multiple));
        $this->assertSame(['red'], $this->cast('select', 'red', $multiple));

        $this->assertSame([], $this->cast('checkbox', ''));
        $this->assertSame([], $this->cast('checkbox', null));
        $this->assertSame(['one', 'two'], $this->cast('checkbox', ['one', 'two']));
        $this->assertSame(['one'], $this->cast('checkbox', 'one'));
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_empty_dates_are_null(): void
    {
        foreach (['date_picker', 'date_time_picker', 'time_picker'] as $type) {
            $this->assertNull($this->cast($type, ''), $type);
            $this->assertNull($this->cast($type, null), $type);
        }
    }

    public function test_dates(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 10, 9, 0, 0));

        $date = $this->cast('date_picker', '20260115');
        $this->assertInstanceOf(CarbonInterface::class, $date);
        $this->assertSame('2026-01-15 00:00:00', $date->format('Y-m-d H:i:s'));
        $this->assertSame(date_default_timezone_get(), $date->getTimezone()->getName());

        $dateTime = $this->cast('date_time_picker', '2026-01-15 14:30:00');
        $this->assertInstanceOf(CarbonInterface::class, $dateTime);
        $this->assertSame('2026-01-15 14:30:00', $dateTime->format('Y-m-d H:i:s'));
        $this->assertSame(date_default_timezone_get(), $dateTime->getTimezone()->getName());

        $time = $this->cast('time_picker', '14:30:00');
        $this->assertInstanceOf(CarbonInterface::class, $time);
        $this->assertSame('2026-12-10 14:30:00', $time->format('Y-m-d H:i:s'));
    }

    public function test_unparseable_date_is_null(): void
    {
        foreach (['date_picker', 'date_time_picker', 'time_picker'] as $type) {
            $this->assertNull($this->cast($type, 'garbage'), $type);
            $this->assertNull($this->cast($type, ['20260115']), $type);
        }

        $this->assertNull($this->cast('date_picker', '20261345'));
    }

    public function test_link_and_map_arrays(): void
    {
        $link = ['title' => 'Home', 'url' => 'https://example.test', 'target' => ''];
        $map = ['address' => 'Lahore', 'lat' => 31.5, 'lng' => 74.3, 'zoom' => 14];

        $this->assertSame($link, $this->cast('link', $link));
        $this->assertSame($map, $this->cast('google_map', $map));
        $this->assertNull($this->cast('link', 'https://example.test'));
        $this->assertNull($this->cast('google_map', 'Lahore'));
        $this->assertNull($this->cast('link', null));
        $this->assertNull($this->cast('google_map', ''));
    }

    public function test_broken_serialized_value_is_raw(): void
    {
        $this->assertSame([], $this->cast('checkbox', 'a:2:{i:0;s:3:"one"'));
        $this->assertSame([], $this->cast('select', 'a:2:{i:0;s:3:"one"', ['type' => 'select', 'multiple' => '1']));
    }

    /**
     * @group TC-101
     */
    #[Group('TC-101')]
    public function test_custom_type(): void
    {
        Acf::registerType('table', fn ($raw) => strtoupper($raw));

        $this->assertTrue(Types::has('table'));
        $this->assertSame('X', $this->cast('table', 'x'));

        Acf::registerType('text', fn ($raw) => 'overridden');
        $this->assertSame('overridden', $this->cast('text', 'x'));

        Acf::resetTypes();
        $this->assertSame('x', $this->cast('text', 'x'));
        $this->assertFalse(Types::has('table'));
    }

    /**
     * @group TC-101
     */
    #[Group('TC-101')]
    public function test_custom_type_receives_field_owner_and_reader(): void
    {
        $seen = [];
        Acf::registerType('table', function ($raw, ?array $field, Model $owner, AdvancedCustomFields $reader) use (&$seen) {
            $seen = [$raw, $field, $owner, $reader];

            return 'done';
        });

        $post = new Post;
        $reader = new AdvancedCustomFields($post);
        $field = ['type' => 'table', 'key' => 'field_t'];

        $this->assertSame('done', Types::cast('table', 'raw', $field, $post, $reader));
        $this->assertSame(['raw', $field, $post, $reader], $seen);
    }

    /**
     * @group TC-101
     */
    #[Group('TC-101')]
    public function test_class_string_caster_is_resolved_through_the_container(): void
    {
        Acf::registerType('shout', UppercaseType::class);
        $this->assertSame('X', $this->cast('shout', 'x'));

        $bound = new UppercaseType('!');
        Container::getInstance()->instance(UppercaseType::class, $bound);
        Acf::registerType('shout', UppercaseType::class);
        $this->assertSame('X!', $this->cast('shout', 'x'));
    }

    public function test_an_invalid_caster_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Acf::registerType('broken', 'NoSuchClassOrFunction');
    }

    public function test_unknown_type_returns_raw(): void
    {
        $this->assertSame('3', $this->cast('pb_addon_type', '3'));
        $this->assertSame(['a'], $this->cast('pb_other_addon_type', ['a']));
        $this->assertFalse(Types::has('pb_addon_type'));
        $this->assertTrue(Types::has('repeater'));
    }

    public function test_helper_names(): void
    {
        $this->assertSame('date_picker', Types::normalise('datePicker'));
        $this->assertSame('image', Types::normalise('img'));
        $this->assertSame('true_false', Types::normalise('boolean'));
        $this->assertSame('post_object', Types::normalise('post'));
        $this->assertSame('taxonomy', Types::normalise('term'));
        $this->assertSame('wysiwyg', Types::normalise('editor'));
        $this->assertSame('oembed', Types::normalise('embed'));
        $this->assertSame('number', Types::normalise('number'));
        $this->assertSame('google_map', Types::normalise('googleMap'));
        $this->assertSame('true_false', Types::normalise('trueFalse'));
    }
}

/**
 * A class-string caster for the registry tests.
 */
final class UppercaseType implements FieldType
{
    public function __construct(private string $suffix = '') {}

    public function cast(mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed
    {
        return strtoupper((string) $raw).$this->suffix;
    }
}
