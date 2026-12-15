<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Support\Collection;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The flexible content caster: layouts from the stored layout list, typed
 * sub-values, hidden rows, unknown layouts, and the guards against bad
 * stored values. Plus the Layout value's API.
 */
class FlexibleContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_flex', 'fields' => [
            ['key' => 'field_pbp_sections', 'name' => 'pbp_sections', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_hero', 'name' => 'hero', 'label' => 'Hero', 'sub_fields' => [
                    ['key' => 'field_hero_heading', 'name' => 'heading', 'type' => 'text'],
                    ['key' => 'field_hero_count', 'name' => 'count', 'type' => 'number'],
                ]],
                ['key' => 'layout_list', 'name' => 'list', 'label' => 'List', 'sub_fields' => [
                    ['key' => 'field_list_entries', 'name' => 'entries', 'type' => 'repeater', 'sub_fields' => [
                        ['key' => 'field_list_entries_text', 'name' => 'text', 'type' => 'text'],
                    ]],
                ]],
                ['key' => 'layout_typed', 'name' => 'typed', 'label' => 'Typed', 'sub_fields' => [
                    ['key' => 'field_typed_type', 'name' => 'type', 'type' => 'text'],
                    ['key' => 'field_typed_fields', 'name' => 'fields', 'type' => 'text'],
                ]],
                ['key' => 'layout_nested', 'name' => 'nested', 'label' => 'Nested', 'sub_fields' => [
                    ['key' => 'field_nested_inner', 'name' => 'inner', 'type' => 'flexible_content', 'layouts' => [
                        ['key' => 'layout_quote', 'name' => 'quote', 'label' => 'Quote', 'sub_fields' => [
                            ['key' => 'field_quote_q', 'name' => 'q', 'type' => 'text'],
                        ]],
                    ]],
                ]],
            ]],
            ['key' => 'field_x', 'name' => 'x', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_a', 'name' => 'a', 'label' => 'A', 'sub_fields' => [
                    ['key' => 'field_x_a_t', 'name' => 't', 'type' => 'text'],
                ]],
            ]],
        ]]);
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-125
     */
    #[Group('TC-125')]
    public function test_layout_names_and_values(): void
    {
        $sections = self::reader([
            'pbp_sections' => serialize(['hero', 'list']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_heading' => 'PB Welcome', '_pbp_sections_0_heading' => 'field_hero_heading',
            'pbp_sections_0_count' => '3', '_pbp_sections_0_count' => 'field_hero_count',
            'pbp_sections_1_entries' => '2', '_pbp_sections_1_entries' => 'field_list_entries',
            'pbp_sections_1_entries_0_text' => 'PB e0', '_pbp_sections_1_entries_0_text' => 'field_list_entries_text',
            'pbp_sections_1_entries_1_text' => 'PB e1', '_pbp_sections_1_entries_1_text' => 'field_list_entries_text',
        ])->pbp_sections;

        $this->assertInstanceOf(Collection::class, $sections);
        $this->assertCount(2, $sections);
        $this->assertInstanceOf(Layout::class, $sections[0]);
        $this->assertInstanceOf(Row::class, $sections[0]);
        $this->assertSame('hero', $sections[0]->layout());
        $this->assertSame('hero', $sections[0]->getType());
        $this->assertSame(0, $sections[0]->index());
        $this->assertSame('PB Welcome', $sections[0]->heading);
        $this->assertSame(3, $sections[0]['count']);
        $this->assertSame('hero', $sections[0]['acf_fc_layout']);
        $this->assertSame('list', $sections[1]->layout());
        $this->assertInstanceOf(Collection::class, $sections[1]->entries);
        $this->assertSame(['PB e0', 'PB e1'], $sections[1]->entries->pluck('text')->all());
        $this->assertSame(
            ['acf_fc_layout' => 'hero', 'heading' => 'PB Welcome', 'count' => 3],
            $sections[0]->toArray()
        );
        $this->assertSame(
            '[{"acf_fc_layout":"hero","heading":"PB Welcome","count":3},'
            .'{"acf_fc_layout":"list","entries":[{"text":"PB e0"},{"text":"PB e1"}]}]',
            json_encode($sections)
        );
    }

    /**
     * A nested flexible field reads its own layout list and layout meta,
     * named after its full storage name.
     *
     * @group TC-125
     */
    #[Group('TC-125')]
    public function test_nested_flexible_uses_its_storage_name(): void
    {
        $sections = self::reader([
            'pbp_sections' => serialize(['nested']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_inner' => serialize(['quote', 'quote']), '_pbp_sections_0_inner' => 'field_nested_inner',
            '_pbp_sections_0_inner_layout_meta' => serialize(['disabled' => [0]]),
            'pbp_sections_0_inner_0_q' => 'PB Q0', '_pbp_sections_0_inner_0_q' => 'field_quote_q',
            'pbp_sections_0_inner_1_q' => 'PB Q1', '_pbp_sections_0_inner_1_q' => 'field_quote_q',
        ])->pbp_sections;

        $this->assertInstanceOf(Collection::class, $sections);
        $inner = $sections[0]->inner;
        $this->assertInstanceOf(Collection::class, $inner);
        $this->assertSame([1], $inner->keys()->all());
        $this->assertInstanceOf(Layout::class, $inner[1]);
        $this->assertSame('quote', $inner[1]->layout());
        $this->assertSame('PB Q1', $inner[1]->q);
    }

    /**
     * @group TC-126
     */
    #[Group('TC-126')]
    public function test_unknown_layout_keeps_its_row(): void
    {
        $sections = self::reader([
            'pbp_sections' => serialize(['legacy']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_old' => 'PB old', '_pbp_sections_0_old' => 'field_gone',
        ])->pbp_sections;

        $this->assertInstanceOf(Collection::class, $sections);
        $this->assertCount(1, $sections);
        $this->assertInstanceOf(Layout::class, $sections[0]);
        $this->assertSame('legacy', $sections[0]->layout());
        $this->assertSame(['acf_fc_layout' => 'legacy'], $sections[0]->toArray());
        $this->assertNull($sections[0]->old);
    }

    /**
     * @group TC-126
     */
    #[Group('TC-126')]
    public function test_hidden_rows_are_skipped_and_keys_kept(): void
    {
        $rows = self::reader(self::xMeta(['disabled' => [1], 'renamed' => []]))->x;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame([0, 2], $rows->keys()->all());
        $this->assertSame('A0', $rows[0]->t);
        $this->assertSame('A2', $rows[2]->t);
        $this->assertSame(2, $rows[2]->index());
        $this->assertSame(['A0', 'A2'], $rows->values()->pluck('t')->all());
    }

    /**
     * Only integer indexes hide a row: a string, bool, float or null index in
     * the "disabled" list hides nothing.
     *
     * @group TC-126
     */
    #[Group('TC-126')]
    public function test_disabled_needs_int_indexes(): void
    {
        $rows = self::reader(self::xMeta(['disabled' => ['1', true, 1.0, null]]))->x;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame([0, 1, 2], $rows->keys()->all());
    }

    /**
     * Layout meta that isn't an array with a "disabled" list hides nothing
     * and never throws.
     *
     * @group TC-126
     *
     * @dataProvider corruptLayoutMeta
     */
    #[Group('TC-126')]
    #[DataProvider('corruptLayoutMeta')]
    public function test_corrupt_layout_meta_hides_nothing(string $stored): void
    {
        $meta = self::xMeta([]);
        $meta['_x_layout_meta'] = $stored;

        $rows = self::reader($meta)->x;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame([0, 1, 2], $rows->keys()->all());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function corruptLayoutMeta(): array
    {
        return [
            'string' => ['hidden'],
            'object' => ['O:8:"stdClass":1:{s:8:"disabled";a:1:{i:0;i:1;}}'],
            'disabled is a string' => [serialize(['disabled' => '1'])],
            'disabled is an object' => ['a:1:{s:8:"disabled";O:8:"stdClass":0:{}}'],
            'broken serialization' => ['a:1:{s:8:"disabled";a:1:{'],
        ];
    }

    /**
     * Review focus: a layout list that isn't a list of strings (a plain
     * string, nested arrays, an object, a map, broken serialization) reads
     * as an empty Collection, never throws and never builds an object.
     *
     * @group TC-126
     *
     * @dataProvider corruptLayoutLists
     */
    #[Group('TC-126')]
    #[DataProvider('corruptLayoutLists')]
    public function test_corrupt_layout_lists_read_as_empty(string $stored): void
    {
        $acf = self::reader([
            'x' => $stored, '_x' => 'field_x',
            'x_0_t' => 'A0', '_x_0_t' => 'field_x_a_t',
        ]);

        $rows = $acf->x;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertNotInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $rows);
        $this->assertTrue($rows->isEmpty());
        $this->assertTrue($acf->flexible('x')->isEmpty());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function corruptLayoutLists(): array
    {
        return [
            'string' => ['hero'],
            'empty' => [''],
            'count' => ['2'],
            'nested arrays' => [serialize([['x']])],
            'object' => ['O:8:"stdClass":0:{}'],
            'object in the list' => ['a:2:{i:0;s:1:"a";i:1;O:8:"stdClass":0:{}}'],
            'int in the list' => [serialize(['a', 1])],
            'map' => [serialize(['first' => 'a'])],
            'gapped keys' => [serialize([1 => 'a'])],
            'broken serialization' => ['a:1:{i:0;s:1:"a";'],
        ];
    }

    /**
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_type_and_fields_fallback(): void
    {
        $sections = self::reader([
            'pbp_sections' => serialize(['hero', 'typed']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_heading' => 'PB Welcome', '_pbp_sections_0_heading' => 'field_hero_heading',
            'pbp_sections_1_type' => 'PB sub type', '_pbp_sections_1_type' => 'field_typed_type',
            'pbp_sections_1_fields' => 'PB sub fields', '_pbp_sections_1_fields' => 'field_typed_fields',
        ])->pbp_sections;

        $this->assertInstanceOf(Collection::class, $sections);
        $hero = $sections[0];
        $this->assertSame('hero', $hero->type);
        $this->assertTrue(isset($hero->type));
        $this->assertInstanceOf(GroupValue::class, $hero->fields);
        $this->assertSame('PB Welcome', $hero->fields->heading);
        $this->assertSame(['heading' => 'PB Welcome', 'count' => null], $hero->fields->toArray());
        $this->assertNull($hero['type'], 'array access reads sub-fields only');

        $typed = $sections[1];
        $this->assertSame('PB sub type', $typed->type);
        $this->assertSame('PB sub fields', $typed->fields);
        $this->assertSame('typed', $typed->layout());
        $this->assertSame('typed', $typed->getType());
    }

    /**
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_layout_value_api(): void
    {
        $layout = new Layout('hero', ['heading' => 'PB Welcome'], 4);

        $this->assertSame(4, $layout->index());
        $this->assertSame('hero', $layout['acf_fc_layout']);
        $this->assertTrue(isset($layout['acf_fc_layout']));
        $this->assertSame(['acf_fc_layout' => 'hero', 'heading' => 'PB Welcome'], $layout->toArray());
        $this->assertSame('{"acf_fc_layout":"hero","heading":"PB Welcome"}', json_encode($layout));
        $this->assertSame(['heading' => 'PB Welcome'], iterator_to_array($layout));

        $this->expectException(LogicException::class);
        $layout['heading'] = 'changed';
    }

    /**
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_flexible_helper_alias(): void
    {
        $acf = self::reader([
            'pbp_sections' => serialize(['hero']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_heading' => 'PB Welcome', '_pbp_sections_0_heading' => 'field_hero_heading',
        ]);

        $flexible = $acf->flexible('pbp_sections');

        $this->assertInstanceOf(Collection::class, $flexible);
        $this->assertEquals($acf->flexibleContent('pbp_sections'), $flexible);
        $this->assertSame([['acf_fc_layout' => 'hero', 'heading' => 'PB Welcome', 'count' => null]], $flexible->toArray());
    }

    /**
     * Without any definition, the typed helper builds layouts from the
     * layout list, each value keyed by the rest of its name.
     *
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_typed_helper_without_definition(): void
    {
        Acf::forgetFieldGroups();

        $acf = self::reader([
            'pbp_sections' => serialize(['hero', 'list']), '_pbp_sections' => 'field_pbp_sections',
            'pbp_sections_0_heading' => 'PB Welcome', '_pbp_sections_0_heading' => 'field_hero_heading',
            'pbp_sections_1_entries' => '1', '_pbp_sections_1_entries' => 'field_list_entries',
            'pbp_sections_1_entries_0_text' => 'PB e0', '_pbp_sections_1_entries_0_text' => 'field_list_entries_text',
            '_pbp_sections_layout_meta' => serialize(['disabled' => []]),
        ]);

        $sections = $acf->flexible('pbp_sections');

        $this->assertInstanceOf(Collection::class, $sections);
        $this->assertCount(2, $sections);
        $this->assertSame('hero', $sections[0]->layout());
        $this->assertSame('PB Welcome', $sections[0]->heading);
        $this->assertSame('list', $sections[1]->layout());
        $this->assertSame('1', $sections[1]->entries);
        $this->assertSame('PB e0', $sections[1]->entries_0_text);
        $this->assertSame(['hero', 'list'], $acf->pbp_sections, 'without a definition, __get gives the stored list');
    }

    /**
     * Flexible content counts towards the shared container depth limit.
     *
     * @group TC-125
     */
    #[Group('TC-125')]
    public function test_flexible_depth_is_bounded(): void
    {
        $field = ['key' => 'field_f40', 'name' => 'f40', 'type' => 'text'];

        for ($level = 39; $level >= 1; $level--) {
            $field = ['key' => "field_f{$level}", 'name' => "f{$level}", 'type' => 'flexible_content', 'layouts' => [
                ['key' => "layout_f{$level}", 'name' => 'l', 'label' => 'L', 'sub_fields' => [$field]],
            ]];
        }

        Acf::registerFieldGroup(['key' => 'group_deep_flex', 'fields' => [$field]]);

        $meta = ['_f1' => 'field_f1'];
        $path = 'f1';
        $list = serialize(['l']);

        for ($level = 1; $level <= 40; $level++) {
            $meta[$path] = $list;
            $path .= '_0_f'.($level + 1);
        }

        $value = self::reader($meta)->f1;

        for ($level = 1; $level <= 32; $level++) {
            $this->assertInstanceOf(Collection::class, $value, "level {$level}");
            $value = $value[0]->{'f'.($level + 1)};
        }

        $this->assertSame(['l'], $value, 'level 33 is the stored layout list');
    }

    /**
     * @param  array<string, mixed>  $layoutMeta
     * @return array<string, string>
     */
    private static function xMeta(array $layoutMeta): array
    {
        return [
            'x' => serialize(['a', 'a', 'a']), '_x' => 'field_x',
            '_x_layout_meta' => serialize($layoutMeta),
            'x_0_t' => 'A0', '_x_0_t' => 'field_x_a_t',
            'x_1_t' => 'A1', '_x_1_t' => 'field_x_a_t',
            'x_2_t' => 'A2', '_x_2_t' => 'field_x_a_t',
        ];
    }

    /**
     * @param  array<string, string>  $meta
     */
    private static function reader(array $meta): AdvancedCustomFields
    {
        $rows = [];

        foreach ($meta as $key => $value) {
            $rows[] = self::meta($key, $value);
        }

        $post = new Post;
        $post->setRelation('meta', new MetaCollection($rows));

        return new AdvancedCustomFields($post);
    }

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
