<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

use InvalidArgumentException;

/**
 * The test matrix cell lists (tests/docker/matrix.json) and the helpers the
 * local Docker runner needs: Testbench and database service mapping, and
 * the pass/fail summary.
 */
final class Matrix
{
    private const TESTBENCH = ['9' => '7', '10' => '8', '11' => '9', '12' => '10', '13' => '11'];

    private const DATABASES = [
        'mysql:8.4' => ['service' => 'mysql84', 'host_port' => 13306],
        'mysql:5.7' => ['service' => 'mysql57', 'host_port' => 13307],
        'mariadb:11' => ['service' => 'mariadb11', 'host_port' => 13308],
        'mariadb:10.11' => ['service' => 'mariadb1011', 'host_port' => 13309],
    ];

    private const SETS = ['smoke', 'full'];

    /**
     * @param  array<string, array<int, array{php:string,laravel:string,db:string,coverage:bool}>>  $sets
     */
    private function __construct(private array $sets) {}

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('matrix.json is not a valid JSON object: '.json_last_error_msg());
        }

        $sets = [];

        foreach (self::SETS as $set) {
            if (! isset($data[$set]) || ! is_array($data[$set])) {
                throw new InvalidArgumentException("matrix.json: \"{$set}\" must be a list of cells.");
            }

            $sets[$set] = [];

            foreach (array_values($data[$set]) as $i => $cell) {
                $sets[$set][] = self::cell($cell, "matrix.json {$set}[{$i}]");
            }
        }

        return new self($sets);
    }

    /**
     * Validates one cell: php, laravel and db strings, optional coverage flag.
     *
     * @return array{php:string,laravel:string,db:string,coverage:bool}
     */
    public static function cell(mixed $cell, string $where = 'cell'): array
    {
        if (! is_array($cell)) {
            throw new InvalidArgumentException("{$where}: a cell must be an object.");
        }

        foreach (['php', 'laravel', 'db'] as $key) {
            if (! isset($cell[$key]) || ! is_string($cell[$key]) || $cell[$key] === '') {
                throw new InvalidArgumentException("{$where}: missing \"{$key}\" (a non-empty string).");
            }
        }

        if (preg_match('/^\d+\.\d+$/', $cell['php']) !== 1) {
            throw new InvalidArgumentException("{$where}: PHP version \"{$cell['php']}\" must look like 8.2.");
        }

        $coverage = $cell['coverage'] ?? false;

        if (! is_bool($coverage)) {
            throw new InvalidArgumentException("{$where}: \"coverage\" must be true or false.");
        }

        self::testbenchFor($cell['laravel']);
        self::dbService($cell['db']);

        return ['php' => $cell['php'], 'laravel' => $cell['laravel'], 'db' => $cell['db'], 'coverage' => $coverage];
    }

    /**
     * @return array<int, array{php:string,laravel:string,db:string,coverage:bool}>
     */
    public function cells(string $set): array
    {
        if (! isset($this->sets[$set])) {
            throw new InvalidArgumentException("Unknown cell set \"{$set}\" (use smoke or full).");
        }

        return $this->sets[$set];
    }

    public static function testbenchFor(string $laravel): string
    {
        if (! isset(self::TESTBENCH[$laravel])) {
            throw new InvalidArgumentException("Laravel {$laravel} is not supported (use 9 to 13).");
        }

        return self::TESTBENCH[$laravel];
    }

    /**
     * @return array{service:string,host_port:int}
     */
    public static function dbService(string $db): array
    {
        if (! isset(self::DATABASES[$db])) {
            throw new InvalidArgumentException(
                "Unknown database \"{$db}\" (use ".implode(', ', array_keys(self::DATABASES)).').'
            );
        }

        return self::DATABASES[$db];
    }

    /**
     * Name of the container a cell runs in. Always starts with
     * "pressbridge-cell-", so cleanup can never touch other containers.
     *
     * @param  array{php:string,laravel:string,db:string}  $cell
     */
    public static function containerName(array $cell): string
    {
        $service = self::dbService($cell['db'])['service'];

        return 'pressbridge-cell-'.str_replace(['.', ':'], '', $cell['php'].'-l'.$cell['laravel'].'-'.$service);
    }

    /**
     * The docker compose arguments `composer matrix down` runs, in order:
     * stop and remove the database containers with their anonymous volumes
     * (the MySQL data), then remove the network. Named volumes such as
     * pressbridge-composer-cache are kept: "down -v" would delete them.
     *
     * @return list<list<string>>
     */
    public static function downSteps(): array
    {
        return [['rm', '--stop', '--force', '-v'], ['down']];
    }

    /**
     * @param  array<int, array{php:string,laravel:string,db:string,passed:bool}>  $results
     */
    public static function summary(array $results): string
    {
        $rows = [['php', 'laravel', 'db', 'result']];
        $passed = 0;

        foreach ($results as $result) {
            $rows[] = [$result['php'], $result['laravel'], $result['db'], $result['passed'] ? 'PASS' : 'FAIL'];
            $passed += $result['passed'] ? 1 : 0;
        }

        $widths = [0, 0, 0];

        foreach ($rows as $row) {
            for ($i = 0; $i < 3; $i++) {
                $widths[$i] = max($widths[$i], strlen($row[$i]));
            }
        }

        $lines = [];

        foreach ($rows as $row) {
            $lines[] = str_pad($row[0], $widths[0]).' | '.str_pad($row[1], $widths[1]).' | '.str_pad($row[2], $widths[2]).' | '.$row[3];
        }

        $lines[] = $passed.'/'.count($results).' passed';

        return implode("\n", $lines);
    }
}
