<?php

declare(strict_types=1);

/*
 * Builds a WordPress fixture database with WP-CLI in a throwaway container,
 * and (default prefix only) the password hash vectors of that version.
 *
 *   composer fixtures:build -- <branch> [--prefix=wp_]   e.g. 7.1
 *   composer fixtures:build -- <profile>                 e.g. multisite
 *   composer fixtures:build-all     6.8 first (its vectors feed older branches),
 *                                   then every other branch, then 7.1 --prefix=xyz_,
 *                                   then every profile
 *
 * A profile (profiles.json) builds on its branch's WordPress, then: converts
 * the site to a subdirectory network ("multisite": true), installs and
 * activates the pinned wordpress.org plugins, sets "options", and runs its
 * seed scripts after the common seed. Each profile script is called three
 * times, with the mode as its first argument:
 *   seed                     after seed.php
 *   manifest <manifest.json> after manifest.php; adds its own top-level key
 *   normalise                after normalise.php
 * A profile script may also write files below /tmp/pb-export in the
 * container (in manifest mode); they are written to the same path below
 * tests/fixtures, replacing the files of those folders.
 *
 * Every build deletes options (and network options) holding long prose
 * written by WordPress or a plugin, and lists them; then it fails if a
 * post, comment or term description longer than 200 characters is in the
 * dump without our seed scripts having written it.
 *
 * Docker is always called with argument arrays (no shell).
 */

use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;
use Stallyons\PressBridge\Tools\Fixtures\FixtureOutput;
use Stallyons\PressBridge\Tools\Fixtures\OptionProse;
use Stallyons\PressBridge\Tools\Fixtures\ProfileMap;
use Stallyons\PressBridge\Tools\Fixtures\ProseCheck;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

$root = dirname(__DIR__, 3);

require $root.'/vendor/autoload.php';

const COMPOSE_PROJECT = 'pressbridge';
const COMPOSE_NETWORK = 'pressbridge_default';
const BUILD_DATABASE = 'fixture_build';
const DB_ROOT_PASSWORD = 'root';
const SITE_HOST = 'pressbridge.test';
const SITE_URL = 'http://'.SITE_HOST;
const WP_ROOT = '/var/www/html';
const SEEDED_FILE = '/tmp/pb-seeded.json';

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
 * @param  array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}  $entry  the branch, with the profile's db when it sets one
 * @param  array{label:string,branch:string,db:string,plugins:list<array{slug:string,version:string}>,multisite:bool,seed:list<string>,options:array<string,mixed>}|null  $profile
 */
function build(string $root, array $entry, string $prefix, ?array $profile = null): bool
{
    $label = $profile === null ? BuildPlan::label($entry['branch'], $prefix) : $profile['label'];
    $vectors = $profile === null && BuildPlan::writesVectors($prefix);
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

    echo PHP_EOL."=== WordPress {$entry['wordpress']} (fixture {$label}".($profile === null ? '' : ', profile').", PHP {$entry['php']}, {$entry['db']}) ===".PHP_EOL;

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
        return buildIn($root, $entry, $prefix, $label, $service, $container, $scratch, $vectors, $source, $profile);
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
 * @param  array{label:string,branch:string,db:string,plugins:list<array{slug:string,version:string}>,multisite:bool,seed:list<string>,options:array<string,mixed>}|null  $profile
 */
function buildIn(string $root, array $entry, string $prefix, string $label, string $service, string $container, string $scratch, bool $vectors, ?array $source, ?array $profile): bool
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

    $multisite = $profile !== null && $profile['multisite'];
    // On a network, every later command names the site it runs on.
    $url = $multisite ? ['--url='.SITE_HOST.'/'] : [];
    $scripts = $profile === null ? [] : $profile['seed'];

    $mu = WP_ROOT.'/wp-content/mu-plugins';

    // The mu-plugins go in before the profile's plugins are activated, so
    // the build is offline from the first plugin load (see
    // pressbridge-fixture.php). Recording pauses during activation.
    if (! $step('install the mu-plugins', run(['docker', 'exec', $container, 'sh', '-c', "mkdir -p {$mu} && cp /pressbridge/mu-plugins/pressbridge-fixture.php /pressbridge/mu-plugins/pressbridge-seeded.php {$mu}/ && rm -f ".SEEDED_FILE]) === 0)
        || ($profile !== null && ! $step('set up the profile', setUpProfile($container, $profile, $url)))
        || ! $step('seed', wp($container, array_merge(['eval-file', '/pressbridge/seed.php', '--user=admin'], $url)))) {
        return false;
    }

    foreach ($scripts as $script) {
        if (! $step("seed {$script}", wp($container, array_merge(['eval-file', '/pressbridge/'.$script, 'seed', '--user=admin'], $url)))) {
            return false;
        }
    }

    // The seeded-rows recorder only runs while the seed scripts do.
    if (! $step('remove the seeded-rows recorder', run(['docker', 'exec', $container, 'rm', "{$mu}/pressbridge-seeded.php"]) === 0)
        || ! $step('manifest', wp($container, array_merge(['eval-file', '/pressbridge/manifest.php', '/tmp/manifest.json'], $url)))) {
        return false;
    }

    foreach ($scripts as $script) {
        if (! $step("manifest {$script}", wp($container, array_merge(['eval-file', '/pressbridge/'.$script, 'manifest', '/tmp/manifest.json'], $url)))) {
            return false;
        }
    }

    // Files a profile script exported to /tmp/pb-export (e.g. ACF field
    // group JSON), read now and written next to the dump.
    $exports = $profile === null ? [] : exportedFiles($container, $scratch);

    if ($exports === null) {
        return $step('read the exported files', false);
    }

    if (($vectors && ! $step('hash vectors', hashVectors($container, $scratch, $source)))
        || ! $step('copy manifest', run(['docker', 'cp', $container.':/tmp/manifest.json', $scratch.'/manifest.json']) === 0)) {
        return false;
    }

    try {
        $manifest = FixtureOutput::decodeManifest((string) file_get_contents($scratch.'/manifest.json'));
    } catch (InvalidArgumentException $e) {
        return $step($e->getMessage(), false);
    }

    foreach ($scripts as $script) {
        if (! $step("normalise {$script}", wp($container, array_merge(['eval-file', '/pressbridge/'.$script, 'normalise'], $url)))) {
            return false;
        }
    }

    // normalise.php covers one site's tables: on a network, run it per site.
    // It runs last: any later WordPress load would write cron state again.
    $sites = $multisite ? siteUrls($manifest) : [[]];

    if ($sites === []) {
        return $step('read the sites from the manifest "multisite" key', false);
    }

    foreach ($sites as $siteUrl) {
        if (! $step('normalise'.($siteUrl === [] ? '' : ' '.$siteUrl[0]), wp($container, array_merge(['eval-file', '/pressbridge/normalise.php'], $siteUrl)))) {
            return false;
        }
    }

    if (! $step('copy the seeded-rows list', run(['docker', 'cp', $container.':'.SEEDED_FILE, $scratch.'/seeded.json']) === 0)
        || ! $step('list tables', mysql($root, $service, 'SHOW TABLES FROM '.BUILD_DATABASE, $scratch.'/tables.txt') === 0)) {
        return false;
    }

    try {
        $hashes = $vectors ? FixtureOutput::decodeManifest((string) file_get_contents($scratch.'/hashes.json')) : null;
        $tables = FixtureOutput::tablesWithPrefix(preg_split('/\R/', trim((string) file_get_contents($scratch.'/tables.txt'))) ?: [], $prefix);
    } catch (InvalidArgumentException $e) {
        return $step($e->getMessage(), false);
    }

    if (! $step('delete prose options', purgeOptionProse($root, $service, $tables, $prefix, $scratch))) {
        return false;
    }

    if (! $step('long-text check', proseCheck($root, $service, $tables, $prefix, $scratch))) {
        return false;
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

    if ($exports !== [] && ! $step('write the exported files', writeExports($root, $exports))) {
        return false;
    }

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
 * Turns the site into a subdirectory network, installs the pinned plugins
 * from wordpress.org and sets the profile's options.
 *
 * @param  array{label:string,branch:string,db:string,plugins:list<array{slug:string,version:string}>,multisite:bool,seed:list<string>,options:array<string,mixed>}  $profile
 * @param  list<string>  $url
 */
function setUpProfile(string $container, array $profile, array $url): bool
{
    if ($profile['multisite'] && ! wp($container, ['core', 'multisite-convert', '--base=/'])) {
        return false;
    }

    foreach ($profile['plugins'] as $plugin) {
        echo "Plugin {$plugin['slug']} {$plugin['version']}: https://downloads.wordpress.org/plugin/{$plugin['slug']}.{$plugin['version']}.zip".PHP_EOL;

        if (! wp($container, array_merge(['plugin', 'install', $plugin['slug'], '--version='.$plugin['version'], $profile['multisite'] ? '--activate-network' : '--activate'], $url))) {
            return false;
        }
    }

    foreach ($profile['options'] as $name => $value) {
        if (! wp($container, array_merge(['option', 'update', $name, json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), '--format=json'], $url))) {
            return false;
        }
    }

    return true;
}

/**
 * The files a profile script wrote below /tmp/pb-export in the builder
 * container, by their path relative to tests/fixtures; null on failure.
 *
 * @return array<string, string>|null
 */
function exportedFiles(string $container, string $scratch): ?array
{
    $list = $scratch.'/exports.txt';

    if (runToFile(['docker', 'exec', '-w', '/tmp', $container, 'sh', '-c', 'if [ -d pb-export ]; then cd pb-export && find . -type f | sort; fi'], $list) !== 0) {
        return null;
    }

    $files = [];

    foreach (preg_split('/\R/', trim((string) file_get_contents($list))) ?: [] as $index => $line) {
        if ($line === '') {
            continue;
        }

        try {
            $relative = FixtureOutput::exportedFile(substr($line, 2));
        } catch (InvalidArgumentException $e) {
            fwrite(STDERR, $e->getMessage().PHP_EOL);

            return null;
        }

        $copy = $scratch.'/export-'.$index;

        if (runToFile(['docker', 'exec', $container, 'cat', '/tmp/pb-export/'.$relative], $copy) !== 0) {
            return null;
        }

        try {
            $files[$relative] = FixtureOutput::exportedText((string) file_get_contents($copy));
        } catch (InvalidArgumentException $e) {
            fwrite(STDERR, "{$relative}: {$e->getMessage()}".PHP_EOL);

            return null;
        }
    }

    return $files;
}

/**
 * Writes the exported files below tests/fixtures and deletes files in the
 * same folders that the export no longer contains.
 *
 * @param  array<string, string>  $files
 */
function writeExports(string $root, array $files): bool
{
    $base = $root.'/tests/fixtures/';
    $existing = [];

    foreach (array_unique(array_map('dirname', array_keys($files))) as $folder) {
        foreach (glob($base.$folder.'/*') ?: [] as $file) {
            if (is_file($file)) {
                $existing[] = $folder.'/'.basename($file);
            }
        }
    }

    foreach (FixtureOutput::staleExports($existing, array_keys($files)) as $stale) {
        if (! unlink($base.$stale)) {
            return false;
        }

        echo "Deleted {$base}{$stale} (no longer exported).".PHP_EOL;
    }

    foreach ($files as $relative => $text) {
        $path = $base.$relative;

        if ((! is_dir(dirname($path)) && ! mkdir(dirname($path), 0777, true)) || file_put_contents($path, $text) === false) {
            return false;
        }

        echo "Wrote {$path}.".PHP_EOL;
    }

    return true;
}

/**
 * The --url argument of every site in the manifest's "multisite" key.
 *
 * @param  array<string, mixed>  $manifest
 * @return list<list<string>>
 */
function siteUrls(array $manifest): array
{
    $sites = is_array($manifest['multisite'] ?? null) && is_array($manifest['multisite']['sites'] ?? null) ? $manifest['multisite']['sites'] : [];
    $urls = [];

    foreach ($sites as $site) {
        if (is_array($site) && is_string($site['domain'] ?? null) && is_string($site['path'] ?? null)) {
            $urls[] = ['--url='.$site['domain'].$site['path']];
        }
    }

    return $urls;
}

/**
 * Deletes options whose value is long natural-language text (see
 * OptionProse), in every options table and the network options, and prints
 * their names.
 *
 * @param  list<string>  $tables
 */
function purgeOptionProse(string $root, string $service, array $tables, string $prefix, string $scratch): bool
{
    try {
        if (mysql($root, $service, 'USE '.BUILD_DATABASE.'; '.OptionProse::query($tables, $prefix), $scratch.'/long-options.txt') !== 0) {
            return false;
        }

        $delete = OptionProse::toDelete((string) file_get_contents($scratch.'/long-options.txt'));
        $statements = OptionProse::deleteSql($delete, $prefix);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return false;
    }

    if ($statements === []) {
        echo 'No prose options to delete.'.PHP_EOL;

        return true;
    }

    foreach ($delete as $table => $names) {
        echo "Deleted prose options from {$table}: ".implode(', ', $names).PHP_EOL;
    }

    return mysql($root, $service, 'USE '.BUILD_DATABASE.'; '.implode('; ', $statements)) === 0;
}

/**
 * Fails when a post, comment or term description longer than
 * ProseCheck::LIMIT characters was not written by our seed scripts.
 *
 * @param  list<string>  $tables
 */
function proseCheck(string $root, string $service, array $tables, string $prefix, string $scratch): bool
{
    try {
        $seeded = ProseCheck::seededFromJson((string) file_get_contents($scratch.'/seeded.json'));

        if (mysql($root, $service, 'USE '.BUILD_DATABASE.'; '.ProseCheck::query($tables, $prefix), $scratch.'/long-rows.txt') !== 0) {
            return false;
        }

        $violations = ProseCheck::violations((string) file_get_contents($scratch.'/long-rows.txt'), $seeded);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return false;
    }

    if ($violations !== []) {
        fwrite(STDERR, 'Text longer than '.ProseCheck::LIMIT.' characters that our seed did not write (WordPress or plugin text must not be committed; delete or replace it in the seed):'.PHP_EOL.'  '.implode(PHP_EOL.'  ', $violations).PHP_EOL);

        return false;
    }

    echo 'Long-text check passed.'.PHP_EOL;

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
        '  composer fixtures:build -- <profile>                 e.g. multisite (see profiles.json)',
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

    $buildDir = $root.'/tests/fixtures/build';

    try {
        $map = VersionMap::fromJson((string) file_get_contents($buildDir.'/versions.json'));
        $profiles = ProfileMap::fromJson((string) file_get_contents($buildDir.'/profiles.json'), $map);
        BuildPlan::validatePrefix($prefix);
        $targets = [];

        if ($all) {
            foreach (BuildPlan::buildAllOrder($map->branches()) as [$b, $p]) {
                $targets[] = [$b, $p, null];
            }

            foreach ($profiles->labels() as $label) {
                $targets[] = [$profiles->get($label)['branch'], 'wp_', $profiles->get($label)];
            }
        } else {
            [$kind, $name] = BuildPlan::target((string) $branch, $map, $profiles);

            if ($kind === 'profile' && $prefix !== 'wp_') {
                throw new InvalidArgumentException('--prefix applies to WordPress branches, not to profiles.');
            }

            $targets[] = $kind === 'branch' ? [$name, $prefix, null] : [$profiles->get($name)['branch'], 'wp_', $profiles->get($name)];
        }

        $builds = [];

        foreach ($targets as [$b, $p, $profile]) {
            BuildPlan::validatePrefix($p);
            $entry = $map->get($b);

            if ($profile !== null) {
                $entry['db'] = $profile['db'];

                foreach ($profile['seed'] as $script) {
                    if (! is_file($buildDir.'/'.$script)) {
                        throw new InvalidArgumentException("Profile \"{$profile['label']}\": seed script {$buildDir}/{$script} does not exist.");
                    }
                }
            }

            BuildPlan::dbService($entry['db']);
            $builds[] = [$entry, $p, $profile];
        }
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return 2;
    }

    foreach ($builds as [$entry, $p, $profile]) {
        if (! build($root, $entry, $p, $profile)) {
            return 1;
        }
    }

    return 0;
}

exit(main($root, array_slice($_SERVER['argv'] ?? [], 1)));
