<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\CoverageCheck;
use Stallyons\PressBridge\Tools\CoverageResult;

/**
 * Harness smoke test: the coverage gate logic, run against clover fixtures.
 *
 * @group TC-120
 */
#[Group('TC-120')]
class CoverageCheckTest extends TestCase
{
    private const ROOT = '/fake/root';

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/fixtures/'.$name);
    }

    private function check(string $fixture, string $root = self::ROOT): CoverageResult
    {
        return (new CoverageCheck(CoverageCheck::defaults()))->evaluate($this->fixture($fixture), true, $root);
    }

    public function test_passes_at_exact_thresholds(): void
    {
        $result = $this->check('clover-pass.xml');

        $this->assertTrue($result->passed(), implode("\n", $result->lines()));
        $this->assertSame(
            ['src/Hashing  95.00% >= 95% OK', 'src/Auth  95.00% >= 95% OK', 'total  85.00% >= 85% OK'],
            $result->lines()
        );
    }

    public function test_windows_style_paths_are_normalised(): void
    {
        $result = $this->check('clover-windows.xml', 'C:\\fake\\root');

        $this->assertTrue($result->passed(), implode("\n", $result->lines()));
        $this->assertStringContainsString('95.00%', $result->lines()[0]);
    }

    public function test_fails_just_below_95_for_hashing(): void
    {
        $result = $this->check('clover-hashing-94.xml');

        $this->assertFalse($result->passed());
        $this->assertStringEndsWith('FAIL', $result->lines()[0]);
        $this->assertStringContainsString('src/Hashing', $result->lines()[0]);
    }

    public function test_fails_just_below_85_total(): void
    {
        $result = $this->check('clover-total-84.xml');

        $this->assertFalse($result->passed());
        $this->assertSame('total  84.50% < 85% FAIL', $result->lines()[2]);
    }

    public function test_directory_without_statements_reports_no_code_yet(): void
    {
        $result = $this->check('clover-no-auth.xml');

        $this->assertTrue($result->passed(), implode("\n", $result->lines()));
        $this->assertSame('src/Auth  no code yet', $result->lines()[1]);
        $this->assertStringContainsString('85.00%', $result->lines()[2]);
    }

    public function test_empty_src_passes_without_clover(): void
    {
        $result = (new CoverageCheck(CoverageCheck::defaults()))->evaluate(null, false, self::ROOT);

        $this->assertTrue($result->passed());
        $this->assertCount(3, $result->lines());
        foreach ($result->lines() as $line) {
            $this->assertStringContainsString('no code yet', $line);
        }
    }

    public function test_missing_clover_with_code_fails(): void
    {
        $result = (new CoverageCheck(CoverageCheck::defaults()))->evaluate(null, true, self::ROOT);

        $this->assertFalse($result->passed());
        $this->assertStringContainsString('coverage report missing', implode("\n", $result->lines()));
    }

    public function test_malformed_clover_fails(): void
    {
        $result = $this->check('clover-malformed.xml');

        $this->assertFalse($result->passed());
        $this->assertStringContainsString('coverage report unreadable', implode("\n", $result->lines()));
    }

    public function test_clover_matching_no_src_files_fails_when_src_has_code(): void
    {
        $result = $this->check('clover-outside-root.xml');

        $this->assertFalse($result->passed());
        $this->assertStringContainsString('coverage report empty: no src/ files matched', implode("\n", $result->lines()));
    }

    public function test_zero_statement_total_fails_when_src_has_code(): void
    {
        $result = $this->check('clover-zero-statements.xml');

        $this->assertFalse($result->passed());
        $this->assertStringContainsString('coverage report empty', implode("\n", $result->lines()));
    }

    public function test_src_has_php_files_detects_nested_file(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pb-cov-'.uniqid();
        mkdir($dir.'/a/b', 0777, true);
        file_put_contents($dir.'/.gitkeep', '');

        try {
            $this->assertFalse(CoverageCheck::srcHasPhpFiles($dir));

            file_put_contents($dir.'/a/b/Thing.php', '<?php');
            $this->assertTrue(CoverageCheck::srcHasPhpFiles($dir));
        } finally {
            @unlink($dir.'/a/b/Thing.php');
            @unlink($dir.'/.gitkeep');
            @rmdir($dir.'/a/b');
            @rmdir($dir.'/a');
            @rmdir($dir);
        }
    }

    public function test_missing_src_directory_has_no_php_files(): void
    {
        $this->assertFalse(CoverageCheck::srcHasPhpFiles('/does/not/exist'));
    }
}
