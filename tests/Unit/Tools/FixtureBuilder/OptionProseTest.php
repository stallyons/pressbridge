<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\OptionProse;

/**
 * Harness test: the build step that deletes options holding long default
 * prose written by WordPress or a plugin.
 */
class OptionProseTest extends TestCase
{
    private static function prose(): string
    {
        return trim(str_repeat('This is some default text a plugin wrote for you. ', 6));
    }

    /**
     * @return array<string, array{string, string, array{string, string}|null}>
     */
    public static function tableColumns(): array
    {
        return [
            'options' => ['wp_options', 'wp_', ['option_name', 'option_value']],
            'site 2 options' => ['wp_2_options', 'wp_', ['option_name', 'option_value']],
            'network options' => ['wp_sitemeta', 'wp_', ['meta_key', 'meta_value']],
            'custom prefix' => ['xyz_options', 'xyz_', ['option_name', 'option_value']],
            'site 2 sitemeta is not a table' => ['wp_2_sitemeta', 'wp_', null],
            'posts' => ['wp_posts', 'wp_', null],
            'other prefix' => ['xyz_options', 'wp_', null],
        ];
    }

    /**
     * @param  array{string, string}|null  $expected
     *
     * @dataProvider tableColumns
     */
    #[DataProvider('tableColumns')]
    public function test_checked_columns(string $table, string $prefix, ?array $expected): void
    {
        $this->assertSame($expected, OptionProse::columns($table, $prefix));
    }

    public function test_query_covers_option_tables(): void
    {
        $this->assertSame(
            "SELECT 'wp_options', `option_name`, `option_value` FROM `wp_options` WHERE CHAR_LENGTH(`option_value`) > 200"
            ." UNION ALL SELECT 'wp_sitemeta', `meta_key`, `meta_value` FROM `wp_sitemeta` WHERE CHAR_LENGTH(`meta_value`) > 200",
            OptionProse::query(['wp_options', 'wp_posts', 'wp_sitemeta'], 'wp_')
        );
    }

    public function test_query_without_option_tables_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No options table');

        OptionProse::query(['wp_posts'], 'wp_');
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function values(): array
    {
        $prose = self::prose();

        return [
            'prose' => [$prose, true],
            'prose with escaped newlines' => [str_replace('. ', '.\n', $prose).' and more words here to keep twenty spaces in it all right', true],
            'short prose' => ['Welcome to %s. This is your first post. Edit or delete it, then start writing!', false],
            'serialized array' => ['a:1:{s:4:"text";s:300:"'.$prose.'";}', false],
            'serialized object' => ['O:8:"stdClass":1:{s:1:"a";s:300:"'.$prose.'";}', false],
            'serialized string' => ['s:300:"'.$prose.'";', false],
            'json object' => ['{"text": "'.$prose.'"}', false],
            'json list' => ['["'.$prose.'"]', false],
            'block markup' => ['<!-- wp:paragraph --><p>'.$prose.'</p><!-- /wp:paragraph -->', false],
            'long token without spaces' => [str_repeat('abcdef0123', 30), false],
            'long value with few spaces' => [str_repeat('abcdefghij ', 19).str_repeat('x', 100), false],
        ];
    }

    /**
     * @dataProvider values
     */
    #[DataProvider('values')]
    public function test_looks_like_prose(string $value, bool $expected): void
    {
        $this->assertSame($expected, OptionProse::looksLikeProse($value));
    }

    public function test_to_delete_lists_prose_options_per_table(): void
    {
        $prose = self::prose();
        $output = "wp_options\tpb_long\t{$prose}\n"
            ."wp_options\tpb_token\t".str_repeat('x', 300)."\r\n"
            ."wp_sitemeta\twelcome_email\t{$prose}\n"
            ."wp_sitemeta\tupload_filetypes\t".trim(str_repeat('jpg jpeg png gif ', 20))."\n";

        $this->assertSame(
            ['wp_options' => ['pb_long'], 'wp_sitemeta' => ['welcome_email']],
            OptionProse::toDelete($output)
        );
    }

    public function test_allow_listed_options_are_kept(): void
    {
        $this->assertSame([], OptionProse::toDelete("wp_sitemeta\tupload_filetypes\t".self::prose()."\n"));
        $this->assertContains('upload_filetypes', OptionProse::ALLOW);
    }

    public function test_empty_output_deletes_nothing(): void
    {
        $this->assertSame([], OptionProse::toDelete(''));
    }

    public function test_unreadable_output_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unexpected option prose output');

        OptionProse::toDelete("wp_options only-two-columns\n");
    }

    public function test_delete_sql(): void
    {
        $this->assertSame(
            ["DELETE FROM `wp_options` WHERE `option_name` IN ('a', 'b_c')", "DELETE FROM `wp_sitemeta` WHERE `meta_key` IN ('welcome_email')"],
            OptionProse::deleteSql(['wp_options' => ['a', 'b_c'], 'wp_sitemeta' => ['welcome_email']], 'wp_')
        );
    }

    public function test_delete_sql_refuses_unusual_names(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("a'b");

        OptionProse::deleteSql(['wp_options' => ["a'b"]], 'wp_');
    }
}
