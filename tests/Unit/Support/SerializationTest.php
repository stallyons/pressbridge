<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Support\Serialization;
use Stallyons\PressBridge\Tests\Support\WakeupProbe;
use Stallyons\PressBridge\Tests\TestCase;

class SerializationTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function serializedShapes(): array
    {
        return [
            'null' => ['N;', true],
            'bool' => ['b:1;', true],
            'int' => ['i:5;', true],
            'float' => ['d:0.5;', true],
            'string' => ['s:3:"abc";', true],
            'array' => ['a:0:{}', true],
            'object' => ['O:8:"stdClass":0:{}', true],
            'enum case' => ['E:6:"Suit:H";', true],
            'enum lookalike' => ['E:6:"Suit:H"}', false],
            'string lookalike' => ['s:not really', false],
            'array lookalike' => ['a:foo', false],
            'plain' => ['abc', false],
            'empty' => ['', false],
            'int without semicolon' => ['i:5', false],
            'string without semicolon' => ['s:3:"abc"', false],
        ];
    }

    /**
     * @dataProvider serializedShapes
     */
    #[DataProvider('serializedShapes')]
    public function test_is_serialized(string $value, bool $expected): void
    {
        $this->assertSame($expected, Serialization::isSerialized($value));
    }

    public function test_non_strings_are_not_serialized(): void
    {
        $this->assertFalse(Serialization::isSerialized(5));
        $this->assertFalse(Serialization::isSerialized(null));
        $this->assertFalse(Serialization::isSerialized(['a:0:{}']));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function storageForms(): array
    {
        return [
            'array' => [['a' => 1], 'a:1:{s:1:"a";i:1;}'],
            'object' => [(object) ['a' => 1], serialize((object) ['a' => 1])],
            'serialized-looking string' => ['s:3:"abc";', 's:10:"s:3:"abc";";'],
            'true' => [true, '1'],
            'false' => [false, ''],
            'null' => [null, ''],
            'int' => [5, '5'],
            'float' => [1.5, '1.5'],
            'plain string' => ['plain', 'plain'],
            'enum-case-looking string' => ['E:6:"Suit:H";', 's:13:"E:6:"Suit:H";";'],
        ];
    }

    /**
     * @dataProvider storageForms
     */
    #[DataProvider('storageForms')]
    public function test_to_storage(mixed $value, string $expected): void
    {
        $this->assertSame($expected, Serialization::toStorage($value));
    }

    public function test_closures_cannot_be_stored(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Serialization::toStorage(fn () => 1);
    }

    public function test_maybe_unserialize(): void
    {
        $this->assertSame(['size' => 'large'], Serialization::maybeUnserialize(serialize(['size' => 'large'])));
        $this->assertSame('s:not really', Serialization::maybeUnserialize('s:not really'));
        $this->assertSame('a:1:{broken', Serialization::maybeUnserialize('a:1:{broken'));
        $this->assertSame('plain', Serialization::maybeUnserialize('plain'));
    }

    public function test_malformed_serialized_shape_returns_the_raw_string(): void
    {
        $this->assertSame('a:1:{s:1:"a";}', Serialization::maybeUnserialize('a:1:{s:1:"a";}'));
    }

    public function test_whitespace_padded_values_are_unserialized(): void
    {
        $this->assertSame([1], Serialization::maybeUnserialize(' a:1:{i:0;i:1;}'));
        $this->assertSame([1], Serialization::maybeUnserialize("a:1:{i:0;i:1;} \n"));
        $this->assertSame([1], Serialization::maybeUnserialize("\t a:1:{i:0;i:1;}\n "));
    }

    public function test_serialized_false_is_read_as_false(): void
    {
        $this->assertFalse(Serialization::maybeUnserialize('b:0;'));
    }

    public function test_lookalike_strings_are_not_treated_as_serialized(): void
    {
        $this->assertSame('a:foo', Serialization::toStorage('a:foo'));
        $this->assertSame('a:foo', Serialization::maybeUnserialize('a:foo'));
    }

    public function test_double_serialized_strings_read_back_once(): void
    {
        $this->assertSame('s:3:"abc";', Serialization::maybeUnserialize(Serialization::toStorage('s:3:"abc";')));
    }

    public function test_object_payloads_are_never_instantiated(): void
    {
        $probe = new WakeupProbe;
        $payload = serialize($probe);
        unset($probe);
        WakeupProbe::$touched = false;

        $armed = str_replace('s:5:"armed";b:0;', 's:5:"armed";b:1;', $payload);
        $value = Serialization::maybeUnserialize($armed);

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $value);
        unset($value);
        $this->assertFalse(WakeupProbe::$touched);
    }
}
