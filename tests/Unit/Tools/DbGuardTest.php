<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools;

use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\DbGuard;

/**
 * Harness smoke test: the integration database guard decisions.
 */
class DbGuardTest extends TestCase
{
    public static function up(): bool
    {
        return true;
    }

    public static function down(): bool
    {
        return false;
    }

    public function test_no_host_and_no_require_skips(): void
    {
        $this->assertSame('skip', DbGuard::decide([], [self::class, 'down']));
    }

    public function test_no_host_with_require_fails(): void
    {
        $this->assertSame('fail', DbGuard::decide(['PRESSBRIDGE_REQUIRE_DB' => '1'], [self::class, 'up']));
    }

    public function test_host_set_and_connect_ok_runs(): void
    {
        $this->assertSame('run', DbGuard::decide(['DB_HOST' => 'db'], [self::class, 'up']));
    }

    public function test_unreachable_host_without_require_skips(): void
    {
        $this->assertSame('skip', DbGuard::decide(['DB_HOST' => 'db'], [self::class, 'down']));
    }

    public function test_require_db_with_unreachable_host_fails(): void
    {
        $env = ['DB_HOST' => 'db', 'PRESSBRIDGE_REQUIRE_DB' => '1'];

        $this->assertSame('fail', DbGuard::decide($env, [self::class, 'down']));
    }

    public function test_skip_message_text(): void
    {
        $this->assertSame('No database configured (set DB_HOST)', DbGuard::message('skip'));
    }

    public function test_host_reachable_with_require_runs(): void
    {
        $env = ['DB_HOST' => 'db', 'PRESSBRIDGE_REQUIRE_DB' => '1'];

        $this->assertSame('run', DbGuard::decide($env, [self::class, 'up']));
    }

    public function test_unreachable_skip_message_names_host_and_error(): void
    {
        $message = DbGuard::message('skip', 'db:3306: SQLSTATE[HY000] [2002] Connection refused');

        $this->assertStringContainsString('db:3306', $message);
        $this->assertStringContainsString('Connection refused', $message);
        $this->assertStringNotContainsString('set DB_HOST', $message);
    }

    public function test_unreachable_fail_message_names_host_and_error(): void
    {
        $message = DbGuard::message('fail', 'db:3306: Connection refused');

        $this->assertStringContainsString('PRESSBRIDGE_REQUIRE_DB=1', $message);
        $this->assertStringContainsString('db:3306: Connection refused', $message);
    }

    public function test_not_configured_fail_message_mentions_db_host(): void
    {
        $this->assertStringContainsString('DB_HOST', DbGuard::message('fail'));
    }
}
