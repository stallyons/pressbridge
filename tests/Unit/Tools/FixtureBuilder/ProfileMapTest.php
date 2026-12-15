<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\ProfileMap;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

/**
 * Harness test: fixture profiles (named builds on top of a WordPress branch).
 */
class ProfileMapTest extends TestCase
{
    private static function buildDir(): string
    {
        return dirname(__DIR__, 4).'/tests/fixtures/build';
    }

    private function versions(): VersionMap
    {
        return VersionMap::fromJson((string) file_get_contents(self::buildDir().'/versions.json'));
    }

    private function map(): ProfileMap
    {
        return ProfileMap::fromJson((string) file_get_contents(self::buildDir().'/profiles.json'), $this->versions());
    }

    public function test_loads_the_real_file(): void
    {
        $map = $this->map();

        $this->assertContains('multisite', $map->labels());
        $this->assertTrue($map->has('multisite'));
        $this->assertSame([
            'label' => 'multisite',
            'branch' => '7.1',
            'db' => 'mysql:5.7',
            'plugins' => [],
            'multisite' => true,
            'seed' => ['profiles/multisite.php'],
            'options' => [],
        ], $map->get('multisite'));
    }

    public function test_every_seed_script_exists(): void
    {
        $map = $this->map();

        foreach ($map->labels() as $label) {
            foreach ($map->get($label)['seed'] as $script) {
                $this->assertFileExists(self::buildDir().'/'.$script, $label);
            }
        }
    }

    public function test_unknown_profile_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown fixture profile "nope"');

        $this->map()->get('nope');
    }

    public function test_has_is_false_for_unknown_and_for_branches(): void
    {
        $this->assertFalse($this->map()->has('nope'));
        $this->assertFalse($this->map()->has('7.1'));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function labelCases(): array
    {
        return [
            'plain' => ['multisite', true],
            'dashed' => ['woo-hpos-sync', true],
            'digits' => ['acf2', true],
            'branch-like' => ['7.1', false],
            'uppercase' => ['Woo', false],
            'leading dash' => ['-woo', false],
            'underscore' => ['woo_hpos', false],
            'empty' => ['', false],
            'slash' => ['a/b', false],
        ];
    }

    /**
     * @dataProvider labelCases
     */
    #[DataProvider('labelCases')]
    public function test_label_validation(string $label, bool $valid): void
    {
        $json = (string) json_encode(['profiles' => [['label' => $label, 'branch' => '7.1', 'db' => 'mysql:5.7']]]);

        if (! $valid) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('Invalid profile label');
        }

        $map = ProfileMap::fromJson($json);

        $this->assertSame([$label], $map->labels());
    }

    public function test_label_equal_to_a_branch_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('collides with a WordPress branch');

        ProfileMap::fromJson(
            '{"profiles": [{"label": "71", "branch": "7.1"}]}',
            VersionMap::fromJson('{"versions": [{"branch": "71", "wordpress": "7.1.5", "php": "8.4", "wp_cli": "3.0.1", "db": "mysql:5.7"}, {"branch": "7.1", "wordpress": "7.1.5", "php": "8.4", "wp_cli": "3.0.1", "db": "mysql:5.7"}]}')
        );
    }

    public function test_profile_branch_exists_in_version_map(): void
    {
        $map = $this->map();
        $branches = $this->versions()->branches();

        foreach ($map->labels() as $label) {
            $this->assertContains($map->get($label)['branch'], $branches, $label);
        }
    }

    public function test_unknown_branch_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown WordPress branch "9.9"');

        ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "9.9"}]}', $this->versions());
    }

    public function test_labels_do_not_collide_with_branches(): void
    {
        $this->assertSame([], array_intersect($this->map()->labels(), $this->versions()->branches()));
    }

    public function test_duplicate_label_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate profile label "x"');

        ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7"}, {"label": "x", "branch": "7.1", "db": "mysql:5.7"}]}');
    }

    public function test_db_defaults_to_the_branch_db(): void
    {
        $map = ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "7.1"}]}', $this->versions());

        $this->assertSame($this->versions()->get('7.1')['db'], $map->get('x')['db']);
    }

    public function test_profile_db_overrides_the_branch_db(): void
    {
        $map = ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:8.4"}]}', $this->versions());

        $this->assertSame('mysql:8.4', $map->get('x')['db']);
    }

    public function test_missing_db_without_version_map_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"db"');

        ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "7.1"}]}');
    }

    public function test_defaults_for_optional_keys(): void
    {
        $profile = ProfileMap::fromJson('{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7"}]}')->get('x');

        $this->assertSame([], $profile['plugins']);
        $this->assertFalse($profile['multisite']);
        $this->assertSame([], $profile['seed']);
        $this->assertSame([], $profile['options']);
    }

    public function test_plugins_and_options_are_kept(): void
    {
        $profile = ProfileMap::fromJson((string) json_encode(['profiles' => [[
            'label' => 'woo',
            'branch' => '7.1',
            'db' => 'mysql:5.7',
            'plugins' => [['slug' => 'woocommerce', 'version' => '10.3.4']],
            'seed' => ['profiles/woocommerce.php'],
            'options' => ['some_option' => 'yes', 'list_option' => ['a' => 1]],
        ]]]))->get('woo');

        $this->assertSame([['slug' => 'woocommerce', 'version' => '10.3.4']], $profile['plugins']);
        $this->assertSame(['profiles/woocommerce.php'], $profile['seed']);
        $this->assertSame(['some_option' => 'yes', 'list_option' => ['a' => 1]], $profile['options']);
    }

    /**
     * @param  array<string, mixed>  $plugin
     */
    private static function pluginJson(array $plugin): string
    {
        return (string) json_encode(['profiles' => [['label' => 'x', 'branch' => '7.1', 'db' => 'mysql:5.7', 'plugins' => [$plugin]]]]);
    }

    /**
     * @return array{slug:string,version:string,source?:'local',path_env?:string}
     */
    private static function localPlugin(): array
    {
        $plugins = ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'source' => 'local', 'path_env' => 'PRESSBRIDGE_ACF_PRO_DIR']))->get('x')['plugins'];

        return $plugins[0];
    }

    public function test_local_plugin_needs_path_env(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('path_env');

        ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'source' => 'local']));
    }

    public function test_path_env_without_local_source_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('plugins[0]');

        ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'path_env' => 'PRESSBRIDGE_ACF_PRO_DIR']));
    }

    public function test_source_must_be_local(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('plugins[0]');

        ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'source' => 'remote', 'path_env' => 'PRESSBRIDGE_ACF_PRO_DIR']));
    }

    public function test_unknown_plugin_key_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('plugins[0]');

        ProfileMap::fromJson(self::pluginJson(['slug' => 'woocommerce', 'version' => '1.0', 'path' => '/tmp']));
    }

    public function test_local_plugin_is_kept(): void
    {
        $this->assertSame([
            'slug' => 'advanced-custom-fields-pro',
            'version' => '6.8.13',
            'source' => 'local',
            'path_env' => 'PRESSBRIDGE_ACF_PRO_DIR',
        ], self::localPlugin());
    }

    public function test_path_env_must_be_an_env_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('path_env');

        ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'source' => 'local', 'path_env' => 'a b']));
    }

    public function test_local_plugin_dir(): void
    {
        $plugin = self::localPlugin();
        $missing = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pressbridge-no-such-dir-'.bin2hex(random_bytes(4));

        $this->assertSame(sys_get_temp_dir(), ProfileMap::localPluginDir($plugin, ['PRESSBRIDGE_ACF_PRO_DIR' => sys_get_temp_dir()]));
        $this->assertNull(ProfileMap::localPluginDir($plugin, ['PRESSBRIDGE_ACF_PRO_DIR' => false]));
        $this->assertNull(ProfileMap::localPluginDir($plugin, []));
        $this->assertNull(ProfileMap::localPluginDir($plugin, ['PRESSBRIDGE_ACF_PRO_DIR' => '']));
        $this->assertNull(ProfileMap::localPluginDir($plugin, ['PRESSBRIDGE_ACF_PRO_DIR' => $missing]));
        $this->assertNull(ProfileMap::localPluginDir(['slug' => 'woocommerce', 'version' => '11.3.1'], ['PRESSBRIDGE_ACF_PRO_DIR' => sys_get_temp_dir()]));
    }

    public function test_profile_availability(): void
    {
        $org = ProfileMap::fromJson(self::pluginJson(['slug' => 'woocommerce', 'version' => '11.3.1']))->get('x');
        $local = ProfileMap::fromJson(self::pluginJson(['slug' => 'advanced-custom-fields-pro', 'version' => '6.8.13', 'source' => 'local', 'path_env' => 'PRESSBRIDGE_ACF_PRO_DIR']))->get('x');

        $this->assertTrue(ProfileMap::isAvailable($org, []));
        $this->assertFalse(ProfileMap::isAvailable($local, []));
        $this->assertTrue(ProfileMap::isAvailable($local, ['PRESSBRIDGE_ACF_PRO_DIR' => sys_get_temp_dir()]));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badProfiles(): array
    {
        return [
            'not json' => ['nope', '"profiles" list'],
            'no profiles key' => ['{"x": []}', '"profiles" list'],
            'profile not an object' => ['{"profiles": ["x"]}', 'must be an object'],
            'missing branch' => ['{"profiles": [{"label": "x", "db": "mysql:5.7"}]}', 'missing "branch"'],
            'plugin without version' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "plugins": [{"slug": "woocommerce"}]}]}', 'plugins[0]'],
            'plugin with a bad slug' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "plugins": [{"slug": "../x", "version": "1.0"}]}]}', 'plugins[0]'],
            'plugin with a loose version' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "plugins": [{"slug": "woocommerce", "version": "latest"}]}]}', 'plugins[0]'],
            'multisite not a bool' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "multisite": "yes"}]}', '"multisite"'],
            'seed outside profiles' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "seed": ["../seed.php"]}]}', 'seed[0]'],
            'options a list' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "options": ["a"]}]}', '"options"'],
            'unknown key' => ['{"profiles": [{"label": "x", "branch": "7.1", "db": "mysql:5.7", "plugin": []}]}', 'unknown key "plugin"'],
        ];
    }

    /**
     * @dataProvider badProfiles
     */
    #[DataProvider('badProfiles')]
    public function test_invalid_profiles_throw(string $json, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ProfileMap::fromJson($json);
    }
}
