<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Composer\InstalledVersions;

/**
 * Harness smoke test: Testbench boots the installed Laravel major.
 */
class TestbenchBootsTest extends TestCase
{
    public function test_application_boots_with_installed_laravel_major(): void
    {
        $installed = (string) InstalledVersions::getVersion('laravel/framework');
        $major = explode('.', $installed)[0];

        $this->assertStringStartsWith($major.'.', app()->version());
    }
}
