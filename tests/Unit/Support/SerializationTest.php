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
     * Strings WordPress 7.1 classified, stored and read back (black-box
     * vectors from tests/fixtures/build/serialization.php).
     *
     * @return array<string, array{array{value: string, is_serialized_strict: bool, is_serialized_loose: bool, maybe_serialize: string, maybe_unserialize_is_string: bool, maybe_unserialize: mixed}}>
     */
    public static function wordPressVectors(): array
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/serialization/wp71.json'), true);
        $cases = [];

        foreach ($json['strings'] as $index => $row) {
            $cases[sprintf('#%d %s', $index, json_encode($row['value']))] = [$row];
        }

        return $cases;
    }

    /**
     * @dataProvider wordPressVectors
     *
     * @param  array{value: string, is_serialized_strict: bool, is_serialized_loose: bool}  $row
     */
    #[DataProvider('wordPressVectors')]
    public function test_is_serialized_matches_wordpress(array $row): void
    {
        $this->assertSame($row['is_serialized_strict'], Serialization::isSerialized($row['value']), 'strict');
        $this->assertSame($row['is_serialized_strict'], Serialization::isSerialized($row['value'], true), 'strict');
        $this->assertSame($row['is_serialized_loose'], Serialization::isSerialized($row['value'], false), 'loose');
    }

    /**
     * @dataProvider wordPressVectors
     *
     * @param  array{value: string, maybe_serialize: string}  $row
     */
    #[DataProvider('wordPressVectors')]
    public function test_strings_are_stored_like_wordpress(array $row): void
    {
        $this->assertSame($row['maybe_serialize'], Serialization::toStorage($row['value']));
    }

    /**
     * WordPress returns false when unserialize fails; PressBridge returns
     * the raw string instead. Objects are never instantiated (WordPress's
     * object results are recorded as null).
     *
     * @dataProvider wordPressVectors
     *
     * @param  array{value: string, maybe_unserialize_is_string: bool, maybe_unserialize: mixed}  $row
     */
    #[DataProvider('wordPressVectors')]
    public function test_strings_are_read_like_wordpress(array $row): void
    {
        $value = $row['value'];
        $read = Serialization::maybeUnserialize($value);

        $wordPressObject = ! $row['maybe_unserialize_is_string'] && $row['maybe_unserialize'] === null && trim($value) !== 'N;';

        if ($wordPressObject) {
            $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $read);

            return;
        }

        $failed = $row['maybe_unserialize'] === false && trim($value) !== 'b:0;';

        $this->assertSame($failed ? $value : $row['maybe_unserialize'], $read);
    }

    /**
     * Values WordPress 4.4 and 7.1 classify differently (found by diffing
     * wp44.json and wp71.json). 4.4 treats all three as not serialized in
     * both modes; PressBridge follows 7.1 for them.
     */
    private const CHANGED_SINCE_WORDPRESS_4_4 = [
        'd:1.0E+25;',      // exponent float
        'E:6:"Suit:H";',   // enum case
        'E:6:"Suit:H"}',   // enum case closed with a brace
        'E:1:"x"; ',       // enum case with trailing space
        'i:+5;',           // plus sign before an integer
        'd:+;',            // a lone plus sign as a float
    ];

    /**
     * Strings WordPress 4.4 classified (same inputs as the 7.1 vectors).
     *
     * @return array<string, array{array{value: string, is_serialized_strict: bool, is_serialized_loose: bool}, array{value: string, is_serialized_strict: bool, is_serialized_loose: bool}}>
     */
    public static function wordPress44Vectors(): array
    {
        $dir = dirname(__DIR__, 2).'/fixtures/serialization/';
        $old = json_decode((string) file_get_contents($dir.'wp44.json'), true);
        $new = json_decode((string) file_get_contents($dir.'wp71.json'), true);
        $cases = [];

        foreach ($old['strings'] as $index => $row) {
            $cases[sprintf('#%d %s', $index, json_encode($row['value']))] = [$row, $new['strings'][$index]];
        }

        return $cases;
    }

    /**
     * @dataProvider wordPress44Vectors
     *
     * @param  array{value: string, is_serialized_strict: bool, is_serialized_loose: bool}  $old
     * @param  array{value: string, is_serialized_strict: bool, is_serialized_loose: bool}  $new
     */
    #[DataProvider('wordPress44Vectors')]
    public function test_is_serialized_matches_wordpress_4_4(array $old, array $new): void
    {
        $this->assertSame($old['value'], $new['value'], 'both vector files list the same inputs in the same order');

        $changed = $old['is_serialized_strict'] !== $new['is_serialized_strict']
            || $old['is_serialized_loose'] !== $new['is_serialized_loose'];

        // The allow-list holds exactly the rows whose classification changed.
        $this->assertSame($changed, in_array($old['value'], self::CHANGED_SINCE_WORDPRESS_4_4, true), 'allow-list');

        if ($changed) {
            $this->assertSame($new['is_serialized_strict'], Serialization::isSerialized($new['value']), 'strict follows 7.1');
            $this->assertSame($new['is_serialized_loose'], Serialization::isSerialized($new['value'], false), 'loose follows 7.1');

            return;
        }

        $this->assertSame($old['is_serialized_strict'], Serialization::isSerialized($old['value']), 'strict');
        $this->assertSame($old['is_serialized_loose'], Serialization::isSerialized($old['value'], false), 'loose');
    }

    public function test_vectors_cover_the_known_disagreements(): void
    {
        $this->assertTrue(Serialization::isSerialized('E:6:"Suit:H"}'));
        $this->assertTrue(Serialization::isSerialized('a:2:x;'));
        $this->assertFalse(Serialization::isSerialized('i:5; tail'));
        $this->assertTrue(Serialization::isSerialized('i:5; tail', false));
        $this->assertSame('s:9:"i:5; tail";', Serialization::toStorage('i:5; tail'));
        $this->assertSame('i:5; tail', Serialization::maybeUnserialize('i:5; tail'));
    }

    public function test_non_strings_are_not_serialized(): void
    {
        $this->assertFalse(Serialization::isSerialized(5));
        $this->assertFalse(Serialization::isSerialized(null));
        $this->assertFalse(Serialization::isSerialized(['a:0:{}']));
    }

    /**
     * WordPress's maybe_serialize() leaves scalars as PHP scalars and its
     * database layer turns them into these strings (see the "storage"
     * section of the vectors); PressBridge returns the strings directly.
     *
     * @return array<string, array{mixed, string}>
     */
    public static function storageForms(): array
    {
        return [
            'array' => [['a' => 1], 'a:1:{s:1:"a";i:1;}'],
            'object' => [(object) ['a' => 1], serialize((object) ['a' => 1])],
            'true' => [true, '1'],
            'false' => [false, ''],
            'null' => [null, ''],
            'int' => [5, '5'],
            'float' => [1.5, '1.5'],
            'plain string' => ['plain', 'plain'],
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

    public function test_values_are_stored_like_wordpress(): void
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/serialization/wp71.json'), true);
        $inputs = [
            'true' => true,
            'false' => false,
            'null' => null,
            'int' => 5,
            'float' => 1.5,
            'array' => ['size' => 'large', 'flags' => [1, 2, 3]],
            'object' => (object) ['a' => 1],
        ];

        foreach ($json['storage'] as $row) {
            $stored = $row['maybe_serialize'];
            // WordPress's database layer writes scalars as these strings.
            $expected = is_bool($stored) ? ($stored ? '1' : '') : ($stored === null ? '' : (string) $stored);

            $this->assertSame($expected, Serialization::toStorage($inputs[$row['label']]), $row['label']);
        }
    }

    public function test_closures_cannot_be_stored(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A Closure cannot be stored in the database.');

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
