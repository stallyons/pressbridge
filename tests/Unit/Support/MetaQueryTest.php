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
}
