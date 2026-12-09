<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * whereAcf() on SQLite: serialized lists hold IDs as strings or integers.
 */
class WhereAcfTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        for ($id = 1; $id <= 4; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
        }

        $rows = [
            [1, 'related', 'a:2:{i:0;s:2:"42";i:1;s:1:"7";}'],
            [2, 'related', 'a:1:{i:0;s:3:"142";}'],
            [3, 'related', 'a:1:{i:0;i:42;}'],
            [3, 'other', 'a:1:{i:0;s:1:"7";}'],
            [4, 'related', 'a:1:{i:0;i:420;}'],
        ];

        foreach ($rows as [$postId, $key, $value]) {
            $this->db()->table('postmeta')->insert(['post_id' => $postId, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $id): array
    {
        $ids = Post::whereAcf('related', 'contains', $id)->pluck('ID')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_matches_string_and_integer_forms_only(): void
    {
        $this->assertSame([1, 3], $this->ids(42));
        $this->assertSame([1, 3], $this->ids('42'));
        $this->assertSame([2], $this->ids(142));
        $this->assertSame([1], $this->ids(7));
        $this->assertSame([], $this->ids(4));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_with_model_uses_its_key(): void
    {
        $model = new Post;
        $model->ID = 42;

        $this->assertSame([1, 3], $this->ids($model));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_operator_is_case_insensitive(): void
    {
        $this->assertSame([2], Post::whereAcf('related', 'CONTAINS', 142)->pluck('ID')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidContainsValues(): array
    {
        return [
            'wildcard' => ['4%'],
            'underscore' => ['4_'],
            'text' => ['abc'],
            'float' => [4.2],
            'array' => [[42]],
            'null' => [null],
            'zero' => [0],
            'zero string' => ['0'],
            'zeros' => ['000'],
            'negative' => [-1],
        ];
    }

    /**
     * @group TC-098
     *
     * @dataProvider invalidContainsValues
     */
    #[Group('TC-098')]
    #[DataProvider('invalidContainsValues')]
    public function test_contains_rejects_values_that_are_not_ids(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::whereAcf('related', 'contains', $value);
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_unknown_operator_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::whereAcf('related', 'resembles', 42);
    }

    /**
     * whereAcf('related', 'contains') without a value is a mistake, not an
     * equality check on the string "contains".
     *
     * @group TC-098
     *
     * @dataProvider containsSpellings
     */
    #[Group('TC-098')]
    #[DataProvider('containsSpellings')]
    public function test_contains_without_a_value_throws(string $operator): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"contains" needs a value');

        Post::whereAcf('related', $operator);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function containsSpellings(): array
    {
        return ['lower' => ['contains'], 'upper with spaces' => [' CONTAINS ']];
    }
}
