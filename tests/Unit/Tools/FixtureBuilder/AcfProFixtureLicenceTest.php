<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\LicenceScrub;

/**
 * The committed acf-pro fixture files hold no licence data. It reads files
 * only, so it runs without a database.
 *
 * @group TC-137
 */
#[Group('TC-137')]
class AcfProFixtureLicenceTest extends TestCase
{
    public function test_committed_outputs_have_no_licence_data(): void
    {
        $base = dirname(__DIR__, 4).'/tests/fixtures/';
        $files = ['wp/acf-pro/dump.sql', 'wp/acf-pro/manifest.json'];

        foreach (['acf-pro/json', 'acf-pro/json-unexpanded'] as $folder) {
            foreach (glob($base.$folder.'/*.json') ?: [] as $file) {
                $files[] = $folder.'/'.basename($file);
            }
        }

        $contents = [];

        foreach ($files as $file) {
            $this->assertFileExists($base.$file);
            $contents[$file] = (string) file_get_contents($base.$file);
        }

        $this->assertSame([], LicenceScrub::findInDump($contents['wp/acf-pro/dump.sql']));
        $this->assertSame([], LicenceScrub::findInOutputs($contents));
        $this->assertGreaterThan(2, count($contents), 'the ACF JSON exports are committed');
    }
}
