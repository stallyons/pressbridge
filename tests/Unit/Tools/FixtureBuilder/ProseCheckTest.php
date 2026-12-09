<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\ProseCheck;

/**
 * Harness test: the build check that keeps long text the seed did not write
 * (posts, comments, term descriptions) out of the fixtures.
 */
class ProseCheckTest extends TestCase
{
    /**
     * @return array<string, array{string, string, array{string, string}|null}>
     */
    public static function tableColumns(): array
    {
        return [
            'posts' => ['wp_posts', 'wp_', ['ID', 'post_content']],
            'comments' => ['wp_comments', 'wp_', ['comment_ID', 'comment_content']],
            'term descriptions' => ['wp_term_taxonomy', 'wp_', ['term_taxonomy_id', 'description']],
            'site 2 posts' => ['wp_2_posts', 'wp_', ['ID', 'post_content']],
            'site 12 comments' => ['wp_12_comments', 'wp_', ['comment_ID', 'comment_content']],
            'custom prefix' => ['xyz_posts', 'xyz_', ['ID', 'post_content']],
            'post meta' => ['wp_postmeta', 'wp_', null],
            'other prefix' => ['xyz_posts', 'wp_', null],
            'plugin table' => ['wp_wc_orders', 'wp_', null],
            'not a site number' => ['wp_x_posts', 'wp_', null],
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
        $this->assertSame($expected, ProseCheck::columns($table, $prefix));
    }

    public function test_query_covers_every_checked_table(): void
    {
        $sql = ProseCheck::query(['wp_options', 'wp_posts', 'wp_2_comments', 'wp_term_taxonomy'], 'wp_');

        $this->assertSame(
            "SELECT 'wp_posts', `ID`, CHAR_LENGTH(`post_content`) FROM `wp_posts` WHERE CHAR_LENGTH(`post_content`) > 200"
            ." UNION ALL SELECT 'wp_2_comments', `comment_ID`, CHAR_LENGTH(`comment_content`) FROM `wp_2_comments` WHERE CHAR_LENGTH(`comment_content`) > 200"
            ." UNION ALL SELECT 'wp_term_taxonomy', `term_taxonomy_id`, CHAR_LENGTH(`description`) FROM `wp_term_taxonomy` WHERE CHAR_LENGTH(`description`) > 200",
            $sql
        );
    }

    public function test_query_without_checked_tables_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No posts, comments or term_taxonomy table');

        ProseCheck::query(['wp_options'], 'wp_');
    }

    public function test_seeded_rows_pass(): void
    {
        $this->assertSame([], ProseCheck::violations("wp_posts\t12\t640\nwp_2_posts\t4\t300\n", [
            'wp_posts' => [11, 12],
            'wp_2_posts' => [4],
        ]));
    }

    public function test_no_long_rows_pass(): void
    {
        $this->assertSame([], ProseCheck::violations('', []));
    }

    public function test_rows_the_seed_did_not_write_fail(): void
    {
        $this->assertSame([
            'wp_posts row 3: 1500 characters',
            'wp_term_taxonomy row 1: 250 characters',
        ], ProseCheck::violations("wp_posts\t3\t1500\nwp_posts\t12\t640\r\nwp_term_taxonomy\t1\t250\n", [
            'wp_posts' => [12],
            'wp_2_posts' => [3],
        ]));
    }

    public function test_unreadable_output_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unexpected prose check output');

        ProseCheck::violations("wp_posts 3\n", []);
    }

    public function test_seeded_ids_from_json(): void
    {
        $this->assertSame(
            ['wp_posts' => [4, 5], 'wp_2_comments' => [1]],
            ProseCheck::seededFromJson('{"wp_posts": [4, "5"], "wp_2_comments": [1]}')
        );
        $this->assertSame([], ProseCheck::seededFromJson(''));
    }

    public function test_bad_seeded_json_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('seeded rows');

        ProseCheck::seededFromJson('{"wp_posts": 4}');
    }
}
