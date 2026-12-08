<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;
use Stallyons\PressBridge\Tests\Support\Fixtures\FixtureLoader;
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

    /**
     * Loads a committed WordPress fixture (once per distinct dump) and returns it.
     */
    protected function fixture(string $label): Fixture
    {
        return $this->fixtureLoader(dirname(__DIR__, 2))->load($label);
    }

    protected function fixtureLoader(string $fixturesRoot): FixtureLoader
    {
        return new FixtureLoader($this->serverPdo(), $fixturesRoot, fn (string $database): PDO => $this->connect($database));
    }

    /**
     * A connection without a database name, for CREATE and DROP DATABASE.
     */
    protected function serverPdo(): PDO
    {
        return $this->connect(null);
    }

    private function connect(?string $database = ''): PDO
    {
        $port = (string) getenv('DB_PORT');
        $user = (string) getenv('DB_USERNAME');

        if ($database === '') {
            $configured = (string) getenv('DB_DATABASE');
            $database = $configured === '' ? 'pressbridge' : $configured;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;%scharset=utf8mb4',
            (string) getenv('DB_HOST'),
            $port === '' ? '3306' : $port,
            $database === null ? '' : 'dbname='.$database.';'
        );

        return new PDO($dsn, $user === '' ? 'root' : $user, (string) getenv('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
}
