<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

final class PhpunitCommand
{
    /**
     * @param  list<string>  $args
     * @return list<string>
     */
    public static function build(string $phpBinary, string $projectRoot, string $configFile, array $args): array
    {
        $root = rtrim($projectRoot, '/\\');
        $script = implode(DIRECTORY_SEPARATOR, [$root, 'vendor', 'phpunit', 'phpunit', 'phpunit']);

        return array_merge(
            [$phpBinary, $script, '-c', $root.DIRECTORY_SEPARATOR.$configFile],
            $args
        );
    }
}
