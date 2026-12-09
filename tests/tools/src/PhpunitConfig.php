<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

use InvalidArgumentException;

final class PhpunitConfig
{
    public static function forVersion(string $version): string
    {
        if (! preg_match('/^(\d+)\.(\d+)/', $version, $m)) {
            throw new InvalidArgumentException("Unparseable PHPUnit version: {$version}");
        }

        $major = (int) $m[1];
        $minor = (int) $m[2];

        if ($major < 9 || ($major === 9 && $minor < 6)) {
            throw new InvalidArgumentException("PHPUnit {$version} is not supported (9.6 or newer is required).");
        }

        return $major === 9 ? 'phpunit-9.xml.dist' : 'phpunit.xml.dist';
    }
}
