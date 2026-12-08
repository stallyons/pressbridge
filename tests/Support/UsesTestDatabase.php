<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support;

use PDO;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;
use Stallyons\PressBridge\Tests\Support\Fixtures\FixtureLoader;
use Stallyons\PressBridge\Tools\DbGuard;
use Throwable;

/**
 * Access to the MySQL/MariaDB test server and the committed WordPress fixtures.
 * Tests skip without a database unless PRESSBRIDGE_REQUIRE_DB is set.
 */
trait UsesTestDatabase
{
    protected function requireTestDatabase(): void
    {
        $env = [
            'DB_HOST' => (string) getenv('DB_HOST'),
            'PRESSBRIDGE_REQUIRE_DB' => (string) getenv('PRESSBRIDGE_REQUIRE_DB'),
        ];

        $unreachable = null;

        $decision = DbGuard::decide($env, function () use (&$unreachable): bool {
            try {
                $this->connectToTestDatabase();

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
        return $this->connectToTestDatabase();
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
        return new FixtureLoader($this->serverPdo(), $fixturesRoot, fn (string $database): PDO => $this->connectToTestDatabase($database));
    }

    /**
     * A connection without a database name, for CREATE and DROP DATABASE.
     */
    protected function serverPdo(): PDO
    {
        return $this->connectToTestDatabase(null);
    }

    /**
     * Laravel / Capsule connection settings for a loaded fixture.
     *
     * @return array<string, mixed>
     */
    protected function connectionParams(Fixture $fixture): array
    {
        $port = (string) getenv('DB_PORT');
        $user = (string) getenv('DB_USERNAME');

        return [
            'driver' => 'mysql',
            'host' => (string) getenv('DB_HOST'),
            'port' => $port === '' ? '3306' : $port,
            'database' => $fixture->database(),
            'username' => $user === '' ? 'root' : $user,
            'password' => (string) getenv('DB_PASSWORD'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_520_ci',
            'prefix' => $fixture->prefix(),
        ];
    }

    private function connectToTestDatabase(?string $database = ''): PDO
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
