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
use Stallyons\PressBridge\Support\AcfKeyPattern;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * whereAcf() on SQLite: serialized lists hold IDs as strings or integers,
 * and a * in the name stands for a repeater row index.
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

    /**
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_regex_and_glob_patterns(): void
    {
        $this->assertSame('^team_[0-9]+_name$', AcfKeyPattern::regex('team_*_name'));
        $this->assertSame('^a\\.b_[0-9]+_c$', AcfKeyPattern::regex('a.b_*_c'));
        $this->assertSame('team_[0-9]*_name', AcfKeyPattern::glob('team_*_name'));
        $this->assertSame('a[[]1[]]_[0-9]*', AcfKeyPattern::glob('a[1]_*'));

        // Every other ERE metacharacter is taken literally.
        $this->assertSame('^\\.\\[\\]\\(\\)\\^\\$\\|\\?\\+\\{\\}\\\\-_[0-9]+$', AcfKeyPattern::regex('.[]()^$|?+{}\\-_*'));
        $this->assertSame('x[?]%_[0-9]*_[0-9]*', AcfKeyPattern::glob('x?%_*_*'));

        $this->assertTrue(AcfKeyPattern::has('team_*_name'));
        $this->assertFalse(AcfKeyPattern::has('team_0_name'));
    }

    /**
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_sqlite_wildcard_query(): void
    {
        $this->seedTeams();

        $this->assertSame([5], $this->wildcardIds('team_*_name', 'PB Ann'));
        $this->assertSame([5, 6], $this->wildcardIds('team_*_name', 'like', 'PB %'));
        $this->assertSame([6], $this->wildcardIds('team_*_name', '!=', 'PB Ann'));
        $this->assertSame([5, 6], $this->wildcardIds('team_*_name', 'EXISTS', null));
        $this->assertSame([1, 2, 3, 4, 7, 8, 9], $this->wildcardIds('team_*_name', 'NOT EXISTS', null));
        $this->assertSame([6], $this->wildcardIds('team_*_skills_*_label', 'PB S3'));
        $this->assertSame([5], $this->wildcardIds('team_*_links', 'contains', 42));
        $this->assertSame([8], $this->wildcardIds('a[1]_*', 'PB Bracket'));
    }

    /**
     * The key part of a wildcard name is a literal: % and _ are no LIKE
     * wildcards there.
     *
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_wildcard_name_parts_are_literal(): void
    {
        $this->seedTeams();

        $this->assertSame([], $this->wildcardIds('team%*_name', 'PB Ann'));
        $this->assertSame([], $this->wildcardIds('t_am_*_name', 'PB Ann'));
    }

    /**
     * A name whose literal part holds the LIKE escape (!) and wildcards (%
     * and _) still finds its own keys: the prefix is escaped, not dropped.
     *
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_wildcard_name_with_like_characters_matches(): void
    {
        $this->seedTeams();

        $this->assertSame([9], $this->wildcardIds('p%!q_*_name', 'PB Escaped'));
        $this->assertSame([9], $this->wildcardIds('p%!q_*_name', 'EXISTS', null));
    }

    /**
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_wildcard_on_other_drivers_throws(): void
    {
        Database::reset();
        Database::connect(['driver' => 'pgsql', 'database' => 'none', 'host' => '127.0.0.1']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pgsql');

        Post::whereAcf('team_*_name', 'PB Ann')->toSql();
    }

    /**
     * @group TC-135
     */
    #[Group('TC-135')]
    public function test_names_without_wildcard_are_unchanged(): void
    {
        $this->seedTeams();

        $this->assertSame([5], $this->wildcardIds('team_0_name', 'PB Ann'));
        $this->assertSame([], $this->wildcardIds('team_[0-9]_name', 'PB Ann'));
        $this->assertSame([1, 3], $this->ids(42));
    }

    private function seedTeams(): void
    {
        for ($id = 5; $id <= 9; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
        }

        $rows = [
            [5, 'team_0_name', 'PB Ann'],
            [5, 'team_0_links', 'a:1:{i:0;s:2:"42";}'],
            [6, 'team_1_name', 'PB Cy'],
            [6, 'team_1_skills_0_label', 'PB S3'],
            [7, 'teamX0_name', 'PB Ann'],
            [7, 'team__name', 'PB Ann'],
            [7, 'team_0_skills_label', 'PB S3'],
            [8, 'a[1]_0', 'PB Bracket'],
            [8, 'a1_0', 'PB Bracket'],
            [9, 'p%!q_0_name', 'PB Escaped'],
        ];

        foreach ($rows as [$postId, $key, $value]) {
            $this->db()->table('postmeta')->insert(['post_id' => $postId, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    /**
     * @return list<int>
     */
    private function wildcardIds(string $name, mixed $operatorOrValue, mixed $value = null): array
    {
        $query = func_num_args() < 3 ? Post::whereAcf($name, $operatorOrValue) : Post::whereAcf($name, $operatorOrValue, $value);
        $ids = $query->pluck('ID')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }
}
