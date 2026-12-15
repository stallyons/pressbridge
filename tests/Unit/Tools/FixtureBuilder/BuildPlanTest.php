<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\ProfileMap;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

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

    /**
     * @return array<string, array{string, string}>
     */
    public static function vectorFileNames(): array
    {
        return [
            '4.4' => ['4.4', 'wp44.json'],
            '6.8' => ['6.8', 'wp68.json'],
            '7.1' => ['7.1', 'wp71.json'],
            '10.0' => ['10.0', 'wp100.json'],
        ];
    }

    /**
     * @dataProvider vectorFileNames
     */
    #[DataProvider('vectorFileNames')]
    public function test_vector_file_name(string $branch, string $expected): void
    {
        $this->assertSame($expected, BuildPlan::vectorFileName($branch));
    }

    public function test_vector_path(): void
    {
        $this->assertSame('/repo/tests/fixtures/hashes/wp68.json', BuildPlan::vectorPath('/repo', '6.8'));
    }

    public function test_only_default_prefix_builds_write_vectors(): void
    {
        $this->assertTrue(BuildPlan::writesVectors('wp_'));
        $this->assertFalse(BuildPlan::writesVectors('xyz_'));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function vectorSourceNeeds(): array
    {
        return [
            '4.4' => ['4.4', true],
            '6.4' => ['6.4', true],
            '6.8' => ['6.8', false],
            '7.1' => ['7.1', false],
        ];
    }

    /**
     * @dataProvider vectorSourceNeeds
     */
    #[DataProvider('vectorSourceNeeds')]
    public function test_branches_below_6_8_need_the_6_8_vectors(string $branch, bool $needs): void
    {
        $this->assertSame($needs, BuildPlan::needsVectorSource($branch));
    }

    public function test_build_all_order_starts_with_6_8_and_ends_with_prefixed_7_1(): void
    {
        $order = BuildPlan::buildAllOrder(['4.4', '4.9', '5.0', '5.6', '5.9', '6.4', '6.8', '6.9', '7.0', '7.1']);

        $this->assertSame([
            ['6.8', 'wp_'], ['4.4', 'wp_'], ['4.9', 'wp_'], ['5.0', 'wp_'], ['5.6', 'wp_'],
            ['5.9', 'wp_'], ['6.4', 'wp_'], ['6.9', 'wp_'], ['7.0', 'wp_'], ['7.1', 'wp_'],
            ['7.1', 'xyz_'],
        ], $order);
    }

    public function test_build_all_order_needs_6_8_and_7_1(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('6.8');

        BuildPlan::buildAllOrder(['4.4', '7.1']);
    }

    public function test_hash_args_without_wp_source_pass_an_empty_second_argument(): void
    {
        $this->assertSame(
            ['eval-file', '/pressbridge/hashes.php', '/tmp/hashes.json', '', '/pressbridge/pressbridge-hashes.json'],
            BuildPlan::hashArgs(null)
        );
    }

    public function test_hash_args_with_wp_source_pass_it_second_and_the_pressbridge_file_third(): void
    {
        $this->assertSame(
            ['eval-file', '/pressbridge/hashes.php', '/tmp/hashes.json', '/tmp/wp-source.json', '/pressbridge/pressbridge-hashes.json'],
            BuildPlan::hashArgs('/tmp/wp-source.json')
        );
    }

    public function test_salts_are_the_eight_fixed_wp_config_constants(): void
    {
        $this->assertSame([
            'AUTH_KEY' => 'pressbridge-fixture-auth-key',
            'SECURE_AUTH_KEY' => 'pressbridge-fixture-secure-auth-key',
            'LOGGED_IN_KEY' => 'pressbridge-fixture-logged-in-key',
            'NONCE_KEY' => 'pressbridge-fixture-nonce-key',
            'AUTH_SALT' => 'pressbridge-fixture-auth-salt',
            'SECURE_AUTH_SALT' => 'pressbridge-fixture-secure-auth-salt',
            'LOGGED_IN_SALT' => 'pressbridge-fixture-logged-in-salt',
            'NONCE_SALT' => 'pressbridge-fixture-nonce-salt',
        ], BuildPlan::salts());
    }

    /**
     * @return array{VersionMap, ProfileMap}
     */
    private static function targets(): array
    {
        return [
            VersionMap::fromJson('{"versions": [{"branch": "7.1", "wordpress": "7.1.5", "php": "8.4", "wp_cli": "3.0.1", "db": "mysql:5.7"}]}'),
            ProfileMap::fromJson('{"profiles": [{"label": "multisite", "branch": "7.1"}]}', VersionMap::fromJson('{"versions": [{"branch": "7.1", "wordpress": "7.1.5", "php": "8.4", "wp_cli": "3.0.1", "db": "mysql:5.7"}]}')),
        ];
    }

    public function test_target_is_a_branch(): void
    {
        [$versions, $profiles] = self::targets();

        $this->assertSame(['branch', '7.1'], BuildPlan::target('7.1', $versions, $profiles));
    }

    public function test_target_is_a_profile(): void
    {
        [$versions, $profiles] = self::targets();

        $this->assertSame(['profile', 'multisite'], BuildPlan::target('multisite', $versions, $profiles));
    }

    public function test_unknown_target_lists_branches_and_profiles(): void
    {
        [$versions, $profiles] = self::targets();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown fixture "9.9-nope". WordPress branches: 7.1. Profiles: multisite.');

        BuildPlan::target('9.9-nope', $versions, $profiles);
    }

    public function test_mu_plugins_of_a_build(): void
    {
        $common = ['pressbridge-fixture.php', 'pressbridge-seeded.php'];

        $this->assertSame($common, BuildPlan::muPlugins(null));
        $this->assertSame($common, BuildPlan::muPlugins('acf'));
        $this->assertSame([...$common, 'pressbridge-acf-pro-block.php'], BuildPlan::muPlugins('acf-pro'));
    }
}
