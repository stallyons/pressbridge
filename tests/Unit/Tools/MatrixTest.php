<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Matrix;

/**
 * Harness smoke test: the local Docker matrix cell lists and summary.
 */
class MatrixTest extends TestCase
{
    private function matrix(): Matrix
    {
        return Matrix::fromJson((string) file_get_contents(dirname(__DIR__, 3).'/tests/docker/matrix.json'));
    }

    public function test_down_removes_the_database_volumes_but_never_named_ones(): void
    {
        // compose rm -v removes the containers' anonymous volumes (the MySQL
        // data); compose down -v would also delete named volumes such as
        // pressbridge-composer-cache, so it is never used.
        $this->assertSame([['rm', '--stop', '--force', '-v'], ['down']], Matrix::downSteps());

        foreach (Matrix::downSteps() as $step) {
            $this->assertFalse($step[0] === 'down' && in_array('-v', $step, true), 'compose down -v would delete named volumes.');
        }
    }

    public function test_smoke_has_four_cells_and_one_coverage_cell(): void
    {
        $smoke = $this->matrix()->cells('smoke');

        $this->assertSame([
            ['php' => '8.0', 'laravel' => '9', 'db' => 'mysql:5.7', 'coverage' => false],
            ['php' => '8.2', 'laravel' => '11', 'db' => 'mariadb:10.11', 'coverage' => false],
            ['php' => '8.4', 'laravel' => '13', 'db' => 'mysql:8.4', 'coverage' => true],
            ['php' => '8.5', 'laravel' => '13', 'db' => 'mariadb:11', 'coverage' => false],
        ], $smoke);
        $this->assertCount(1, array_filter($smoke, static function (array $cell): bool {
            return $cell['coverage'];
        }));
    }

    public function test_full_contains_every_smoke_cell(): void
    {
        $matrix = $this->matrix();
        $full = $matrix->cells('full');

        foreach ($matrix->cells('smoke') as $cell) {
            $this->assertContains($cell, $full);
        }
    }

    public function test_full_has_no_invalid_pairs(): void
    {
        $valid = [
            '9' => ['8.0', '8.1', '8.2'],
            '10' => ['8.1', '8.2', '8.3'],
            '11' => ['8.2', '8.3', '8.4'],
            '12' => ['8.2', '8.3', '8.4', '8.5'],
            '13' => ['8.3', '8.4', '8.5'],
        ];
        $full = $this->matrix()->cells('full');

        foreach ($full as $cell) {
            $this->assertContains($cell['php'], $valid[$cell['laravel']], "PHP {$cell['php']} with Laravel {$cell['laravel']}");
        }

        foreach ($valid as $laravel => $phps) {
            foreach ($phps as $php) {
                $this->assertContains(
                    ['php' => $php, 'laravel' => (string) $laravel, 'db' => 'mysql:8.4'],
                    array_map(static function (array $cell): array {
                        return ['php' => $cell['php'], 'laravel' => $cell['laravel'], 'db' => $cell['db']];
                    }, $full),
                    "missing PHP {$php} with Laravel {$laravel} on mysql:8.4"
                );
            }
        }

        $this->assertCount(19, $full);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function laravelToTestbench(): array
    {
        return [
            'Laravel 9' => ['9', '7'],
            'Laravel 10' => ['10', '8'],
            'Laravel 11' => ['11', '9'],
            'Laravel 12' => ['12', '10'],
            'Laravel 13' => ['13', '11'],
        ];
    }

    /**
     * @dataProvider laravelToTestbench
     */
    #[DataProvider('laravelToTestbench')]
    public function test_testbench_mapping(string $laravel, string $testbench): void
    {
        $this->assertSame($testbench, Matrix::testbenchFor($laravel));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedLaravel(): array
    {
        return [
            'Laravel 8' => ['8'],
            'Laravel 14' => ['14'],
        ];
    }

    /**
     * @dataProvider unsupportedLaravel
     */
    #[DataProvider('unsupportedLaravel')]
    public function test_testbench_for_unsupported_laravel_throws(string $laravel): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Laravel {$laravel} is not supported");

        Matrix::testbenchFor($laravel);
    }

    public function test_unknown_set_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown cell set "nightly"');

        $this->matrix()->cells('nightly');
    }

    public function test_cell_missing_key_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing "db"');

        Matrix::fromJson('{"smoke": [{"php": "8.0", "laravel": "9"}], "full": []}');
    }

    public function test_cell_with_unsupported_laravel_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Laravel 14 is not supported');

        Matrix::cell(['php' => '8.5', 'laravel' => '14', 'db' => 'mysql:8.4']);
    }

    public function test_cell_coverage_defaults_to_false(): void
    {
        $this->assertSame(
            ['php' => '8.0', 'laravel' => '9', 'db' => 'mysql:5.7', 'coverage' => false],
            Matrix::cell(['php' => '8.0', 'laravel' => '9', 'db' => 'mysql:5.7'])
        );
    }

    public function test_malformed_json_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('matrix.json');

        Matrix::fromJson('{"smoke": [');
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function databases(): array
    {
        return [
            'MySQL 8.4' => ['mysql:8.4', 'mysql84', 13306],
            'MySQL 5.7' => ['mysql:5.7', 'mysql57', 13307],
            'MariaDB 11' => ['mariadb:11', 'mariadb11', 13308],
            'MariaDB 10.11' => ['mariadb:10.11', 'mariadb1011', 13309],
        ];
    }

    /**
     * @dataProvider databases
     */
    #[DataProvider('databases')]
    public function test_db_service_mapping(string $db, string $service, int $port): void
    {
        $this->assertSame(['service' => $service, 'host_port' => $port], Matrix::dbService($db));
    }

    public function test_unknown_db_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown database "postgres:16"');

        Matrix::dbService('postgres:16');
    }

    public function test_container_name_always_has_pressbridge_cell_prefix(): void
    {
        $name = Matrix::containerName(['php' => '8.2', 'laravel' => '11', 'db' => 'mariadb:10.11']);

        $this->assertSame('pressbridge-cell-82-l11-mariadb1011', $name);
        $this->assertStringStartsWith('pressbridge-cell-', $name);
    }

    public function test_summary_marks_failures(): void
    {
        $summary = Matrix::summary([
            ['php' => '8.0', 'laravel' => '9', 'db' => 'mysql:5.7', 'passed' => true],
            ['php' => '8.5', 'laravel' => '13', 'db' => 'mariadb:10.11', 'passed' => false],
        ]);

        $this->assertSame(implode("\n", [
            'php | laravel | db            | result',
            '8.0 | 9       | mysql:5.7     | PASS',
            '8.5 | 13      | mariadb:10.11 | FAIL',
            '1/2 passed',
        ]), $summary);
    }
}
