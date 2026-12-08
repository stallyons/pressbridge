<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Fixtures;

use Closure;
use PDO;
use PDOException;
use RuntimeException;
use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Throwable;

/**
 * Loads a committed WordPress dump into its own database: freshly on first use in each
 * PHP process, then reused (by checksum) for the rest of that process.
 */
final class FixtureLoader
{
    private const MARKER_TABLE = '_pressbridge_fixture';

    /**
     * Labels already loaded by this PHP process; the first load of a label in a process always imports.
     *
     * @var array<string, true>
     */
    private static array $loadedInProcess = [];

    private int $loadsExecuted = 0;

    /**
     * @param  PDO  $server  connection without a database name (needs CREATE and DROP DATABASE)
     * @param  string  $fixturesRoot  repository root holding tests/fixtures/wp/<label>/
     * @param  Closure(string): PDO  $connect  opens a connection to the named database
     */
    public function __construct(private PDO $server, private string $fixturesRoot, private Closure $connect)
    {
        $this->server->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Forgets which labels were loaded in this process, as if a new test run started.
     *
     * @internal for the loader's own tests
     */
    public static function forgetLoaded(): void
    {
        self::$loadedInProcess = [];
    }

    /**
     * Number of times a dump was actually executed by this loader.
     */
    public function loadsExecuted(): int
    {
        return $this->loadsExecuted;
    }

    public function load(string $label): Fixture
    {
        $database = BuildPlan::databaseName($label);
        $dir = BuildPlan::outputDir($this->fixturesRoot, $label);
        $dumpFile = $dir.'/dump.sql';
        $manifestFile = $dir.'/manifest.json';

        $dump = is_file($dumpFile) ? file_get_contents($dumpFile) : false;
        $manifestJson = is_file($manifestFile) ? file_get_contents($manifestFile) : false;

        if ($dump === false || $manifestJson === false) {
            throw new RuntimeException("Fixture \"{$label}\" not found: expected {$dumpFile} and {$manifestFile}.");
        }

        $manifest = json_decode($manifestJson, true);

        if (! is_array($manifest)) {
            throw new RuntimeException("Fixture \"{$label}\": manifest.json is not a JSON object.");
        }

        $checksum = hash('sha256', $dump);
        $loaded = false;

        if (! isset(self::$loadedInProcess[$label]) || $this->storedChecksum($database) !== $checksum) {
            $this->import($label, $database, $dump, $checksum);
            self::$loadedInProcess[$label] = true;
            $loaded = true;
            $this->loadsExecuted++;
        }

        /** @var array<string, mixed> $manifest */
        return new Fixture($label, $database, $manifest, $this->connect, $loaded);
    }

    private function storedChecksum(string $database): ?string
    {
        try {
            $stmt = $this->server->query('SELECT sha256 FROM `'.$database.'`.`'.self::MARKER_TABLE.'` LIMIT 1');
            $value = $stmt === false ? false : $stmt->fetchColumn();
        } catch (PDOException) {
            return null;
        }

        return is_string($value) ? $value : null;
    }

    private function import(string $label, string $database, string $dump, string $checksum): void
    {
        $this->server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
        $this->server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = ($this->connect)($database);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'");
        $pdo->exec('SET NAMES utf8mb4');

        foreach (SqlSplitter::split($dump) as $index => $statement) {
            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                $excerpt = substr(preg_replace('/\s+/', ' ', $statement) ?? $statement, 0, 120);

                throw new RuntimeException(
                    sprintf('Fixture "%s": statement #%d failed (%s): %s', $label, $index + 1, $excerpt, $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        $pdo->exec('CREATE TABLE `'.self::MARKER_TABLE.'` (sha256 CHAR(64) NOT NULL)');
        $stmt = $pdo->prepare('INSERT INTO `'.self::MARKER_TABLE.'` (sha256) VALUES (?)');
        $stmt->execute([$checksum]);
    }
}
