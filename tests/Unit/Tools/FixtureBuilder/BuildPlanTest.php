<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;

/**
 * Harness test: naming of fixture builds (label, database, output folder).
 */
class BuildPlanTest extends TestCase
{
    public function test_default_prefix_label_is_the_branch(): void
    {
        $this->assertSame('7.1', BuildPlan::label('7.1', 'wp_'));
    }

    public function test_custom_prefix_label_has_suffix(): void
    {
        $this->assertSame('7.1-xyz', BuildPlan::label('7.1', 'xyz_'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function databaseNames(): array
    {
        return [
            'default' => ['7.1', 'pressbridge_7_1'],
            'custom prefix' => ['7.1-xyz', 'pressbridge_7_1_xyz'],
        ];
    }

    /**
     * @dataProvider databaseNames
     */
    #[DataProvider('databaseNames')]
    public function test_database_name(string $label, string $expected): void
    {
        $name = BuildPlan::databaseName($label);

        $this->assertSame($expected, $name);
        $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $name);
    }

    public function test_database_name_over_mysql_limit_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('64');

        BuildPlan::databaseName('7.1-'.str_repeat('a', 60));
    }

    public function test_output_dir(): void
    {
        $this->assertSame('/repo/tests/fixtures/wp/7.1-xyz', BuildPlan::outputDir('/repo', '7.1-xyz'));
    }

    public function test_valid_prefixes_pass(): void
    {
        BuildPlan::validatePrefix('wp_');
        BuildPlan::validatePrefix('xyz_');
        BuildPlan::validatePrefix('site2_wp_');

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badPrefixes(): array
    {
        return [
            'no trailing underscore' => ['wp'],
            'empty' => [''],
            'leading underscore without end' => ['_x'],
            'only underscore' => ['_'],
            'uppercase' => ['WP_'],
            'dash' => ['a-b_'],
            'quote' => ["a'_"],
        ];
    }

    /**
     * @dataProvider badPrefixes
     */
    #[DataProvider('badPrefixes')]
    public function test_invalid_prefix_throws(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        BuildPlan::validatePrefix($prefix);
    }

    public function test_prefix_without_trailing_underscore_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('table prefix');

        BuildPlan::validatePrefix('wp');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dbServices(): array
    {
        return [
            'mysql 5.7' => ['mysql:5.7', 'mysql57'],
            'mysql 8.4' => ['mysql:8.4', 'mysql84'],
        ];
    }

    /**
     * @dataProvider dbServices
     */
    #[DataProvider('dbServices')]
    public function test_db_service(string $db, string $service): void
    {
        $this->assertSame($service, BuildPlan::dbService($db));
    }

    public function test_unknown_db_service_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('mariadb:11');

        BuildPlan::dbService('mariadb:11');
    }
}
