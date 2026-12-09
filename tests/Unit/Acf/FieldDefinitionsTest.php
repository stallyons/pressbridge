<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Field definitions from PHP-registered groups and local JSON folders. The
 * database source is switched off here; the acf fixture covers it.
 */
class FieldDefinitionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
    }

    protected function tearDown(): void
    {
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
        $container = Container::getInstance();
        $container->forgetInstance('config');
        unset($container['config']);
        parent::tearDown();
    }

    private function definitions(string $prefix = 'wp_'): FieldDefinitions
    {
        return FieldDefinitions::forModel((new Post)->setTablePrefix($prefix));
    }

    public function test_php_group_fields_are_found_by_key_including_sub_fields(): void
    {
        Acf::registerFieldGroup([
            'key' => 'group_x',
            'title' => 'X',
            'fields' => [
                ['key' => 'field_x_text', 'name' => 'x_text', 'label' => 'X text', 'type' => 'text'],
                [
                    'key' => 'field_x_group',
                    'name' => 'x_group',
                    'type' => 'group',
                    'sub_fields' => [
                        ['key' => 'field_x_sub', 'name' => 'x_sub', 'type' => 'number'],
                    ],
                ],
            ],
        ]);

        $definitions = $this->definitions();

        $this->assertSame('x_sub', $definitions->find('field_x_sub')['name'] ?? null);
        $this->assertSame('number', $definitions->find('field_x_sub')['type'] ?? null);
        $this->assertSame('field_x_group', $definitions->find('field_x_sub')['parent_key'] ?? null);
        $this->assertSame('text', $definitions->find('field_x_text')['type'] ?? null);
        $this->assertArrayNotHasKey('parent_key', $definitions->find('field_x_text') ?? []);

        $group = $definitions->find('field_x_group');
        $this->assertNotNull($group);
        $this->assertSame(['field_x_sub'], array_column($group['sub_fields'], 'key'));
        $this->assertSame('field_x_group', $group['sub_fields'][0]['parent_key']);
        $this->assertSame(3, $definitions->count());
    }

    public function test_json_folder_groups_are_indexed(): void
    {
        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf/json']);

        $definitions = $this->definitions();

        $this->assertSame('text', $definitions->find('field_pb_group_title')['type'] ?? null);
        $this->assertSame('pb_group_title', $definitions->find('field_pb_group_title')['name'] ?? null);
        $this->assertSame('field_pb_group', $definitions->find('field_pb_group_title')['parent_key'] ?? null);
        $this->assertSame('date_picker', $definitions->find('field_pb_date')['type'] ?? null);
        $this->assertSame('pb_user_text', $definitions->find('field_pb_user_text')['name'] ?? null);
        $this->assertArrayNotHasKey('parent_key', $definitions->find('field_pb_group') ?? []);
        $this->assertSame(
            ['field_pb_group_title', 'field_pb_group_count'],
            array_column($definitions->find('field_pb_group')['sub_fields'] ?? [], 'key')
        );
    }

    public function test_missing_folder_is_ignored(): void
    {
        $dir = sys_get_temp_dir().'/pressbridge-acf-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/broken.json', '{not json');
        file_put_contents($dir.'/no-fields.json', '{"key": "group_y"}');
        file_put_contents($dir.'/bad-fields.json', '{"key": "group_z", "fields": ["x", {"name": "no key"}, {"key": "field_z", "sub_fields": "nope"}]}');
        file_put_contents($dir.'/notes.txt', '{"fields": [{"key": "field_txt", "name": "t", "type": "text"}]}');

        try {
            Acf::useJsonPaths([$dir.'/missing', $dir]);

            $definitions = $this->definitions();

            $this->assertNull($definitions->find('field_none'));
            $this->assertNull($definitions->find('field_txt'));
            $this->assertSame(['key' => 'field_z', 'name' => '', 'type' => ''], array_intersect_key(
                $definitions->find('field_z') ?? [],
                ['key' => 1, 'name' => 1, 'type' => 1]
            ));
        } finally {
            foreach ((array) glob($dir.'/*') as $file) {
                unlink((string) $file);
            }
            rmdir($dir);
        }
    }

    /**
     * A file from ACF's Tools export holds a list of field groups, not one
     * group: both shapes are read.
     *
     * @group TC-099
     */
    #[Group('TC-099')]
    public function test_an_export_file_with_a_list_of_groups_is_read(): void
    {
        $dir = sys_get_temp_dir().'/pressbridge-acf-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/acf-export.json', (string) json_encode([
            ['key' => 'group_e1', 'title' => 'E1', 'fields' => [
                ['key' => 'field_e1_text', 'name' => 'e1_text', 'type' => 'text'],
            ]],
            ['key' => 'group_e2', 'title' => 'E2', 'fields' => [
                ['key' => 'field_e2_group', 'name' => 'e2_group', 'type' => 'group', 'sub_fields' => [
                    ['key' => 'field_e2_sub', 'name' => 'e2_sub', 'type' => 'number'],
                ]],
            ]],
            'not a group',
        ]));

        try {
            Acf::useJsonPaths([$dir]);

            $definitions = $this->definitions();

            $this->assertSame('text', $definitions->find('field_e1_text')['type'] ?? null);
            $this->assertSame('group', $definitions->find('field_e2_group')['type'] ?? null);
            $this->assertSame('field_e2_group', $definitions->find('field_e2_sub')['parent_key'] ?? null);
            $this->assertSame(3, $definitions->count());
        } finally {
            foreach ((array) glob($dir.'/*') as $file) {
                unlink((string) $file);
            }
            rmdir($dir);
        }
    }

    public function test_definitions_are_cached_per_connection_and_prefix(): void
    {
        $first = $this->definitions('wp_');
        $second = $this->definitions('wp_2_');

        $this->assertNotSame($first, $second);
        $this->assertSame($first, $this->definitions('wp_'));
        $this->assertSame($second, $this->definitions('wp_2_'));

        Acf::flush();

        $this->assertNotSame($first, $this->definitions('wp_'));
        $this->assertNotSame($second, $this->definitions('wp_2_'));
    }

    /**
     * A worker that flushes the caches keeps the groups a service provider
     * registered at boot.
     *
     * @group TC-100
     */
    #[Group('TC-100')]
    public function test_flush_keeps_php_groups(): void
    {
        Acf::registerFieldGroup(['key' => 'group_f', 'fields' => [['key' => 'field_f', 'name' => 'f', 'type' => 'text']]]);
        $before = $this->definitions();
        $this->assertNotNull($before->find('field_f'));

        Acf::flush();

        $after = $this->definitions();
        $this->assertNotSame($before, $after);
        $this->assertSame('f', $after->find('field_f')['name'] ?? null);
    }

    /**
     * @group TC-100
     */
    #[Group('TC-100')]
    public function test_forget_field_groups_removes_php_groups(): void
    {
        Acf::registerFieldGroup(['key' => 'group_f', 'fields' => [['key' => 'field_f', 'name' => 'f', 'type' => 'text']]]);
        $this->assertNotNull($this->definitions()->find('field_f'));

        Acf::forgetFieldGroups();

        $this->assertSame([], Acf::fieldGroups());
        $this->assertNull($this->definitions()->find('field_f'));

        Acf::registerFieldGroup(['key' => 'group_g', 'fields' => [['key' => 'field_g', 'name' => 'g', 'type' => 'text']]]);
        $this->assertNotNull($this->definitions()->find('field_g'));
        $this->assertNull($this->definitions()->find('field_f'));
    }

    public function test_json_paths_and_enabled_without_laravel_config(): void
    {
        $this->assertSame([], Acf::jsonPaths());
        $this->assertTrue(Acf::enabled());

        Acf::useJsonPaths(['/a', '/b']);

        $this->assertSame(['/a', '/b'], Acf::jsonPaths());
    }

    public function test_laravel_config_wins_for_json_paths_and_enabled(): void
    {
        Acf::useJsonPaths(['/a']);
        Container::getInstance()->instance('config', new Repository([
            'pressbridge' => ['acf' => ['enabled' => false, 'json_paths' => ['/c']]],
        ]));

        $this->assertSame(['/c'], Acf::jsonPaths());
        $this->assertFalse(Acf::enabled());

        // An empty list in config (the default) leaves useJsonPaths() in charge.
        Container::getInstance()->instance('config', new Repository([
            'pressbridge' => ['acf' => ['enabled' => true, 'json_paths' => []]],
        ]));

        $this->assertSame(['/a'], Acf::jsonPaths());
        $this->assertTrue(Acf::enabled());
    }
}
