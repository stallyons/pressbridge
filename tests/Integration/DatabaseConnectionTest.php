<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

/**
 * Harness smoke test: the configured MySQL or MariaDB server answers.
 */
class DatabaseConnectionTest extends IntegrationTestCase
{
    public function test_select_one_returns_one(): void
    {
        $this->assertSame(1, (int) $this->pdo()->query('SELECT 1')->fetchColumn());

        $version = $this->pdo()->query('SELECT VERSION()')->fetchColumn();
        $this->assertIsString($version);
        $this->assertNotSame('', $version);
    }
}
