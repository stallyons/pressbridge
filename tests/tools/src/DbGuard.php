<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

/**
 * Decides whether integration tests run, are skipped, or fail.
 */
final class DbGuard
{
    /**
     * @param array<string, mixed> $env
     * @param callable(): bool     $canConnect
     */
    public static function decide(array $env, callable $canConnect): string
    {
        $require = (string) ($env['PRESSBRIDGE_REQUIRE_DB'] ?? '') === '1';
        $host = (string) ($env['DB_HOST'] ?? '');

        if ($host === '') {
            return $require ? 'fail' : 'skip';
        }

        if ($canConnect()) {
            return 'run';
        }

        return $require ? 'fail' : 'skip';
    }

    public static function message(string $decision): string
    {
        if ($decision === 'skip') {
            return 'No database configured (set DB_HOST)';
        }

        if ($decision === 'fail') {
            return 'Database required (PRESSBRIDGE_REQUIRE_DB=1) but not configured or not reachable';
        }

        return '';
    }
}
