<?php

declare(strict_types=1);

/*
 * Local test matrix runner. Runs each cell in a pressbridge-php:<php> container
 * against a database from tests/docker/compose.yml.
 *
 *   composer matrix cell <php> <laravel> <db>   e.g. cell 8.0 9 mysql:5.7
 *   composer matrix smoke
 *   composer matrix full
 *   composer matrix down
 *
 * Docker is always called with argument arrays (no shell), so it works the
 * same from cmd, PowerShell and Git Bash.
 */

use Stallyons\PressBridge\Tools\Matrix;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

const COMPOSE_PROJECT = 'pressbridge';

/**
 * Runs a command and relays its output (stdout and stderr merged) through
 * this process. The child never writes to our stdout handle directly: when
 * Composer captures script output on Windows, it uses a temporary file, and
 * two writers on that file overwrite each other's output.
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
 * @param  array{php:string,laravel:string,db:string,coverage:bool}  $cell
 */
function containerScript(array $cell): string
{
    $laravel = $cell['laravel'];
    $testbench = Matrix::testbenchFor($laravel);
    $test = $cell['coverage'] ? 'composer test:coverage && composer coverage:check' : 'composer test';

    return implode(' && ', [
        'set -e',
        'mkdir -p /work',
        'tar -C /src --exclude=./vendor --exclude=./build --exclude=./.git --exclude=./composer.lock -cf - . | tar -C /work -xf -',
        'cd /work',
        // End-of-life Laravel lines have published security advisories, and
        // Composer refuses to install them by default. This throwaway test
        // container must install them anyway to test the versions we support.
        'composer config --global policy.advisories.block false',
        "composer require laravel/framework:{$laravel}.* orchestra/testbench:{$testbench}.* --dev --no-update -n",
        'composer update -n --prefer-dist --no-progress',
        $test,
    ]);
}

/**
 * @param  array{php:string,laravel:string,db:string,coverage:bool}  $cell
 */
function runCell(string $root, array $cell): bool
{
    $db = Matrix::dbService($cell['db']);
    $image = 'pressbridge-php:'.$cell['php'];
    $label = "PHP {$cell['php']} / Laravel {$cell['laravel']} / {$cell['db']}".($cell['coverage'] ? ' (coverage)' : '');

    echo PHP_EOL."=== {$label} ===".PHP_EOL;

    if (run(array_merge(compose($root), ['up', '-d', '--wait', $db['service']])) !== 0) {
        fwrite(STDERR, "Could not start database service {$db['service']}.".PHP_EOL);

        return false;
    }

    if (run(['docker', 'image', 'inspect', $image], true) !== 0) {
        echo "Building {$image} (first time only)...".PHP_EOL;

        $build = ['docker', 'build', '--build-arg', 'PHP='.$cell['php'], '-t', $image, '-f', $root.'/tests/docker/Dockerfile', $root.'/tests/docker'];

        if (run($build) !== 0) {
            fwrite(STDERR, "Could not build {$image}.".PHP_EOL);

            return false;
        }
    }

    $name = Matrix::containerName($cell);

    // A previous run interrupted with Ctrl+C can leave this exact container
    // behind. Remove it (exit code ignored: it usually does not exist).
    run(['docker', 'rm', '-f', '-v', $name], true);

    return run([
        'docker', 'run', '--rm', '--name', $name,
        '--network', COMPOSE_PROJECT.'_default',
        '-v', str_replace('\\', '/', $root).':/src:ro',
        '-v', 'pressbridge-composer-cache:/tmp/composer-cache',
        '-e', 'COMPOSER_CACHE_DIR=/tmp/composer-cache',
        '-e', 'COMPOSER_ROOT_VERSION=dev-develop',
        '-e', 'DB_HOST='.$db['service'],
        '-e', 'DB_PORT=3306',
        '-e', 'DB_DATABASE=pressbridge',
        '-e', 'DB_USERNAME=root',
        '-e', 'DB_PASSWORD=root',
        '-e', 'PRESSBRIDGE_REQUIRE_DB=1',
        $image,
        'sh', '-c', containerScript($cell),
    ]) === 0;
}

function usage(): int
{
    fwrite(STDERR, implode(PHP_EOL, [
        'Usage:',
        '  composer matrix cell <php> <laravel> <db>   e.g. cell 8.0 9 mysql:5.7',
        '  composer matrix smoke                       the smoke set from tests/docker/matrix.json',
        '  composer matrix full                        every cell in tests/docker/matrix.json',
        '  composer matrix down                        stop and remove the pressbridge database containers and their data volumes',
    ]).PHP_EOL);

    return 2;
}

/**
 * @param  array<int, string>  $args
 */
function main(string $root, array $args): int
{
    $command = $args[0] ?? '';

    if ($command === 'down') {
        foreach (Matrix::downSteps() as $step) {
            if (run(array_merge(compose($root), $step)) !== 0) {
                return 1;
            }
        }

        return 0;
    }

    try {
        $matrix = Matrix::fromJson((string) file_get_contents($root.'/tests/docker/matrix.json'));

        if ($command === 'cell') {
            if (count($args) !== 4) {
                return usage();
            }

            $cell = Matrix::cell(['php' => $args[1], 'laravel' => $args[2], 'db' => $args[3]]);

            // Reproduce a listed cell exactly, including its coverage flag.
            foreach ($matrix->cells('full') as $listed) {
                if ($listed['php'] === $cell['php'] && $listed['laravel'] === $cell['laravel'] && $listed['db'] === $cell['db']) {
                    $cell = $listed;
                }
            }

            $cells = [$cell];
        } elseif ($command === 'smoke' || $command === 'full') {
            $cells = $matrix->cells($command);
        } else {
            return usage();
        }
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage().PHP_EOL);

        return 2;
    }

    $results = [];

    foreach ($cells as $cell) {
        $results[] = ['php' => $cell['php'], 'laravel' => $cell['laravel'], 'db' => $cell['db'], 'passed' => runCell($root, $cell)];
    }

    echo PHP_EOL.Matrix::summary($results).PHP_EOL;

    foreach ($results as $result) {
        if (! $result['passed']) {
            return 1;
        }
    }

    return 0;
}

exit(main($root, array_slice($_SERVER['argv'] ?? [], 1)));
