<?php

declare(strict_types=1);

/*
 * Builds a WordPress fixture database with WP-CLI in a throwaway container.
 *
 *   composer fixtures:build -- <branch> [--prefix=wp_]   e.g. 7.1
 *   composer fixtures:build-all
 *
 * Docker is always called with argument arrays (no shell).
 */

use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

$root = dirname(__DIR__, 3);

require $root.'/vendor/autoload.php';

const COMPOSE_PROJECT = 'pressbridge';

/**
 * Runs a command and relays its output (stdout and stderr merged) through
 * this process, as tests/docker/matrix.php does.
 *
 * @param  list<string>  $command
 */
function run(array $command, bool $quiet = false): int
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes); // @phpstan-ignore argument.type (stub omits the int redirect target)

    if (! is_resource($process)) {
        fwrite(STDERR, 'Could not start: '.implode(' ', $command).PHP_EOL);

        return 1;
    }

    while (! feof($pipes[1])) {
        $chunk = fread($pipes[1], 8192);

        if ($chunk === false) {
            break;
        }

        if (! $quiet) {
            fwrite(STDOUT, $chunk);
        }
    }

    fclose($pipes[1]);

    return proc_close($process);
}

/**
 * @return list<string>
 */
function compose(string $root): array
{
    return ['docker', 'compose', '-f', $root.'/tests/docker/compose.yml', '-p', COMPOSE_PROJECT];
}

/**
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function ensureImage(string $root, array $entry): bool
{
    $image = 'pressbridge-wpcli:'.$entry['php'];

    if (run(['docker', 'image', 'inspect', $image], true) === 0) {
        return true;
    }

    echo "Building {$image} (first time only)...".PHP_EOL;

    return run([
        'docker', 'build',
        '--build-arg', 'PHP='.$entry['php'],
        '--build-arg', 'WP_CLI='.$entry['wp_cli'],
        '-t', $image,
        '-f', $root.'/tests/fixtures/build/Dockerfile',
        $root.'/tests/fixtures/build',
    ]) === 0;
}

/**
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function build(string $root, array $entry, string $prefix): bool
{
    $label = BuildPlan::label($entry['branch'], $prefix);

    echo PHP_EOL."=== WordPress {$entry['wordpress']} (fixture {$label}, PHP {$entry['php']}) ===".PHP_EOL;

    if (run(array_merge(compose($root), ['up', '-d', '--wait', 'mysql57'])) !== 0) {
        fwrite(STDERR, 'Could not start database service mysql57.'.PHP_EOL);

        return false;
    }

    if (! ensureImage($root, $entry)) {
        fwrite(STDERR, "Could not build pressbridge-wpcli:{$entry['php']}.".PHP_EOL);

        return false;
    }

    // Tasks 2 and 3 add seeding and dumping. For now, prove the image works.
    return run(['docker', 'run', '--rm', '--name', 'pressbridge-wpcli-'.preg_replace('/[^a-z0-9]+/', '-', $label), 'pressbridge-wpcli:'.$entry['php'], 'wp', '--info']) === 0;
}

function usage(): int
{
    fwrite(STDERR, implode(PHP_EOL, [
        'Usage:',
        '  composer fixtures:build -- <branch> [--prefix=wp_]   e.g. 7.1',
        '  composer fixtures:build-all',
    ]).PHP_EOL);

    return 2;
}

/**
 * @param  array<int, string>  $args
 */
function main(string $root, array $args): int
{
    $all = false;
    $branch = null;
    $prefix = 'wp_';

    foreach ($args as $arg) {
        if ($arg === '--all') {
            $all = true;
        } elseif (str_starts_with($arg, '--prefix=')) {
            $prefix = substr($arg, strlen('--prefix='));
        } elseif (str_starts_with($arg, '-') || $branch !== null) {
            return usage();
        } else {
            $branch = $arg;
        }
    }

    if ($all === ($branch !== null)) {
        return usage();
    }

    try {
        $map = VersionMap::fromJson((string) file_get_contents($root.'/tests/fixtures/build/versions.json'));
        BuildPlan::validatePrefix($prefix);
        $entries = array_map(static fn (string $b): array => $map->get($b), $all ? $map->branches() : [(string) $branch]);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return 2;
    }

    foreach ($entries as $entry) {
        if (! build($root, $entry, $prefix)) {
            return 1;
        }
    }

    return 0;
}

exit(main($root, array_slice($argv, 1)));
