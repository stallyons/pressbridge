<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support\Fixtures;

use Stallyons\PressBridge\Tests\Support\Fixtures\SqlSplitter;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Harness test: splitting a SQL dump into single statements.
 */
class SqlSplitterTest extends TestCase
{
    public function test_two_simple_statements(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlSplitter::split("SELECT 1;\nSELECT 2;\n"));
    }

    public function test_semicolon_inside_single_quoted_string(): void
    {
        $this->assertSame(["INSERT INTO t VALUES ('a;b')", 'SELECT 1'], SqlSplitter::split("INSERT INTO t VALUES ('a;b');SELECT 1;"));
    }

    public function test_doubled_quote_escape(): void
    {
        $this->assertSame(["INSERT INTO t VALUES ('it''s;ok')"], SqlSplitter::split("INSERT INTO t VALUES ('it''s;ok');"));
    }

    public function test_backslash_quote_escape(): void
    {
        $sql = "INSERT INTO t VALUES ('it".chr(92)."'s;ok')";

        $this->assertSame([$sql, 'SELECT 1'], SqlSplitter::split($sql.';SELECT 1;'));
    }

    public function test_semicolon_inside_backtick_identifier(): void
    {
        $this->assertSame(['SELECT `a;b` FROM t'], SqlSplitter::split('SELECT `a;b` FROM t;'));
    }

    public function test_comments_are_dropped(): void
    {
        $sql = "-- a comment; with semicolon\nSELECT 1; /* block; comment */ SELECT 2;";

        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlSplitter::split($sql));
    }

    public function test_conditional_comment_is_kept_as_a_statement(): void
    {
        $this->assertSame(['/*!40101 SET NAMES utf8mb4 */', 'SELECT 1'], SqlSplitter::split("/*!40101 SET NAMES utf8mb4 */;\nSELECT 1;"));
    }

    public function test_trailing_statement_without_semicolon(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlSplitter::split("SELECT 1;\nSELECT 2"));
    }

    public function test_empty_input_gives_no_statements(): void
    {
        $this->assertSame([], SqlSplitter::split(''));
        $this->assertSame([], SqlSplitter::split("  \n-- only a comment\n"));
    }
}
