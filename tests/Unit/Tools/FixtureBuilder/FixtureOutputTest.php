<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\FixtureOutput;

/**
 * Harness test: how a fixture build writes manifest.json and dump.sql.
 */
class FixtureOutputTest extends TestCase
{
    public function test_manifest_keys_are_sorted_recursively(): void
    {
        $json = FixtureOutput::manifestJson(['b' => 1, 'a' => ['z' => true, 'y' => null]]);

        $this->assertSame("{\n    \"a\": {\n        \"y\": null,\n        \"z\": true\n    },\n    \"b\": 1\n}\n", $json);
    }

    public function test_manifest_lists_keep_their_order(): void
    {
        $json = FixtureOutput::manifestJson(['features' => ['blocks', 'application_passwords']]);

        $this->assertSame(['blocks', 'application_passwords'], json_decode($json, true)['features']);
    }

    public function test_manifest_numeric_keys_are_sorted_as_strings_and_stay_objects(): void
    {
        $json = FixtureOutput::manifestJson(['m' => ['10' => 'x', '9' => 'y']]);

        $this->assertSame("{\n    \"m\": {\n        \"10\": \"x\",\n        \"9\": \"y\"\n    }\n}\n", $json);
    }

    public function test_manifest_empty_array_is_a_list(): void
    {
        $this->assertSame("{\n    \"features\": []\n}\n", FixtureOutput::manifestJson(['features' => []]));
    }

    public function test_manifest_does_not_escape_slashes_or_unicode(): void
    {
        $json = FixtureOutput::manifestJson(['category/news' => 'café']);

        $this->assertStringContainsString('"category/news": "café"', $json);
    }

    public function test_decode_manifest_rejects_invalid_json(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('manifest');

        FixtureOutput::decodeManifest('Warning: something {');
    }

    public function test_empty_objects_survive_decode_and_encode(): void
    {
        $manifest = FixtureOutput::decodeManifest('{"application_passwords":{},"features":[],"users":{"a":{"roles":[]}}}');

        $this->assertSame(implode("\n", [
            '{',
            '    "application_passwords": {},',
            '    "features": [],',
            '    "users": {',
            '        "a": {',
            '            "roles": []',
            '        }',
            '    }',
            '}',
            '',
        ]), FixtureOutput::manifestJson($manifest));
    }

    public function test_generated_vector_returns_plain_and_hash(): void
    {
        $json = '{"generated":[{"label":"empty","plain":"","hash":"$wp$2y$10$b"},{"label":"ascii","plain":"pb-vector-ascii","hash":"$wp$2y$10$a"}]}';

        $this->assertSame(['plain' => 'pb-vector-ascii', 'hash' => '$wp$2y$10$a'], FixtureOutput::generatedVector($json, 'ascii'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badVectorFiles(): array
    {
        return [
            'not json' => ['nope'],
            'no generated list' => ['{"checks":[]}'],
            'label missing' => ['{"generated":[{"label":"empty","plain":"","hash":"x"}]}'],
            'hash not a string' => ['{"generated":[{"label":"ascii","plain":"a","hash":1}]}'],
        ];
    }

    /**
     * @dataProvider badVectorFiles
     */
    #[DataProvider('badVectorFiles')]
    public function test_generated_vector_rejects_bad_files(string $json): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ascii');

        FixtureOutput::generatedVector($json, 'ascii');
    }

    public function test_decode_manifest_returns_array(): void
    {
        $this->assertSame(['a' => 1], FixtureOutput::decodeManifest('{"a":1}'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dumps(): array
    {
        return [
            'crlf' => ["CREATE TABLE a;\r\nINSERT x;\r\n", "CREATE TABLE a;\nINSERT x;\n"],
            'lone cr kept inside data' => ["INSERT 'a\rb';\n", "INSERT 'a\rb';\n"],
            'missing final newline' => ['CREATE TABLE a;', "CREATE TABLE a;\n"],
            'already lf' => ["A;\nB;\n", "A;\nB;\n"],
        ];
    }

    /**
     * @dataProvider dumps
     */
    #[DataProvider('dumps')]
    public function test_dump_text_uses_lf(string $raw, string $expected): void
    {
        $this->assertSame($expected, FixtureOutput::dumpText($raw));
    }

    public function test_empty_dump_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FixtureOutput::dumpText("  \n");
    }

    public function test_tables_with_prefix(): void
    {
        $tables = FixtureOutput::tablesWithPrefix(['wp_posts', 'wpx_posts', 'other', 'wp_options', 'xwp_users'], 'wp_');

        $this->assertSame(['wp_options', 'wp_posts'], $tables);
    }

    public function test_tables_with_prefix_requires_at_least_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('xyz_');

        FixtureOutput::tablesWithPrefix(['wp_posts'], 'xyz_');
    }

    public function test_exported_file_accepts_a_path_under_tests_fixtures(): void
    {
        $this->assertSame('acf/json/group_pb_post_fields.json', FixtureOutput::exportedFile('acf/json/group_pb_post_fields.json'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badExportedFiles(): array
    {
        return [
            'empty' => [''],
            'no directory' => ['group.json'],
            'absolute' => ['/acf/json/group.json'],
            'parent directory' => ['acf/../wp/7.1/dump.sql'],
            'dot segment' => ['acf/./group.json'],
            'hidden file' => ['acf/json/.group.json'],
            'backslash' => ['acf\\json\\group.json'],
            'trailing slash' => ['acf/json/'],
            'built fixtures' => ['wp/acf/dump.sql'],
            'builder scripts' => ['build/seed.php'],
            'hash vectors' => ['hashes/7.1.json'],
        ];
    }

    /**
     * @dataProvider badExportedFiles
     */
    #[DataProvider('badExportedFiles')]
    public function test_exported_file_rejects_paths_outside_its_own_folders(string $relative): void
    {
        $this->expectException(InvalidArgumentException::class);

        FixtureOutput::exportedFile($relative);
    }

    public function test_stale_exports_are_old_files_in_the_written_folders_only(): void
    {
        $existing = ['acf/json/group_pb_a.json', 'acf/json/group_pb_old.json', 'other/keep.json'];
        $written = ['acf/json/group_pb_a.json', 'acf/json/group_pb_b.json'];

        $this->assertSame(['acf/json/group_pb_old.json'], FixtureOutput::staleExports($existing, $written));
    }

    public function test_exported_text_uses_lf_and_ends_with_one(): void
    {
        $this->assertSame("{\n    \"a\": 1\n}\n", FixtureOutput::exportedText("{\r\n    \"a\": 1\r\n}"));
        $this->assertSame("{}\n", FixtureOutput::exportedText("{}\n"));
    }

    public function test_empty_exported_text_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FixtureOutput::exportedText(" \n");
    }
}
