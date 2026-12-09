<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support;

use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Grammars\Grammar;
use Illuminate\Database\SQLiteConnection;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Support\MetaQuery;
use Stallyons\PressBridge\Tests\TestCase;

class MetaQueryTest extends TestCase
{
    private function mysqlGrammar(string $prefix = ''): Grammar
    {
        // A closure PDO is never invoked: only the grammar is used.
        $grammar = (new MySqlConnection(static fn () => new PDO('sqlite::memory:'), '', $prefix))->getQueryGrammar();

        if (method_exists($grammar, 'setTablePrefix')) {
            $grammar->setTablePrefix($prefix);
        }

        return $grammar;
    }

    private function sqliteGrammar(): Grammar
    {
        return (new SQLiteConnection(static fn () => new PDO('sqlite::memory:'), ':memory:', ''))->getQueryGrammar();
    }

    public function test_operators_are_normalised(): void
    {
        $this->assertSame('>=', MetaQuery::operator('>='));
        $this->assertSame('NOT LIKE', MetaQuery::operator(' not   like '));
        $this->assertSame('!=', MetaQuery::operator('<>'));
        $this->assertSame('NOT EXISTS', MetaQuery::operator('not exists'));
        $this->assertSame('BETWEEN', MetaQuery::operator('between'));
    }

    public function test_casts_are_normalised(): void
    {
        $this->assertSame('NUMERIC', MetaQuery::cast('numeric'));
        $this->assertSame('DECIMAL(10,2)', MetaQuery::cast('decimal(10, 2)'));
        $this->assertNull(MetaQuery::cast(null));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidInputs(): array
    {
        $cases = [];

        foreach (['= 1 OR 1=1 --', 'REGEXP', ''] as $operator) {
            $cases['operator '.$operator] = ['operator', $operator];
        }

        foreach (['BINARY', 'DECIMAL(1);DROP', 'DECIMAL(66,2)', 'DECIMAL(5,6)', 'DECIMAL(0,0)'] as $cast) {
            $cases['cast '.$cast] = ['cast', $cast];
        }

        return $cases;
    }

    /**
     * @dataProvider invalidInputs
     */
    #[DataProvider('invalidInputs')]
    public function test_unknown_operators_and_casts_throw(string $method, string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        if ($input !== '') {
            $this->expectExceptionMessage($input);
        }

        MetaQuery::$method($input);
    }

    public function test_numeric_casts_coerce_values(): void
    {
        $this->assertSame(50, MetaQuery::coerce('50', 'NUMERIC'));
        $this->assertSame(19.5, MetaQuery::coerce('19.5', 'DECIMAL'));
        $this->assertSame([5, 50], MetaQuery::coerce(['5', '50'], 'SIGNED'));
        $this->assertSame('2024-01-01', MetaQuery::coerce('2024-01-01', 'DATE'));
        $this->assertSame('x', MetaQuery::coerce('x', null));
        $this->assertTrue(MetaQuery::isNumericCast('DECIMAL(10,2)'));
        $this->assertFalse(MetaQuery::isNumericCast('DATE'));
        $this->assertFalse(MetaQuery::isNumericCast(null));
    }

    public function test_non_numeric_values_for_numeric_casts_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetaQuery::coerce('abc', 'NUMERIC');
    }

    public function test_cast_expressions_per_driver(): void
    {
        $mysql = $this->mysqlGrammar();
        $sqlite = $this->sqliteGrammar();

        $this->assertSame('CAST(`m`.`meta_value` AS DECIMAL(20,6))', (string) MetaQuery::castExpression($mysql, 'mysql', 'm.meta_value', 'NUMERIC')->getValue($mysql));
        $this->assertSame('CAST(`m`.`meta_value` AS DATE)', (string) MetaQuery::castExpression($mysql, 'mysql', 'm.meta_value', 'DATE')->getValue($mysql));
        $this->assertSame('date("m"."meta_value")', (string) MetaQuery::castExpression($sqlite, 'sqlite', 'm.meta_value', 'DATE')->getValue($sqlite));
        $this->assertSame('CAST("m"."meta_value" AS NUMERIC)', (string) MetaQuery::castExpression($sqlite, 'sqlite', 'm.meta_value', 'NUMERIC')->getValue($sqlite));
        $this->assertSame('CAST("m"."meta_value" AS INTEGER)', (string) MetaQuery::castExpression($sqlite, 'sqlite', 'm.meta_value', 'SIGNED')->getValue($sqlite));
        $this->assertSame('`m`.`meta_value`', (string) MetaQuery::castExpression($mysql, 'mysql', 'm.meta_value', null)->getValue($mysql));
    }

    public function test_the_table_prefix_is_applied_to_the_column(): void
    {
        $grammar = $this->mysqlGrammar('wp_');

        $this->assertSame('`wp_m`.`meta_value`', (string) MetaQuery::castExpression($grammar, 'mysql', 'm.meta_value', null)->getValue($grammar));
    }

    public function test_more_operators_are_normalised(): void
    {
        foreach (['IN', 'NOT BETWEEN', 'EXISTS', '<=', '<', '>', '!='] as $operator) {
            $this->assertSame($operator, MetaQuery::operator(strtolower($operator)));
        }

        $this->assertSame('NOT IN', MetaQuery::operator("\tnot\n in "));
    }

    public function test_an_operator_with_inner_whitespace_is_not_collapsed_into_another(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetaQuery::operator('< >');
    }

    public function test_coerce_handles_more_shapes(): void
    {
        $this->assertSame(10.5, MetaQuery::coerce('10.5', 'DECIMAL(10,2)'));
        $this->assertSame(2.5, MetaQuery::coerce(2.5, 'NUMERIC'));
        $this->assertSame(3, MetaQuery::coerce(3, 'unsigned'));
        $this->assertSame(50, MetaQuery::coerce('50', 'numeric'));
        $this->assertSame(10.5, MetaQuery::coerce('10.5', 'decimal(10, 2)'));
    }

    public function test_nested_arrays_are_rejected_when_coercing(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetaQuery::coerce([[1, 2]], 'NUMERIC');
    }

    public function test_non_finite_numbers_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('1e999');

        MetaQuery::coerce('1e999', 'NUMERIC');
    }

    public function test_cast_checks_apply_at_every_entry_point(): void
    {
        $this->assertTrue(MetaQuery::isNumericCast('numeric'));
        $this->assertTrue(MetaQuery::isNumericCast('decimal(10, 2)'));
        $this->assertFalse(MetaQuery::isNumericCast('date'));

        $mysql = $this->mysqlGrammar();
        $this->assertSame('CAST(`c` AS DECIMAL(20,6))', (string) MetaQuery::castExpression($mysql, 'mysql', 'c', 'numeric')->getValue($mysql));
        $this->assertSame('CAST(`c` AS DECIMAL(10,2))', (string) MetaQuery::castExpression($mysql, 'mysql', 'c', 'decimal(10, 2)')->getValue($mysql));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCasts(): array
    {
        return [
            'injection' => ['DECIMAL(1) ); DROP'],
            'unknown' => ['BINARY'],
            'out of range' => ['DECIMAL(66,2)'],
        ];
    }

    /**
     * @dataProvider invalidCasts
     */
    #[DataProvider('invalidCasts')]
    public function test_every_entry_point_rejects_invalid_casts(string $cast): void
    {
        $mysql = $this->mysqlGrammar();

        foreach ([
            static fn () => MetaQuery::castExpression($mysql, 'mysql', 'c', $cast),
            static fn () => MetaQuery::isNumericCast($cast),
            static fn () => MetaQuery::coerce('1', $cast),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected InvalidArgumentException for '.$cast);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($cast, $e->getMessage());
            }
        }
    }

    public function test_remaining_cast_expressions(): void
    {
        $mysql = $this->mysqlGrammar();
        $sqlite = $this->sqliteGrammar();
        $expression = static fn (Grammar $g, string $driver, string $cast): string => (string) MetaQuery::castExpression($g, $driver, 'c', $cast)->getValue($g);

        $this->assertSame('CAST(`c` AS DECIMAL(10,2))', $expression($mysql, 'mysql', 'DECIMAL(10,2)'));
        $this->assertSame('CAST("c" AS NUMERIC)', $expression($sqlite, 'sqlite', 'DECIMAL(10,2)'));
        $this->assertSame('CAST(`c` AS UNSIGNED)', $expression($mysql, 'mysql', 'UNSIGNED'));
        $this->assertSame('CAST(`c` AS CHAR)', $expression($mysql, 'mysql', 'CHAR'));
        $this->assertSame('CAST(`c` AS DATETIME)', $expression($mysql, 'mysql', 'DATETIME'));
        $this->assertSame('CAST(`c` AS TIME)', $expression($mysql, 'mysql', 'TIME'));
        $this->assertSame('CAST(`c` AS DECIMAL(20,6))', $expression($mysql, 'mariadb', 'NUMERIC'));
        $this->assertSame('CAST("c" AS INTEGER)', $expression($sqlite, 'sqlite', 'UNSIGNED'));
        $this->assertSame('CAST("c" AS TEXT)', $expression($sqlite, 'sqlite', 'CHAR'));
        $this->assertSame('datetime("c")', $expression($sqlite, 'sqlite', 'DATETIME'));
        $this->assertSame('time("c")', $expression($sqlite, 'sqlite', 'TIME'));
    }
}
