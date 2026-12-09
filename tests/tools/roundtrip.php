<?php

declare(strict_types=1);

/*
 * Runs the WordPress round-trip tests for one WordPress branch: PressBridge
 * writes to the branch's fixture database, and WP-CLI (real WordPress, in its
 * own container) reads the data back.
 *
 *   composer roundtrip 7.1                    database from versions.json, started with Docker Compose
 *   composer roundtrip 7.1 -- --db=mysql:8.4  another local database service
 *   php tests/tools/roundtrip.php 7.1 --db-host=127.0.0.1:3306
 *                                             a database that is already running (CI): the
 *                                             WP-CLI container then uses the host network
 *
 * Steps: start the database, build the WP-CLI image (as the fixture builder
 * does), start the container pressbridge-roundtrip, download WordPress,
 * create wp-config.php for the fixture database (the fixture itself is
 * loaded by the test, before its first WP-CLI call), run the RoundTrip
 * suite, then remove the container and its volumes.
 *
 * Docker is always called with argument arrays (no shell).
 */

use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

const RT_COMPOSE_PROJECT = 'pressbridge';
const RT_CONTAINER = 'pressbridge-roundtrip';
const RT_WP_ROOT = '/var/www/html';
const RT_DB_PASSWORD = 'root';

/**
 * Host port of each local database service (tests/docker/compose.yml), keyed
 * by the service names BuildPlan::dbService() returns: a service added there
 * needs its port here too.
 */
const RT_HOST_PORTS = ['mysql84' => '13306', 'mysql57' => '13307'];

/**
 * Runs a command, relaying its output; returns the exit code.
 *
 * @param  list<string>  $command
 * @param  array<string, string>|null  $env
 */
function rtRun(array $command, bool $quiet = false, ?array $env = null): int
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $out = $quiet ? ['file', $null, 'w'] : STDOUT;
    $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => $out, 2 => $quiet ? ['file', $null, 'w'] : STDERR], $pipes, null, $env);

    if (! is_resource($process)) {
        fwrite(STDERR, 'Could not start: '.implode(' ', $command).PHP_EOL);

        return 1;
    }

    return proc_close($process);
}

/**
 * @param  list<string>  $args
 */
function rtWp(array $args): bool
{
    return rtRun(array_merge(['docker', 'exec', '-w', RT_WP_ROOT, RT_CONTAINER, 'wp'], $args)) === 0;
}

function rtUsage(): int
{
    fwrite(STDERR, implode(PHP_EOL, [
        'Usage:',
        '  composer roundtrip <branch> [-- --db=mysql:5.7|mysql:8.4]   e.g. 7.1 -- --db=mysql:8.4',
        '  php tests/tools/roundtrip.php <branch> --db-host=<host>:<port>',
    ]).PHP_EOL);

    return 2;
}

/**
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function rtImage(string $root, array $entry): ?string
{
    $image = 'pressbridge-wpcli:'.$entry['php'];

    if (rtRun(['docker', 'image', 'inspect', $image], true) === 0) {
        return $image;
    }

    echo "Building {$image} (first time only)...".PHP_EOL;

    return rtRun([
        'docker', 'build',
        '--build-arg', 'PHP='.$entry['php'],
        '--build-arg', 'WP_CLI='.$entry['wp_cli'],
        '-t', $image,
        '-f', $root.'/tests/fixtures/build/Dockerfile',
        $root.'/tests/fixtures/build',
    ]) === 0 ? $image : null;
}

/**
 * Downloads WordPress: the no-content package when there is one, otherwise
 * the full package. Themes and plugins are not needed to read the data.
 *
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function rtDownload(array $entry): bool
{
    return rtWp(['core', 'download', '--version='.$entry['wordpress'], '--skip-content', '--force'])
        || rtWp(['core', 'download', '--version='.$entry['wordpress'], '--force']);
}

/**
 * @param  array<int, string>  $args
 */
function rtMain(string $root, array $args): int
{
    $branch = null;
    $db = null;
    $dbHost = null;

    foreach ($args as $arg) {
        if (str_starts_with($arg, '--db=')) {
            $db = substr($arg, strlen('--db='));
        } elseif (str_starts_with($arg, '--db-host=')) {
            $dbHost = substr($arg, strlen('--db-host='));
        } elseif ($arg === '--') {
            continue;
        } elseif (str_starts_with($arg, '-') || $branch !== null) {
            return rtUsage();
        } else {
            $branch = $arg;
        }
    }

    if ($branch === null || ($db !== null && $dbHost !== null)) {
        return rtUsage();
    }

    try {
        $entry = VersionMap::fromJson((string) file_get_contents($root.'/tests/fixtures/build/versions.json'))->get($branch);
        $label = BuildPlan::label($branch, 'wp_');
        $service = $dbHost === null ? BuildPlan::dbService($db ?? $entry['db']) : null;
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return 2;
    }

    if ($dbHost !== null && preg_match('/^[^:\s]+:\d+$/', $dbHost) !== 1) {
        fwrite(STDERR, "--db-host must be <host>:<port>, not \"{$dbHost}\".".PHP_EOL);

        return 2;
    }

    $manifestFile = BuildPlan::outputDir($root, $label).'/manifest.json';
    $manifest = is_file($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;

    if (! is_array($manifest) || ! is_string($manifest['prefix'] ?? null) || $manifest['prefix'] === '') {
        fwrite(STDERR, "No fixture manifest with a table prefix at {$manifestFile}. Build the fixture first: composer fixtures:build -- {$branch}".PHP_EOL);

        return 2;
    }

    $prefix = $manifest['prefix'];
    $database = BuildPlan::databaseName($label);

    if ($service !== null) {
        // The WP-CLI container reaches the service by name; PHPUnit by its host port.
        $wpDbHost = $service.':3306';
        $network = RT_COMPOSE_PROJECT.'_default';
        [$phpunitHost, $phpunitPort] = ['127.0.0.1', RT_HOST_PORTS[$service]];
    } else {
        $wpDbHost = (string) $dbHost;
        $network = 'host';
        [$phpunitHost, $phpunitPort] = explode(':', (string) $dbHost, 2);
    }

    echo "=== Round-trip: WordPress {$entry['wordpress']} (fixture {$label}, database {$database}, PHP {$entry['php']}, WP-CLI {$entry['wp_cli']}) ===".PHP_EOL;

    if ($service !== null && rtRun(['docker', 'compose', '-f', $root.'/tests/docker/compose.yml', '-p', RT_COMPOSE_PROJECT, 'up', '-d', '--wait', $service]) !== 0) {
        fwrite(STDERR, "Could not start database service {$service}.".PHP_EOL);

        return 1;
    }

    $image = rtImage($root, $entry);

    if ($image === null) {
        fwrite(STDERR, "Could not build pressbridge-wpcli:{$entry['php']}.".PHP_EOL);

        return 1;
    }

    // A run interrupted earlier can leave the container behind.
    rtRun(['docker', 'rm', '-f', '-v', RT_CONTAINER], true);

    try {
        if (rtRun(['docker', 'run', '-d', '--rm', '--name', RT_CONTAINER, '--network', $network, $image, 'sleep', 'infinity'], true) !== 0) {
            fwrite(STDERR, 'Could not start the WP-CLI container.'.PHP_EOL);

            return 1;
        }

        if (! rtDownload($entry)) {
            fwrite(STDERR, "Could not download WordPress {$entry['wordpress']}.".PHP_EOL);

            return 1;
        }

        if (! rtWp(['config', 'create', '--dbname='.$database, '--dbprefix='.$prefix, '--dbhost='.$wpDbHost, '--dbuser=root', '--dbpass='.RT_DB_PASSWORD, '--dbcharset=utf8mb4', '--skip-check', '--force'])) {
            fwrite(STDERR, 'Could not create wp-config.php.'.PHP_EOL);

            return 1;
        }

        $env = array_merge(getenv(), [
            'DB_HOST' => $phpunitHost,
            'DB_PORT' => $phpunitPort,
            'DB_DATABASE' => 'pressbridge',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => RT_DB_PASSWORD,
            'PRESSBRIDGE_REQUIRE_DB' => '1',
            'PRESSBRIDGE_WP_CLI' => 'docker exec -w '.RT_WP_ROOT.' '.RT_CONTAINER.' wp',
            'PRESSBRIDGE_ROUNDTRIP_LABEL' => $label,
        ]);

        return rtRun([PHP_BINARY, $root.'/tests/tools/phpunit.php', '--testsuite', 'RoundTrip'], false, $env);
    } finally {
        rtRun(['docker', 'rm', '-f', '-v', RT_CONTAINER], true);
    }
}

exit(rtMain($root, array_slice($_SERVER['argv'] ?? [], 1)));
