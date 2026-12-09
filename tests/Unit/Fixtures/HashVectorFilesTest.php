<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Fixtures;

use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

/**
 * Proof of the committed password hash vector files (tests/fixtures/hashes).
 * Rows that only record what a WordPress version did are checked for shape, not value.
 */
class HashVectorFilesTest extends TestCase
{
    private const SALT_NAMES = [
        'AUTH_KEY', 'AUTH_SALT', 'LOGGED_IN_KEY', 'LOGGED_IN_SALT',
        'NONCE_KEY', 'NONCE_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function versionMap(): VersionMap
    {
        return VersionMap::fromJson((string) file_get_contents(self::root().'/tests/fixtures/build/versions.json'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function branches(): array
    {
        $cases = [];

        foreach (self::versionMap()->branches() as $branch) {
            $cases[$branch] = [$branch];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function branchesWithApplicationPasswords(): array
    {
        return array_filter(self::branches(), static function (array $case): bool {
            return version_compare($case[0], '5.6', '>=');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function vectors(string $branch): array
    {
        $path = BuildPlan::vectorPath(self::root(), $branch);
        $this->assertFileExists($path);

        $data = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($data, $path.' is not a JSON object');

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $branch, string $section): array
    {
        $rows = $this->vectors($branch)[$section] ?? null;
        $this->assertIsArray($rows, "{$branch}: \"{$section}\" must be a list");

        foreach ($rows as $row) {
            $this->assertIsArray($row);
            $this->assertIsString($row['label'] ?? null);
            $this->assertNotSame('', $row['label']);
        }

        return array_values($rows);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function byLabel(string $branch, string $section): array
    {
        $indexed = [];

        foreach ($this->rows($branch, $section) as $row) {
            $indexed[$row['label']] = $row;
        }

        return $indexed;
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_vector_file_exists_and_matches_version_map(string $branch): void
    {
        $entry = self::versionMap()->get($branch);
        $data = $this->vectors($branch);

        $this->assertSame($entry['wordpress'], $data['wordpress']);
        $this->assertSame($entry['php'], $data['php']);
        $this->assertIsArray($data['salts']);
        $salts = $data['salts'];
        ksort($salts);
        $expected = BuildPlan::salts();
        ksort($expected);
        $this->assertSame(self::SALT_NAMES, array_keys($salts));
        $this->assertSame($expected, $salts);
        $this->assertIsArray($data['skipped']);
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_labels_are_unique(string $branch): void
    {
        foreach (['generated', 'checks', 'application_passwords'] as $section) {
            $labels = array_column($this->rows($branch, $section), 'label');

            $this->assertSame(array_values(array_unique($labels)), $labels, "{$branch}: duplicate label in {$section}");
        }
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_check_rows_are_well_formed(string $branch): void
    {
        foreach (['checks', 'application_passwords'] as $section) {
            foreach ($this->rows($branch, $section) as $row) {
                $this->assertIsString($row['plain'] ?? null, "{$branch}/{$row['label']}: plain");
                $this->assertIsString($row['hash'] ?? null, "{$branch}/{$row['label']}: hash");
                $this->assertIsBool($row['accepts'] ?? null, "{$branch}/{$row['label']}: accepts");
            }
        }
    }

    /**
     * The "pressbridge" list appears once the fixtures are rebuilt with
     * tests/fixtures/build/pressbridge-hashes.json; until then it is absent.
     *
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_pressbridge_rows_are_well_formed_when_present(string $branch): void
    {
        $data = $this->vectors($branch);

        if (! array_key_exists('pressbridge', $data)) {
            $this->addToAssertionCount(1);

            return;
        }

        $labels = [];

        foreach ($this->rows($branch, 'pressbridge') as $row) {
            $this->assertIsString($row['format'] ?? null, "{$branch}/{$row['label']}: format");
            $this->assertContains($row['format'], ['phpass', 'wp-bcrypt'], "{$branch}/{$row['label']}: format");
            $this->assertIsString($row['plain'] ?? null, "{$branch}/{$row['label']}: plain");
            $this->assertIsString($row['hash'] ?? null, "{$branch}/{$row['label']}: hash");
            $this->assertIsBool($row['accepts'] ?? null, "{$branch}/{$row['label']}: accepts");
            $labels[] = $row['label'];
        }

        $this->assertSame(array_values(array_unique($labels)), $labels, "{$branch}: duplicate label in pressbridge");
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_own_generated_hash_accepts_plain_and_rejects_wrong(string $branch): void
    {
        $checks = $this->byLabel($branch, 'checks');
        $tested = 0;

        foreach ($this->rows($branch, 'generated') as $row) {
            $label = $row['label'];

            // WordPress trims the plaintext before hashing but not before checking.
            if ($label === 'spaces') {
                $this->assertTrue($checks['spaces-trimmed']['accepts'] ?? null, "{$branch}: spaces-trimmed");

                continue;
            }

            // Over-long input is recorded as an observation only.
            if (strpos($label, 'over-') === 0) {
                continue;
            }

            $this->assertArrayHasKey($label.'-correct', $checks, "{$branch}: {$label}-correct");
            $this->assertArrayHasKey($label.'-wrong', $checks, "{$branch}: {$label}-wrong");
            $this->assertSame($row['hash'], $checks[$label.'-correct']['hash']);
            $this->assertSame($row['plain'], $checks[$label.'-correct']['plain']);
            $this->assertTrue($checks[$label.'-correct']['accepts'], "{$branch}: {$label} must accept its plaintext");
            $this->assertSame('x'.$row['plain'], $checks[$label.'-wrong']['plain']);
            $this->assertFalse($checks[$label.'-wrong']['accepts'], "{$branch}: {$label} must reject a wrong plaintext");
            $tested++;
        }

        $this->assertGreaterThanOrEqual(5, $tested);
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_generated_format_matches_wordpress_version(string $branch): void
    {
        $expected = version_compare($branch, '6.8', '>=') ? '$wp$2y$' : '$P$';
        $tested = 0;

        foreach ($this->rows($branch, 'generated') as $row) {
            // Over-long input is recorded as an observation only.
            if ($row['label'] === 'over-4096') {
                continue;
            }

            $this->assertIsString($row['hash']);
            $this->assertStringStartsWith($expected, $row['hash'], "{$branch}/{$row['label']}");
            $tested++;
        }

        $this->assertGreaterThanOrEqual(5, $tested);
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_app_password_rows_exist_iff_branch_at_least_5_6(string $branch): void
    {
        $labels = array_column($this->rows($branch, 'application_passwords'), 'label');

        if (version_compare($branch, '5.6', '>=')) {
            $this->assertContains('app-password', $labels);
            $this->assertContains('app-password-wrong', $labels);
        } else {
            $this->assertSame([], $labels);
        }

        $this->assertSame(version_compare($branch, '6.8', '>='), in_array('legacy-phpass', $labels, true));
    }

    /**
     * @dataProvider branchesWithApplicationPasswords
     */
    #[DataProvider('branchesWithApplicationPasswords')]
    public function test_app_password_accepts_and_wrong_rejects(string $branch): void
    {
        $rows = $this->byLabel($branch, 'application_passwords');

        $this->assertSame('PBfixtureAppPassword0001', $rows['app-password']['plain']);
        $this->assertTrue($rows['app-password']['accepts']);
        $this->assertNotSame($rows['app-password']['plain'], $rows['app-password-wrong']['plain']);
        $this->assertFalse($rows['app-password-wrong']['accepts']);
        $this->assertStringStartsWith(version_compare($branch, '6.8', '>=') ? '$generic$' : '$P$', $rows['app-password']['hash']);
        $this->assertSame('PBfi xtur eApp Pass word 0001', $rows['app-password-spaced']['plain'] ?? null);
        $this->assertIsBool($rows['app-password-spaced']['accepts']);
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_needs_rehash_is_boolean_on_every_check_row_or_absent(string $branch): void
    {
        $rows = $this->rows($branch, 'checks');
        $with = array_filter($rows, static fn (array $row): bool => array_key_exists('needs_rehash', $row));

        $this->assertContains(count($with), [0, count($rows)], "{$branch}: needs_rehash on some rows only");

        foreach ($with as $row) {
            $this->assertIsBool($row['needs_rehash'], "{$branch}/{$row['label']}: needs_rehash");
        }
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_extra_evidence_rows_are_recorded_or_skipped(string $branch): void
    {
        $checks = $this->byLabel($branch, 'checks');
        $skipped = array_column($this->rows($branch, 'skipped'), 'label');

        foreach (['bcrypt-long-100', 'bcrypt-long-100-tail'] as $label) {
            $this->assertArrayHasKey($label, $checks, "{$branch}: {$label}");
        }

        $expected = ['over-4096-real'];

        if (version_compare($branch, '6.8', '>=')) {
            $expected[] = 'over-4096-real-wp';
            $expected[] = 'wp-bcrypt-cost-other';
        }

        foreach ($expected as $label) {
            $this->assertTrue(isset($checks[$label]) || in_array($label, $skipped, true), "{$branch}: {$label} is neither recorded nor skipped");
        }
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_skipped_rows_have_reasons(string $branch): void
    {
        $checks = $this->byLabel($branch, 'checks');

        foreach ($this->rows($branch, 'skipped') as $row) {
            $this->assertIsString($row['reason'] ?? null);
            $this->assertNotSame('', $row['reason'], "{$branch}/{$row['label']}");
            $this->assertArrayNotHasKey($row['label'], $checks, "{$branch}: skipped row also recorded");
        }
    }
}
