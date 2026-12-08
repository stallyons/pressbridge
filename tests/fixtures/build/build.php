<?php

declare(strict_types=1);

/*
 * Builds a WordPress fixture database with WP-CLI in a throwaway container,
 * and (default prefix only) the password hash vectors of that version.
 *
 *   composer fixtures:build -- <branch> [--prefix=wp_]   e.g. 7.1
 *   composer fixtures:build-all     6.8 first (its vectors feed older branches),
 *                                   then every other branch, then 7.1 --prefix=xyz_
 *
 * Docker is always called with argument arrays (no shell).
 */

use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\FixtureOutput;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

$root = dirname(__DIR__, 3);

require $root.'/vendor/autoload.php';

const COMPOSE_PROJECT = 'pressbridge';
const COMPOSE_NETWORK = 'pressbridge_default';
const BUILD_DATABASE = 'fixture_build';
const DB_ROOT_PASSWORD = 'root';
const SITE_URL = 'http://pressbridge.test';
const WP_ROOT = '/var/www/html';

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
 * Runs a command with its stdout written to a file; stderr is relayed.
 *
 * @param  list<string>  $command
 */
function runToFile(array $command, string $file): int
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['file', $file, 'w'], 2 => ['pipe', 'w']], $pipes);

    if (! is_resource($process)) {
        fwrite(STDERR, 'Could not start: '.implode(' ', $command).PHP_EOL);

        return 1;
    }

    fwrite(STDERR, (string) stream_get_contents($pipes[2]));
    fclose($pipes[2]);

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
 * Runs SQL as root inside the database service, with the server's own client.
 */
function mysql(string $root, string $service, string $sql, ?string $outFile = null): int
{
    $command = array_merge(compose($root), ['exec', '-T', '-e', 'MYSQL_PWD='.DB_ROOT_PASSWORD, $service, 'mysql', '-uroot', '-N', '-B', '-e', $sql]);

    return $outFile === null ? run($command) : runToFile($command, $outFile);
}

/**
 * Runs WP-CLI inside the builder container.
 *
 * @param  list<string>  $args
 */
function wp(string $container, array $args): bool
{
    return run(array_merge(['docker', 'exec', '-w', WP_ROOT, $container, 'wp'], $args)) === 0;
}

/**
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function build(string $root, array $entry, string $prefix): bool
{
    $label = BuildPlan::label($entry['branch'], $prefix);
    $vectors = BuildPlan::writesVectors($prefix);
    $source = null;

    if ($vectors && BuildPlan::needsVectorSource($entry['branch'])) {
        $sourceFile = BuildPlan::vectorPath($root, BuildPlan::VECTOR_SOURCE_BRANCH);

        if (! is_file($sourceFile)) {
            fwrite(STDERR, "WordPress {$entry['branch']} checks a \$wp\$ hash recorded by WordPress ".BuildPlan::VECTOR_SOURCE_BRANCH.", but {$sourceFile} does not exist. Run: composer fixtures:build -- ".BuildPlan::VECTOR_SOURCE_BRANCH.' (or composer fixtures:build-all).'.PHP_EOL);

            return false;
        }

        try {
            $source = FixtureOutput::generatedVector((string) file_get_contents($sourceFile), 'ascii');
        } catch (InvalidArgumentException $e) {
            fwrite(STDERR, "{$sourceFile}: {$e->getMessage()}".PHP_EOL);

            return false;
        }
    }

    $service = BuildPlan::dbService($entry['db']);
    $container = 'pressbridge-wpcli-'.preg_replace('/[^a-z0-9]+/', '-', $label);

    echo PHP_EOL."=== WordPress {$entry['wordpress']} (fixture {$label}, PHP {$entry['php']}, {$entry['db']}) ===".PHP_EOL;

    if (run(array_merge(compose($root), ['up', '-d', '--wait', $service])) !== 0) {
        fwrite(STDERR, "Could not start database service {$service}.".PHP_EOL);

        return false;
    }

    if (! ensureImage($root, $entry)) {
        fwrite(STDERR, "Could not build pressbridge-wpcli:{$entry['php']}.".PHP_EOL);

        return false;
    }

    $scratch = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pressbridge-fixture-'.getmypid();

    if (! is_dir($scratch) && ! mkdir($scratch, 0777, true)) {
        fwrite(STDERR, "Could not create {$scratch}.".PHP_EOL);

        return false;
    }

    try {
        return buildIn($root, $entry, $prefix, $label, $service, $container, $scratch, $vectors, $source);
    } finally {
        run(['docker', 'rm', '-f', $container], true);
        mysql($root, $service, 'DROP DATABASE IF EXISTS '.BUILD_DATABASE);

        foreach ((array) glob($scratch.'/*') as $file) {
            @unlink((string) $file);
        }

        @rmdir($scratch);
    }
}

/**
 * Downloads WordPress without the bundled themes and plugins: the
 * "-no-content" package when WordPress publishes one, otherwise the full
 * package with wp-content/themes and wp-content/plugins emptied.
 *
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 */
function download(string $container, array $entry): bool
{
    if (wp($container, ['core', 'download', '--version='.$entry['wordpress'], '--skip-content', '--force'])) {
        echo 'Download path: no-content package.'.PHP_EOL;

        return true;
    }

    echo 'No no-content package for this version; falling back to the full package.'.PHP_EOL;

    if (! wp($container, ['core', 'download', '--version='.$entry['wordpress'], '--force'])) {
        return false;
    }

    $clean = 'find '.WP_ROOT.'/wp-content/themes '.WP_ROOT.'/wp-content/plugins -mindepth 1 -maxdepth 1 ! -name index.php -exec rm -rf {} +';

    if (run(['docker', 'exec', $container, 'sh', '-c', $clean]) !== 0) {
        return false;
    }

    echo 'Download path: full package, bundled themes and plugins removed.'.PHP_EOL;

    return true;
}

/**
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry
 * @param  array{plain:string,hash:string}|null  $source
 */
function buildIn(string $root, array $entry, string $prefix, string $label, string $service, string $container, string $scratch, bool $vectors, ?array $source): bool
{
    $step = static function (string $what, bool $ok): bool {
        if (! $ok) {
            fwrite(STDERR, "Fixture build failed: {$what}.".PHP_EOL);
        }

        return $ok;
    };

    // A fresh build database and a fresh builder container. WordPress lives
    // only inside the container; our scripts are mounted read-only.
    run(['docker', 'rm', '-f', $container], true);

    if (! $step('create database', mysql($root, $service, 'DROP DATABASE IF EXISTS '.BUILD_DATABASE.'; CREATE DATABASE '.BUILD_DATABASE.' CHARACTER SET utf8mb4') === 0)
        || ! $step('start builder container', run([
            'docker', 'run', '-d', '--name', $container,
            '--network', COMPOSE_NETWORK,
            '-v', str_replace('\\', '/', $root).'/tests/fixtures/build:/pressbridge:ro',
            'pressbridge-wpcli:'.$entry['php'],
            'sleep', 'infinity',
        ], true) === 0)) {
        return false;
    }

    $salts = [];

    foreach (BuildPlan::salts() as $name => $value) {
        $salts[] = ['config', 'set', $name, $value, '--type=constant'];
    }

    if (! $step('download WordPress', download($container, $entry))) {
        return false;
    }

    $steps = array_merge([
        'create wp-config.php' => ['config', 'create', '--dbname='.BUILD_DATABASE, '--dbuser=root', '--dbpass='.DB_ROOT_PASSWORD, '--dbhost='.$service, '--dbprefix='.$prefix, '--dbcharset=utf8mb4', '--skip-salts', '--skip-check'],
    ], array_combine(array_map(static fn (array $s): string => 'set '.$s[2], $salts), $salts), [
        'install WordPress' => ['core', 'install', '--url='.SITE_URL, '--title=PressBridge Fixture', '--admin_user=admin', '--admin_password=pb-admin-pass', '--admin_email=admin@pressbridge.test', '--skip-email'],
    ]);

    foreach ($steps as $what => $args) {
        if (! $step($what, wp($container, $args))) {
            return false;
        }
    }

    if (! $step('install the mu-plugin', run(['docker', 'exec', $container, 'sh', '-c', 'mkdir -p '.WP_ROOT.'/wp-content/mu-plugins && cp /pressbridge/mu-plugins/pressbridge-fixture.php '.WP_ROOT.'/wp-content/mu-plugins/']) === 0)
        || ! $step('seed', wp($container, ['eval-file', '/pressbridge/seed.php', '--user=admin']))
        || ! $step('manifest', wp($container, ['eval-file', '/pressbridge/manifest.php', '/tmp/manifest.json']))
        || ($vectors && ! $step('hash vectors', hashVectors($container, $scratch, $source)))
        || ! $step('normalise', wp($container, ['eval-file', '/pressbridge/normalise.php']))
        || ! $step('copy manifest', run(['docker', 'cp', $container.':/tmp/manifest.json', $scratch.'/manifest.json']) === 0)) {
        return false;
    }

    if (! $step('list tables', mysql($root, $service, 'SHOW TABLES FROM '.BUILD_DATABASE, $scratch.'/tables.txt') === 0)) {
        return false;
    }

    try {
        $manifest = FixtureOutput::decodeManifest((string) file_get_contents($scratch.'/manifest.json'));
        $hashes = $vectors ? FixtureOutput::decodeManifest((string) file_get_contents($scratch.'/hashes.json')) : null;
        $tables = FixtureOutput::tablesWithPrefix(preg_split('/\R/', trim((string) file_get_contents($scratch.'/tables.txt'))) ?: [], $prefix);
    } catch (InvalidArgumentException $e) {
        return $step($e->getMessage(), false);
    }

    $dump = array_merge(compose($root), [
        'exec', '-T', '-e', 'MYSQL_PWD='.DB_ROOT_PASSWORD, $service, 'mysqldump', '-uroot',
        '--skip-dump-date', '--skip-comments', '--single-transaction', '--default-character-set=utf8mb4', '--skip-add-locks', '--no-tablespaces',
        BUILD_DATABASE,
    ], $tables);

    if (! $step('mysqldump', runToFile($dump, $scratch.'/dump.sql') === 0)) {
        return false;
    }

    try {
        $sql = FixtureOutput::dumpText((string) file_get_contents($scratch.'/dump.sql'));
    } catch (InvalidArgumentException $e) {
        return $step($e->getMessage(), false);
    }

    $out = BuildPlan::outputDir($root, $label);

    if (! is_dir($out) && ! mkdir($out, 0777, true)) {
        return $step("create {$out}", false);
    }

    file_put_contents($out.'/dump.sql', $sql);
    file_put_contents($out.'/manifest.json', FixtureOutput::manifestJson($manifest));

    echo "Wrote {$out}/dump.sql (".number_format(strlen($sql)).' bytes) and manifest.json.'.PHP_EOL;

    if ($hashes !== null) {
        $file = BuildPlan::vectorPath($root, $entry['branch']);

        if (! is_dir(dirname($file)) && ! mkdir(dirname($file), 0777, true)) {
            return $step('create '.dirname($file), false);
        }

        // The site's fixed keys and salts. No password hash depends on these;
        // they are recorded for later cookie and nonce tests.
        file_put_contents($file, FixtureOutput::manifestJson(['salts' => BuildPlan::salts()] + $hashes));
        echo "Wrote {$file}.".PHP_EOL;
    }

    return true;
}

/**
 * Runs hashes.php in the builder container and copies its output to
 * $scratch/hashes.json. $source is the 6.8 "ascii" $wp$ vector, for
 * versions that do not write $wp$ hashes themselves.
 *
 * @param  array{plain:string,hash:string}|null  $source
 */
function hashVectors(string $container, string $scratch, ?array $source): bool
{
    $args = ['eval-file', '/pressbridge/hashes.php', '/tmp/hashes.json'];

    if ($source !== null) {
        file_put_contents($scratch.'/wp-source.json', json_encode($source, JSON_THROW_ON_ERROR));

        if (run(['docker', 'cp', $scratch.'/wp-source.json', $container.':/tmp/wp-source.json']) !== 0) {
            return false;
        }

        $args[] = '/tmp/wp-source.json';
    }

    return wp($container, $args)
        && run(['docker', 'cp', $container.':/tmp/hashes.json', $scratch.'/hashes.json']) === 0;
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
        $builds = [];

        foreach ($all ? BuildPlan::buildAllOrder($map->branches()) : [[(string) $branch, $prefix]] as [$b, $p]) {
            BuildPlan::validatePrefix($p);
            $builds[] = [$map->get($b), $p];
            BuildPlan::dbService($map->get($b)['db']);
        }
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return 2;
    }

    foreach ($builds as [$entry, $p]) {
        if (! build($root, $entry, $p)) {
            return 1;
        }
    }

    return 0;
}

exit(main($root, array_slice($argv, 1)));
