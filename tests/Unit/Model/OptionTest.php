<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class OptionTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->db()->table('options')->insert([
            ['option_name' => 'siteurl', 'option_value' => 'http://example.test', 'autoload' => 'yes'],
            ['option_name' => 'arr', 'option_value' => 'a:1:{s:1:"k";s:1:"v";}', 'autoload' => 'yes'],
            ['option_name' => 'obj', 'option_value' => 'O:8:"stdClass":1:{s:1:"a";i:1;}', 'autoload' => 'no'],
        ]);
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_get_returns_value_or_null(): void
    {
        $this->assertSame('http://example.test', Option::get('siteurl'));
        $this->assertNull(Option::get('missing'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_get_unserializes_arrays(): void
    {
        $this->assertSame(['k' => 'v'], Option::get('arr'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_object_payload_is_not_instantiated(): void
    {
        $value = Option::get('obj');

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $value);
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_add_stores_arrays_serialized(): void
    {
        $option = Option::add('new', ['a' => [1, 2]]);

        $this->assertSame(serialize(['a' => [1, 2]]), $this->db()->table('options')->where('option_name', 'new')->value('option_value'));
        $this->assertSame(['a' => [1, 2]], Option::get('new'));
        $this->assertSame(['new' => ['a' => [1, 2]]], $option->toArray());
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_add_serializes_objects(): void
    {
        Option::add('o', (object) ['a' => 1]);

        $this->assertStringStartsWith('O:8:"stdClass"', (string) $this->db()->table('options')->where('option_name', 'o')->value('option_value'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_serialized_string_round_trips(): void
    {
        $text = 'a:1:{i:0;i:1;}';
        Option::add('s', $text);

        $this->assertSame($text, Option::get('s'));
        $this->assertSame(serialize($text), $this->db()->table('options')->where('option_name', 's')->value('option_value'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_add_scalars(): void
    {
        Option::add('t', true);
        Option::add('f', false);

        $this->assertSame('1', Option::get('t'));
        $this->assertSame('', Option::get('f'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_autoload_only_written_when_given(): void
    {
        Option::add('default', 'x');
        Option::add('explicit', 'x', 'no');

        $this->assertSame('yes', $this->db()->table('options')->where('option_name', 'default')->value('autoload'));
        $this->assertSame('no', $this->db()->table('options')->where('option_name', 'explicit')->value('autoload'));
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_as_array_and_get_all(): void
    {
        $this->assertEquals(['siteurl' => 'http://example.test', 'arr' => ['k' => 'v']], Option::asArray(['siteurl', 'arr']));
        $this->assertCount(3, Option::asArray());
        $this->assertEquals(Option::asArray(), Option::getAll());
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_value_attribute_is_appended(): void
    {
        $option = Option::query()->where('option_name', 'siteurl')->firstOrFail();

        $this->assertSame('http://example.test', $option->value);
        $this->assertSame(['siteurl' => 'http://example.test'], $option->toArray());
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_add_with_an_existing_name_throws(): void
    {
        $this->expectException(QueryException::class);

        Option::add('siteurl', 'http://other.test');
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_broken_serialized_value_is_returned_unchanged(): void
    {
        $this->db()->table('options')->insert(['option_name' => 'broken', 'option_value' => 'a:1:{s:1:"k";', 'autoload' => 'no']);

        $option = Option::query()->where('option_name', 'broken')->firstOrFail();

        $this->assertSame('a:1:{s:1:"k";', $option->value);
        $this->assertSame('a:1:{s:1:"k";', Option::get('broken'));
    }
}
