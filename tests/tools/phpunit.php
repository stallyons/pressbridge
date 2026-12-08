<?php

declare(strict_types=1);

use PHPUnit\Runner\Version;
use Stallyons\PressBridge\Tools\CoverageCheck;
use Stallyons\PressBridge\Tools\PhpunitCommand;
use Stallyons\PressBridge\Tools\PhpunitConfig;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

/** @var list<string> $argv */
$argv = $_SERVER['argv'] ?? [];
$args = array_slice($argv, 1);

// --with-coverage: write a clover report, but only once src/ has PHP files
// (PHPUnit warns about a missing coverage filter otherwise).
if (($args[0] ?? null) === '--with-coverage') {
    array_shift($args);

    if (CoverageCheck::srcHasPhpFiles($root.'/src')) {
        $args = array_merge($args, ['--coverage-clover', 'build/coverage/clover.xml']);
    } else {
        fwrite(STDOUT, 'No PHP files in src/ yet: running without coverage.'.PHP_EOL);
    }
}

$command = PhpunitCommand::build(
    PHP_BINARY,
    $root,
    PhpunitConfig::forVersion(Version::id()),
    $args
);

$process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root);

if (! is_resource($process)) {
    fwrite(STDERR, "Could not start PHPUnit.\n");
    exit(1);
}

exit(proc_close($process));
