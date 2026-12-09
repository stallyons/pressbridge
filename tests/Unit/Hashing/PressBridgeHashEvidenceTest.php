<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The hash vectors recorded from real WordPress installs for the formats
 * PressBridge writes: which WordPress versions accept them.
 */
class PressBridgeHashEvidenceTest extends TestCase
{
    private const SHAPES = [
        'phpass' => '/^\$P\$B[.\/0-9A-Za-z]{30}$/',
        'wp-bcrypt' => '/^\$wp\$2y\$\d\d\$[.\/0-9A-Za-z]{53}$/',
    ];

    /**
     * @return list<array{label: string, format: string, plain: string, hash: string}>
     */
    private function inputRows(): array
    {
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/build/pressbridge-hashes.json'), true);
        $this->assertIsArray($data);

        return $data['rows'];
    }

    /**
     * @group TC-065
     * @group TC-066
     * @group TC-056
     */
    #[Group('TC-065')]
    #[Group('TC-066')]
    #[Group('TC-056')]
    public function test_every_version_records_which_formats_it_accepts(): void
    {
        $files = HashVectors::files();
        $this->assertCount(10, $files);

        foreach ($files as $name => $data) {
            $rows = $data['pressbridge'] ?? [];
            $this->assertNotSame([], $rows, "{$name}: no pressbridge vectors; rebuild the fixtures");

            foreach ($rows as $row) {
                $expected = $row['format'] === 'wp-bcrypt' ? version_compare((string) $data['wordpress'], '6.8', '>=') : true;

                $this->assertSame($expected, $row['accepts'], "{$name}/{$row['label']}");
            }
        }
    }

    /**
     * @group TC-065
     * @group TC-066
     * @group TC-056
     */
    #[Group('TC-065')]
    #[Group('TC-066')]
    #[Group('TC-056')]
    public function test_the_input_rows_verify_and_have_the_shape_make_writes(): void
    {
        $hasher = new WordPressHasher;
        $formats = [];

        foreach ($this->inputRows() as $row) {
            $formats[$row['format']] = true;
            $this->assertTrue($hasher->check($row['plain'], $row['hash']), $row['label']);
            $this->assertArrayHasKey($row['format'], self::SHAPES, $row['label']);
            $this->assertMatchesRegularExpression(self::SHAPES[$row['format']], $row['hash'], $row['label']);

            $fresh = (new WordPressHasher($row['format']))->make($row['plain']);
            $this->assertSame($hasher->info($fresh)['algo'], $hasher->info($row['hash'])['algo'], $row['label']);
            // The bcrypt cost (two digits after "$wp$2y$") follows PHP's default, which is 10 before
            // PHP 8.4 and 12 from it, so it is left out of the comparison.
            $len = $row['format'] === 'phpass' ? 4 : 7;
            $this->assertSame(substr($fresh, 0, $len), substr($row['hash'], 0, $len), $row['label']);
            $this->assertSame(strlen($fresh), strlen($row['hash']), $row['label']);
        }

        $this->assertEqualsCanonicalizing(['phpass', 'wp-bcrypt'], array_keys($formats));
    }

    /**
     * @group TC-065
     * @group TC-066
     * @group TC-056
     */
    #[Group('TC-065')]
    #[Group('TC-066')]
    #[Group('TC-056')]
    public function test_every_version_file_holds_exactly_the_input_rows(): void
    {
        $expected = [];

        foreach ($this->inputRows() as $row) {
            $expected[$row['label']] = $row['hash'];
        }

        ksort($expected);

        foreach (HashVectors::files() as $name => $data) {
            $actual = [];

            foreach ($data['pressbridge'] ?? [] as $row) {
                $actual[$row['label']] = $row['hash'];
            }

            ksort($actual);

            $this->assertSame($expected, $actual, $name);
        }
    }
}
