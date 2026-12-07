<?php

declare(strict_types=1);

use PHPUnit\Runner\Version;
use Stallyons\PressBridge\Tools\PhpunitCommand;
use Stallyons\PressBridge\Tools\PhpunitConfig;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$args = array_slice($argv, 1);

// Consumed by the coverage runner; plain test runs ignore it.
if (($args[0] ?? null) === '--with-coverage') {
    array_shift($args);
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
