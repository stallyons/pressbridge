<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Field definitions from PHP-registered groups and local JSON folders, and
 * from acf-field posts in SQLite. The acf and acf-pro fixtures cover the
 * database source against real data.
 */
class FieldDefinitionsTest extends TestCase
{
    /** @var list<string> */
    private array $dirs = [];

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
        Database::reset();

        foreach ($this->dirs as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }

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
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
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
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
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

    /**
     * Switches the database source on, backed by an empty SQLite site, and
     * inserts acf-field-group / acf-field posts. Each row: [ID, post_type,
     * post_parent, post_name, post_excerpt, post_content array].
     *
     * @param  list<array{0:int,1:string,2:int,3:string,4:string,5:array<string,mixed>}>  $rows
     */
    private function database(array $rows): FieldDefinitions
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection = $capsule->getConnection('wordpress');
        WordPressSchema::create($connection->getPdo(), 'wp_');
        FieldDefinitions::ignoreDatabaseFor(null);

        foreach ($rows as $order => [$id, $type, $parent, $name, $excerpt, $content]) {
            $connection->table('posts')->insert([
                'ID' => $id,
                'post_type' => $type,
                'post_parent' => $parent,
                'post_name' => $name,
                'post_excerpt' => $excerpt,
                'post_title' => ucfirst($excerpt),
                'post_content' => serialize($content),
                'menu_order' => $order,
            ]);
        }

        return $this->definitions();
    }

    /**
     * A temporary folder with JSON files, removed in tearDown().
     *
     * @param  array<string, array<string, mixed>>  $files  file name => group
     */
    private function jsonFolder(array $files): string
    {
        $dir = sys_get_temp_dir().'/pressbridge-acf-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $this->dirs[] = $dir;

        foreach ($files as $file => $group) {
            file_put_contents($dir.'/'.$file, (string) json_encode($group));
        }

        return $dir;
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_flexible_children_are_grouped_by_parent_layout(): void
    {
        $definitions = $this->database([
            [1, 'acf-field-group', 0, 'group_flex', 'Flex', []],
            [2, 'acf-field', 1, 'field_f', 'f', ['type' => 'flexible_content', 'layouts' => [
                'layout_h' => ['key' => 'layout_h', 'name' => 'hero', 'label' => 'Hero', 'display' => 'block'],
                'layout_l' => ['key' => 'layout_l', 'name' => 'list', 'label' => 'List'],
            ]]],
            [3, 'acf-field', 2, 'field_h1', 'h1', ['type' => 'text', 'parent_layout' => 'layout_h']],
            [4, 'acf-field', 2, 'field_l1', 'l1', ['type' => 'text', 'parent_layout' => 'layout_l']],
            [5, 'acf-field', 2, 'field_x', 'x', ['type' => 'text', 'parent_layout' => 'layout_gone']],
        ]);

        $flexible = $definitions->find('field_f');
        $this->assertNotNull($flexible);
        $this->assertSame(['layout_h', 'layout_l'], array_keys($flexible['layouts']));
        $this->assertSame(
            ['key' => 'layout_h', 'name' => 'hero', 'label' => 'Hero'],
            array_intersect_key($flexible['layouts']['layout_h'], ['key' => 1, 'name' => 1, 'label' => 1])
        );
        $this->assertSame('field_h1', $flexible['layouts']['layout_h']['sub_fields'][0]['key']);
        $this->assertSame(['field_h1'], array_column($flexible['layouts']['layout_h']['sub_fields'], 'key'));
        $this->assertSame(['field_l1'], array_column($flexible['layouts']['layout_l']['sub_fields'], 'key'));
        $this->assertSame('field_f', $flexible['layouts']['layout_l']['sub_fields'][0]['parent_key']);
        $this->assertSame('layout_l', $flexible['layouts']['layout_l']['sub_fields'][0]['parent_layout']);
        $this->assertArrayNotHasKey('sub_fields', $flexible);
        $this->assertNull($definitions->find('field_x'));
        $this->assertSame('layout_h', $definitions->find('field_h1')['parent_layout'] ?? null);
        $this->assertSame('field_f', $definitions->find('field_h1')['parent_key'] ?? null);
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_json_layout_sub_fields_are_indexed(): void
    {
        Acf::useJsonPaths([$this->jsonFolder(['group_flex.json' => ['key' => 'group_flex', 'fields' => [
            ['key' => 'field_f', 'name' => 'f', 'type' => 'flexible_content', 'layouts' => [
                'layout_h' => ['key' => 'layout_h', 'name' => 'hero', 'label' => 'Hero', 'sub_fields' => [
                    ['key' => 'field_h1', 'name' => 'h1', 'type' => 'text'],
                ]],
            ]],
        ]]])]);
        Acf::registerFieldGroup(['key' => 'group_php', 'fields' => [
            ['key' => 'field_p', 'name' => 'p', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_p', 'name' => 'plain', 'sub_fields' => [['key' => 'field_p1', 'name' => 'p1', 'type' => 'number']]],
            ]],
        ]]);

        $definitions = $this->definitions();

        $this->assertSame('field_f', $definitions->find('field_h1')['parent_key'] ?? null);
        $this->assertSame('layout_h', $definitions->find('field_h1')['parent_layout'] ?? null);
        $this->assertSame('hero', $definitions->find('field_f')['layouts']['layout_h']['name'] ?? null);
        $this->assertSame('field_h1', $definitions->find('field_f')['layouts']['layout_h']['sub_fields'][0]['key'] ?? null);

        // A layout list (PHP) is keyed by the layout keys too.
        $this->assertSame(['layout_p'], array_keys($definitions->find('field_p')['layouts'] ?? []));
        $this->assertSame('', $definitions->find('field_p')['layouts']['layout_p']['label'] ?? null);
        $this->assertSame('layout_p', $definitions->find('field_p1')['parent_layout'] ?? null);
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_repeater_always_has_sub_fields(): void
    {
        Acf::registerFieldGroup(['key' => 'group_r', 'fields' => [['key' => 'field_rp', 'name' => 'rp', 'type' => 'repeater']]]);

        $definitions = $this->database([
            [1, 'acf-field-group', 0, 'group_r', 'R', []],
            [2, 'acf-field', 1, 'field_r', 'r', ['type' => 'repeater']],
        ]);

        $this->assertSame([], $definitions->find('field_r')['sub_fields'] ?? null);
        $this->assertSame([], $definitions->find('field_rp')['sub_fields'] ?? null);
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_clone_copies_in_json_do_not_shadow_the_source(): void
    {
        Acf::useJsonPaths([$this->jsonFolder([
            'a.json' => ['key' => 'group_a', 'fields' => [
                ['key' => 'field_card', 'name' => 'card', 'type' => 'clone', 'clone' => ['group_b'], 'display' => 'group', 'prefix_name' => 1, 'sub_fields' => [
                    ['key' => 'field_c_text', 'name' => 'pbp_card_c_text', 'type' => 'text'],
                ]],
            ]],
            'b.json' => ['key' => 'group_b', 'fields' => [
                ['key' => 'field_c_text', 'name' => 'c_text', 'type' => 'text'],
            ]],
        ])]);

        $definitions = $this->definitions();

        $this->assertSame('c_text', $definitions->find('field_c_text')['name'] ?? null);
        $this->assertSame(['pbp_card_c_text'], array_column($definitions->find('field_card')['sub_fields'] ?? [], 'name'));
        $this->assertSame(2, $definitions->count());
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_composite_clone_key_resolves(): void
    {
        Acf::registerFieldGroup(['key' => 'group_src', 'fields' => [
            ['key' => 'field_c_text', 'name' => 'c_text', 'type' => 'text'],
        ]]);
        Acf::registerFieldGroup(['key' => 'group_main', 'fields' => [
            ['key' => 'field_top', 'name' => 'top', 'type' => 'clone', 'clone' => ['group_src']],
            ['key' => 'field_rows', 'name' => 'rows', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_rows_rc', 'name' => 'rc', 'type' => 'clone', 'clone' => ['group_src'], 'display' => 'seamless', 'prefix_name' => '0'],
            ]],
        ]]);

        $definitions = $this->definitions();

        $composite = $definitions->find('field_rows_rc_field_c_text');
        $this->assertNotNull($composite);
        $this->assertSame('text', $composite['type']);
        $this->assertSame('c_text', $composite['name']);
        $this->assertSame('field_rows_rc_field_c_text', $composite['key']);
        $this->assertSame('field_rows', $composite['parent_key']);
        $this->assertSame($composite, $definitions->find('field_rows_rc_field_c_text'));

        // A top-level clone has no parent, so neither has its composite.
        $this->assertArrayNotHasKey('parent_key', $definitions->find('field_top_field_c_text') ?? ['parent_key' => 'missing']);

        $this->assertNull($definitions->find('field_nope_field_c_text'));
        $this->assertNull($definitions->find('field_rows_rc_field_nope'));
        $this->assertNull($definitions->find('field_c_text_field_c_text'), 'the left part must be a clone');

        // Clone settings are normalised.
        $this->assertSame(['group_src'], $definitions->find('field_rows_rc')['clone'] ?? null);
        $this->assertSame('seamless', $definitions->find('field_rows_rc')['display'] ?? null);
        $this->assertSame(0, $definitions->find('field_rows_rc')['prefix_name'] ?? null);
        $this->assertSame('seamless', $definitions->find('field_top')['display'] ?? null);
        $this->assertSame(0, $definitions->find('field_top')['prefix_name'] ?? null);
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_clone_fields_expand_groups_and_fields(): void
    {
        $definitions = $this->database([
            [1, 'acf-field-group', 0, 'group_src', 'Src', []],
            [2, 'acf-field', 1, 'field_c_text', 'c_text', ['type' => 'text']],
            [3, 'acf-field', 1, 'field_c_num', 'c_num', ['type' => 'number']],
            [4, 'acf-field-group', 0, 'group_other', 'Other', []],
            [5, 'acf-field', 4, 'field_extra', 'extra', ['type' => 'email']],
            [6, 'acf-field', 4, 'field_card', 'card', ['type' => 'clone', 'clone' => ['group_src'], 'display' => 'group', 'prefix_name' => 1]],
            [7, 'acf-field-group', 0, 'group_empty', 'Empty', []],
        ]);

        $this->assertSame(
            ['field_c_text', 'field_c_num', 'field_extra'],
            array_column($definitions->cloneFields(['clone' => ['group_src', 'field_extra']]), 'key')
        );
        $this->assertSame(
            ['field_c_text', 'field_c_num'],
            array_column($definitions->cloneFields($definitions->find('field_card') ?? []), 'key')
        );
        $this->assertSame([], $definitions->cloneFields(['clone' => ['group_nope', 'field_nope', 7]]));
        $this->assertSame([], $definitions->cloneFields([]));

        $this->assertSame(['field_extra', 'field_card'], array_column($definitions->groupFields('group_other'), 'key'));
        $this->assertSame([], $definitions->groupFields('group_empty'));
        $this->assertSame([], $definitions->groupFields('group_nope'));
        $this->assertNull($definitions->find('group_src'));
        $this->assertSame('group', $definitions->find('field_card')['display'] ?? null);
        $this->assertSame(1, $definitions->find('field_card')['prefix_name'] ?? null);
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_group_fields_come_from_json_and_php(): void
    {
        Acf::useJsonPaths([$this->jsonFolder(['j.json' => ['key' => 'group_j', 'fields' => [
            ['key' => 'field_j1', 'name' => 'j1', 'type' => 'text'],
            ['key' => 'field_j2', 'name' => 'j2', 'type' => 'text'],
        ]]])]);
        Acf::registerFieldGroup(['key' => 'group_p', 'fields' => [['key' => 'field_p1', 'name' => 'p1', 'type' => 'text']]]);

        $definitions = $this->definitions();

        $this->assertSame(['field_j1', 'field_j2'], array_column($definitions->groupFields('group_j'), 'key'));
        $this->assertSame(['field_p1'], array_column($definitions->groupFields('group_p'), 'key'));
        $this->assertSame(['field_j1', 'field_j2', 'field_p1'], array_column(
            $definitions->cloneFields(['clone' => ['group_j', 'group_p']]),
            'key'
        ));
        $this->assertNull($definitions->find('group_j'));
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_clone_cycle_and_depth_are_bounded(): void
    {
        Acf::registerFieldGroup(['key' => 'group_loop', 'fields' => [
            ['key' => 'field_a', 'name' => 'a', 'type' => 'text'],
            ['key' => 'field_self', 'name' => 'self', 'type' => 'clone', 'clone' => ['group_loop']],
        ]]);
        Acf::registerFieldGroup(['key' => 'group_ab', 'fields' => [
            ['key' => 'field_ca', 'name' => 'ca', 'type' => 'clone', 'clone' => ['field_cb']],
            ['key' => 'field_cb', 'name' => 'cb', 'type' => 'clone', 'clone' => ['field_ca', 'field_a']],
        ]]);

        $chain = [];

        for ($i = 0; $i < 30; $i++) {
            $chain[] = ['key' => "field_d{$i}", 'name' => "d{$i}", 'type' => 'clone', 'clone' => ['field_d'.($i + 1)]];
        }

        $chain[] = ['key' => 'field_d30', 'name' => 'd30', 'type' => 'text'];
        Acf::registerFieldGroup(['key' => 'group_chain', 'fields' => $chain]);

        $definitions = $this->definitions();

        $this->assertSame(['field_a'], array_column($definitions->cloneFields($definitions->find('field_self') ?? []), 'key'));

        // ca -> cb (returned unexpanded); expanding cb drops ca (back to the
        // start) and keeps a.
        $expanded = $definitions->cloneFields($definitions->find('field_ca') ?? []);
        $this->assertSame(['field_cb'], array_column($expanded, 'key'));
        $this->assertArrayNotHasKey('sub_fields', $expanded[0]);
        $this->assertSame(['field_a'], array_column($definitions->cloneFields($expanded[0]), 'key'));

        // A chain of 30 clones, expanded one level per call, stops at 16
        // levels: the 16th list is empty.
        $level = $definitions->cloneFields($definitions->find('field_d0') ?? []);

        for ($depth = 1; $depth < 16; $depth++) {
            $this->assertSame(['field_d'.$depth], array_column($level, 'key'), "level {$depth}");
            $level = $definitions->cloneFields($level[0]);
        }

        $this->assertSame([], $level);
    }

    /**
     * A group of ten clones of itself (and an A -> B -> A pair): each call
     * expands one level, so the work stays linear in the group's size.
     *
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_self_cloning_groups_expand_in_bounded_time(): void
    {
        $fields = [['key' => 'field_t', 'name' => 't', 'type' => 'text']];

        for ($i = 0; $i < 10; $i++) {
            $fields[] = ['key' => "field_s{$i}", 'name' => "s{$i}", 'type' => 'clone', 'clone' => ['group_g']];
        }

        Acf::registerFieldGroup(['key' => 'group_g', 'fields' => $fields]);
        Acf::registerFieldGroup(['key' => 'group_ab', 'fields' => [
            ['key' => 'field_ca', 'name' => 'ca', 'type' => 'clone', 'clone' => ['field_cb']],
            ['key' => 'field_cb', 'name' => 'cb', 'type' => 'clone', 'clone' => ['field_ca', 'field_t']],
        ]]);
        $definitions = $this->definitions();

        $started = microtime(true);
        $top = $definitions->cloneFields(['clone' => ['group_g']]);
        $this->assertCount(11, $top);

        // Walk every branch three levels down, one level per call. Each call
        // returns at most the group's 11 fields.
        $nodes = 0;
        $walk = function (array $list, int $depth) use (&$walk, &$nodes, $definitions): void {
            foreach ($list as $definition) {
                $nodes++;

                if ($definition['type'] === 'clone' && $depth < 2) {
                    $walk($definitions->cloneFields($definition), $depth + 1);
                }
            }
        };
        $walk($top, 0);

        // Top: t + ten clones. s_i -> t + the nine others; each of those
        // -> t + the eight not on its chain.
        $this->assertSame(11 + 10 * 10 + 90 * 9, $nodes);

        $this->assertSame(['field_t', 'field_s1', 'field_s2'], array_slice(array_column($definitions->cloneFields($top[1]), 'key'), 0, 3));
        $this->assertCount(10, $definitions->cloneFields($top[1]), 'field_s0 drops itself');

        $ab = $definitions->cloneFields($definitions->find('field_ca') ?? []);
        $this->assertSame(['field_t'], array_column($definitions->cloneFields($ab[0]), 'key'));
        // The node count above is the real bound. The time limit, ten times
        // what a slow coverage run needs, only catches a runaway expansion.
        $this->assertLessThan(5.0, microtime(true) - $started);
    }

    /**
     * The definition shape since 2.1, which registered casters and
     * definition() callers see: a flexible field's sub-fields sit in its
     * layouts (keyed by layout key, none at the top level) and are indexed
     * with their parent_layout; a repeater always has sub_fields; a clone's
     * settings are normalised.
     *
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_definition_shape_since_2_1(): void
    {
        Acf::registerFieldGroup(['key' => 'group_shape', 'fields' => [
            ['key' => 'field_fx', 'name' => 'fx', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_text', 'name' => 'text', 'label' => 'Text', 'sub_fields' => [
                    ['key' => 'field_fx_body', 'name' => 'body', 'type' => 'text'],
                ]],
            ]],
            ['key' => 'field_rp', 'name' => 'rp', 'type' => 'repeater'],
            ['key' => 'field_cl', 'name' => 'cl', 'type' => 'clone', 'clone' => ['field_rp'], 'prefix_name' => '1'],
        ]]);
        $definitions = $this->definitions();

        $this->assertSame([
            'key' => 'field_fx',
            'name' => 'fx',
            'type' => 'flexible_content',
            'layouts' => [
                'layout_text' => [
                    'key' => 'layout_text',
                    'name' => 'text',
                    'label' => 'Text',
                    'sub_fields' => [
                        ['key' => 'field_fx_body', 'name' => 'body', 'type' => 'text', 'parent_key' => 'field_fx', 'parent_layout' => 'layout_text'],
                    ],
                ],
            ],
        ], $definitions->find('field_fx'));
        $this->assertSame(
            ['key' => 'field_fx_body', 'name' => 'body', 'type' => 'text', 'parent_key' => 'field_fx', 'parent_layout' => 'layout_text'],
            $definitions->find('field_fx_body')
        );
        $this->assertSame(['key' => 'field_rp', 'name' => 'rp', 'type' => 'repeater', 'sub_fields' => []], $definitions->find('field_rp'));
        $this->assertSame(
            ['key' => 'field_cl', 'name' => 'cl', 'type' => 'clone', 'clone' => ['field_rp'], 'prefix_name' => 1, 'display' => 'seamless'],
            $definitions->find('field_cl')
        );
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_nested_clone_is_returned_unexpanded_with_its_chain(): void
    {
        Acf::registerFieldGroup(['key' => 'group_src', 'fields' => [
            ['key' => 'field_c_text', 'name' => 'c_text', 'type' => 'text'],
            ['key' => 'field_inner', 'name' => 'inner', 'type' => 'clone', 'clone' => ['field_leaf'], 'display' => 'group'],
        ]]);
        Acf::registerFieldGroup(['key' => 'group_leaf', 'fields' => [
            ['key' => 'field_leaf', 'name' => 'leaf', 'type' => 'number'],
            ['key' => 'field_outer', 'name' => 'outer', 'type' => 'clone', 'clone' => ['group_src']],
        ]]);
        $definitions = $this->definitions();

        $fields = $definitions->cloneFields($definitions->find('field_outer') ?? []);

        $this->assertSame(['field_c_text', 'field_inner'], array_column($fields, 'key'));
        $this->assertArrayNotHasKey(FieldDefinitions::CLONE_CHAIN, $fields[0]);
        $this->assertSame(['field_outer'], $fields[1][FieldDefinitions::CLONE_CHAIN]);
        $this->assertArrayNotHasKey('sub_fields', $fields[1]);
        $this->assertSame(['field_leaf'], $fields[1]['clone']);

        $leaf = $definitions->cloneFields($fields[1]);
        $this->assertSame(['field_leaf'], array_column($leaf, 'key'));
        $this->assertSame('leaf', $leaf[0]['name']);

        // A keyless clone counts towards the depth with an empty key.
        $this->assertSame([''], $definitions->cloneFields(['clone' => ['field_inner']])[0][FieldDefinitions::CLONE_CHAIN]);
    }

    /**
     * The internal chain key is only on what cloneFields() returns: never on
     * find() or groupFields() results, even after an expansion, and a stored
     * one (JSON or PHP) is dropped.
     *
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_clone_chain_never_leaks(): void
    {
        Acf::useJsonPaths([$this->jsonFolder(['j.json' => ['key' => 'group_j', 'fields' => [
            ['key' => 'field_j', 'name' => 'j', 'type' => 'clone', 'clone' => ['group_p'], FieldDefinitions::CLONE_CHAIN => ['field_x']],
        ]]])]);
        Acf::registerFieldGroup(['key' => 'group_p', 'fields' => [
            ['key' => 'field_p', 'name' => 'p', 'type' => 'clone', 'clone' => ['group_j'], FieldDefinitions::CLONE_CHAIN => ['field_y']],
            ['key' => 'field_t', 'name' => 't', 'type' => 'text'],
        ]]);
        $definitions = $this->definitions();

        $nested = $definitions->cloneFields($definitions->find('field_j') ?? []);
        $this->assertSame(['field_j'], $nested[0][FieldDefinitions::CLONE_CHAIN]);
        $this->assertSame([], $definitions->cloneFields($nested[0]), 'field_j is on the chain, field_p is the clone itself');

        $readable = [
            $definitions->find('field_j'),
            $definitions->find('field_p'),
            $definitions->find('field_j_field_t'),
            $definitions->groupFields('group_j'),
            $definitions->groupFields('group_p'),
        ];
        $this->assertStringNotContainsString(FieldDefinitions::CLONE_CHAIN, (string) json_encode($readable));
    }

    /**
     * @group TC-131
     */
    #[Group('TC-131')]
    public function test_count_excludes_group_and_composite_keys(): void
    {
        $definitions = $this->database([
            [1, 'acf-field-group', 0, 'group_src', 'Src', []],
            [2, 'acf-field', 1, 'field_c_text', 'c_text', ['type' => 'text']],
            [3, 'acf-field-group', 0, 'group_main', 'Main', []],
            [4, 'acf-field', 3, 'field_rows', 'rows', ['type' => 'repeater']],
            [5, 'acf-field', 4, 'field_rows_rc', 'rc', ['type' => 'clone', 'clone' => ['group_src']]],
        ]);

        $this->assertNotNull($definitions->find('field_rows_rc_field_c_text'));
        $this->assertNull($definitions->find('group_main'));
        $this->assertSame(3, $definitions->count());
    }
}
