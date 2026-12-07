<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\DbGuard;
use Throwable;

abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $env = [
            'DB_HOST' => (string) getenv('DB_HOST'),
            'PRESSBRIDGE_REQUIRE_DB' => (string) getenv('PRESSBRIDGE_REQUIRE_DB'),
        ];

        $unreachable = null;

        $decision = DbGuard::decide($env, function () use (&$unreachable): bool {
            try {
                $this->connect();

                return true;
            } catch (Throwable $e) {
                $port = (string) getenv('DB_PORT');
                $unreachable = getenv('DB_HOST').':'.($port === '' ? '3306' : $port).': '.$e->getMessage();

                return false;
            }
        });

        if ($decision === 'skip') {
            $this->markTestSkipped(DbGuard::message('skip', $unreachable));
        }

        if ($decision === 'fail') {
            self::fail(DbGuard::message('fail', $unreachable));
        }
    }

    protected function pdo(): PDO
    {
        return $this->connect();
    }

    private function connect(): PDO
    {
        $port = (string) getenv('DB_PORT');
        $database = (string) getenv('DB_DATABASE');
        $user = (string) getenv('DB_USERNAME');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            (string) getenv('DB_HOST'),
            $port === '' ? '3306' : $port,
            $database === '' ? 'pressbridge' : $database
        );

        return new PDO($dsn, $user === '' ? 'root' : $user, (string) getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
}
