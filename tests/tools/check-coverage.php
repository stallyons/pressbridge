<?php

declare(strict_types=1);

use Stallyons\PressBridge\Tools\CoverageCheck;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$cloverPath = $argv[1] ?? 'build/coverage/clover.xml';
$absolute = preg_match('#^([a-zA-Z]:)?[\\\\/]#', $cloverPath) === 1 ? $cloverPath : $root.'/'.$cloverPath;
$clover = is_file($absolute) ? file_get_contents($absolute) : false;

$result = (new CoverageCheck(CoverageCheck::defaults()))->evaluate(
    $clover === false ? null : $clover,
    CoverageCheck::srcHasPhpFiles($root.'/src'),
    $root
);

foreach ($result->lines() as $line) {
    echo $line.PHP_EOL;
}

exit($result->passed() ? 0 : 1);
