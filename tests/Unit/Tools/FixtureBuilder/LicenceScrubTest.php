<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\LicenceScrub;

/**
 * Harness test: the build step that deletes plugin licence options before
 * the dump, and the check that no licence-shaped name reaches dump.sql.
 */
class LicenceScrubTest extends TestCase
{
    public function test_delete_sql_targets_licence_options(): void
    {
        $sql = LicenceScrub::deleteSql('wp_');

        $this->assertStringContainsString('wp_options', $sql);
        $this->assertStringContainsString('acf\_pro\_license%', $sql);
        $this->assertStringContainsString('acf\_site\_health', $sql);
        $this->assertStringStartsWith('DELETE FROM wp_options WHERE ', $sql);
    }

    public function test_delete_sql_uses_the_prefix(): void
    {
        $this->assertStringStartsWith('DELETE FROM xyz_options WHERE ', LicenceScrub::deleteSql('xyz_'));
    }

    public function test_finds_licence_shaped_names_in_a_dump(): void
    {
        $dump = implode("\n", [
            "INSERT INTO `wp_options` VALUES (1,'siteurl','http://pressbridge.test','on'),(5,'acf_pro_license','x','off');",
            "INSERT INTO `wp_usermeta` VALUES (3,1,'license_key','y'),(4,1,'license_key','z');",
        ]);

        $this->assertSame(['acf_pro_license', 'license_key'], LicenceScrub::findInDump($dump));
    }

    public function test_finds_licence_names_case_insensitively_and_with_suffixes(): void
    {
        $dump = "INSERT INTO `wp_postmeta` VALUES (1,2,'ACF_PRO_LICENCE_STATUS','a');";

        $this->assertSame(['ACF_PRO_LICENCE_STATUS'], LicenceScrub::findInDump($dump));
    }

    public function test_clean_dump_has_no_findings(): void
    {
        $this->assertSame([], LicenceScrub::findInDump("INSERT INTO wp_options VALUES (1,'siteurl','http://pressbridge.test','on')"));
    }
}
