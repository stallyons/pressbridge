<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\ContainerTypes;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Store\MetaStore;
use Stallyons\PressBridge\Acf\Store\ValueStore;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The clone caster: both display modes, with and without the name prefix,
 * clones spliced into repeater rows, flexible layouts and groups, the two
 * local JSON forms, and the guards against clones that reach themselves.
 */
class CloneTest extends TestCase
{
    /** The stored rows of the acf-pro fixture's "pbp-clone" post. */
    private const META = [
        'c_text' => 'PB seo text', '_c_text' => 'field_pbp_c_text',
        'c_num' => '4', '_c_num' => 'field_pbp_c_num',
        'pbp_seo' => '', '_pbp_seo' => 'field_pbp_seo',
        'pbp_seo_pfx_c_text' => 'PB seo pfx', '_pbp_seo_pfx_c_text' => 'field_pbp_c_text',
        'pbp_seo_pfx' => '', '_pbp_seo_pfx' => 'field_pbp_seo_pfx',
        'pbp_card_c_text' => 'PB card', '_pbp_card_c_text' => 'field_pbp_c_text',
        'pbp_card_c_num' => '5', '_pbp_card_c_num' => 'field_pbp_c_num',
        'pbp_card' => '', '_pbp_card' => 'field_pbp_card',
        'pbp_rows_0_c_text' => 'PB rc0', '_pbp_rows_0_c_text' => 'field_pbp_rows_rc_field_pbp_c_text',
        'pbp_rows_0_c_num' => '1', '_pbp_rows_0_c_num' => 'field_pbp_rows_rc_field_pbp_c_num',
        'pbp_rows_0_gc_c_text' => 'PB gc0', '_pbp_rows_0_gc_c_text' => 'field_pbp_c_text',
        'pbp_rows_0_gc_c_num' => '2', '_pbp_rows_0_gc_c_num' => 'field_pbp_c_num',
        'pbp_rows_0_gc' => '', '_pbp_rows_0_gc' => 'field_pbp_rows_gc',
        'pbp_rows' => '1', '_pbp_rows' => 'field_pbp_rows',
        'pbp_clone_flex_0_c_text' => 'PB lc0', '_pbp_clone_flex_0_c_text' => 'field_pbp_clone_flex_cl_lc_field_pbp_c_text',
        'pbp_clone_flex_0_c_num' => '3', '_pbp_clone_flex_0_c_num' => 'field_pbp_clone_flex_cl_lc_field_pbp_c_num',
        '_pbp_clone_flex_layout_meta' => 'a:2:{s:8:"disabled";a:0:{}s:7:"renamed";a:0:{}}',
        'pbp_clone_flex' => 'a:1:{i:0;s:2:"cl";}', '_pbp_clone_flex' => 'field_pbp_clone_flex',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::useJsonPaths([]);
        Acf::registerFieldGroup(['key' => 'group_pbp_clone_src', 'fields' => [
            ['key' => 'field_pbp_c_text', 'name' => 'c_text', 'type' => 'text'],
            ['key' => 'field_pbp_c_num', 'name' => 'c_num', 'type' => 'number'],
        ]]);
        Acf::registerFieldGroup(['key' => 'group_pbp_clone', 'fields' => [
            self::clone('field_pbp_seo', 'pbp_seo', ['group_pbp_clone_src'], 'seamless', 0),
            self::clone('field_pbp_seo_pfx', 'pbp_seo_pfx', ['field_pbp_c_text'], 'seamless', 1),
            self::clone('field_pbp_card', 'pbp_card', ['group_pbp_clone_src'], 'group', 1),
            ['key' => 'field_pbp_rows', 'name' => 'pbp_rows', 'type' => 'repeater', 'sub_fields' => [
                self::clone('field_pbp_rows_rc', 'rc', ['group_pbp_clone_src'], 'seamless', 0),
                self::clone('field_pbp_rows_gc', 'gc', ['group_pbp_clone_src'], 'group', 1),
            ]],
            ['key' => 'field_pbp_clone_flex', 'name' => 'pbp_clone_flex', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_pbp_clone_flex_cl', 'name' => 'cl', 'label' => 'CL', 'sub_fields' => [
                    self::clone('field_pbp_clone_flex_cl_lc', 'lc', ['group_pbp_clone_src'], 'seamless', 0),
                ]],
            ]],
            ['key' => 'field_pbp_hero', 'name' => 'pbp_hero', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_pbp_hero_title', 'name' => 'title', 'type' => 'text'],
                self::clone('field_pbp_hero_hs', 'hs', ['group_pbp_clone_src'], 'seamless', 0),
                self::clone('field_pbp_hero_hp', 'hp', ['field_pbp_c_num'], 'seamless', 1),
                self::clone('field_pbp_hero_hg', 'hg', ['field_pbp_c_num'], 'group', 0),
            ]],
            self::clone('field_pbp_a', 'pbp_a', ['field_pbp_c_num'], 'seamless', 0),
            self::clone('field_pbp_b', 'pbp_b', ['field_pbp_c_num'], 'group', 0),
        ]]);
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_seamless_without_prefix_reads_bare_names(): void
    {
        $acf = self::reader(self::META);
        $seo = $acf->pbp_seo;

        $this->assertInstanceOf(GroupValue::class, $seo);
        $this->assertSame(['c_text' => 'PB seo text', 'c_num' => 4], $seo->toArray());
        $this->assertSame('PB seo text', $acf->c_text);
        $this->assertSame(4, $acf->c_num);
    }

    /**
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_seamless_with_prefix_reads_prefixed_rows(): void
    {
        $seo = self::reader(self::META)->pbp_seo_pfx;

        $this->assertInstanceOf(GroupValue::class, $seo);
        $this->assertSame('PB seo pfx', $seo->c_text);
        $this->assertSame(['c_text' => 'PB seo pfx'], $seo->toArray());
    }

    /**
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_group_display_with_prefix(): void
    {
        $card = self::reader(self::META)->pbp_card;

        $this->assertInstanceOf(GroupValue::class, $card);
        $this->assertSame(['c_text' => 'PB card', 'c_num' => 5], $card->toArray());
    }

    /**
     * Two clones without a prefix read the same rows: the last save.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_clones_without_prefix_share_rows(): void
    {
        $acf = self::reader(['c_num' => '9', '_c_num' => 'field_pbp_c_num', 'pbp_a' => '', '_pbp_a' => 'field_pbp_a', 'pbp_b' => '', '_pbp_b' => 'field_pbp_b']);

        $this->assertSame(['c_num' => 9], $acf->pbp_a->toArray());
        $this->assertSame(['c_num' => 9], $acf->pbp_b->toArray());
    }

    /**
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_seamless_clone_in_row_is_spliced(): void
    {
        $rows = self::reader(self::META)->pbp_rows;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertInstanceOf(Row::class, $rows[0]);
        $this->assertSame('PB rc0', $rows[0]->c_text);
        $this->assertSame(1, $rows[0]->c_num);
        $this->assertNull($rows[0]->rc);
        $this->assertInstanceOf(GroupValue::class, $rows[0]->gc);
        $this->assertSame('PB gc0', $rows[0]->gc->c_text);
        $this->assertSame(['c_text', 'c_num', 'gc'], array_keys($rows[0]->toArray()));
        $this->assertSame(['c_text' => 'PB gc0', 'c_num' => 2], $rows[0]->gc->toArray());
    }

    /**
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_seamless_clone_in_layout_is_spliced(): void
    {
        $layouts = self::reader(self::META)->pbp_clone_flex;

        $this->assertInstanceOf(Collection::class, $layouts);
        $this->assertInstanceOf(Layout::class, $layouts[0]);
        $this->assertSame(['acf_fc_layout' => 'cl', 'c_text' => 'PB lc0', 'c_num' => 3], $layouts[0]->toArray());
    }

    /**
     * A clone inside a group reads its rows under the group's name: a
     * seamless clone spliced in, without a prefix at `{group}_{source}`
     * keyed by source name, with one at `{group}_{clone}_{source}` keyed
     * `{clone}_{source}`.
     *
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_clones_in_a_group_read_under_the_group(): void
    {
        $hero = self::reader([
            'pbp_hero' => '', '_pbp_hero' => 'field_pbp_hero',
            'pbp_hero_title' => 'PB title', '_pbp_hero_title' => 'field_pbp_hero_title',
            'pbp_hero_c_text' => 'PB hs', '_pbp_hero_c_text' => 'field_pbp_hero_hs_field_pbp_c_text',
            'pbp_hero_c_num' => '6', '_pbp_hero_c_num' => 'field_pbp_hero_hs_field_pbp_c_num',
            'pbp_hero_hp_c_num' => '7', '_pbp_hero_hp_c_num' => 'field_pbp_hero_hp_field_pbp_c_num',
            'pbp_hero_hg' => '', '_pbp_hero_hg' => 'field_pbp_hero_hg',
            'c_num' => '99', '_c_num' => 'field_pbp_c_num',
        ])->pbp_hero;

        $this->assertInstanceOf(GroupValue::class, $hero);
        $this->assertSame('PB title', $hero->title);
        $this->assertSame('PB hs', $hero->c_text);
        $this->assertSame(6, $hero->c_num);
        // A prefixed seamless clone's fields keep the prefix in the group.
        $this->assertSame(7, $hero->hp_c_num);
        $this->assertSame(['title', 'c_text', 'c_num', 'hp_c_num', 'hg'], array_keys($hero->toArray()));
        $this->assertNull($hero->hs);
        $this->assertInstanceOf(GroupValue::class, $hero->hg);
        $this->assertSame(['c_num' => 6], $hero->hg->toArray());
    }

    /**
     * A clone read by its full storage name finds the rows of the
     * container it sits in.
     *
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_clone_read_by_its_storage_name(): void
    {
        $acf = self::reader(self::META + [
            '_pbp_rows_0_rc' => 'field_pbp_rows_rc',
        ]);

        $this->assertSame(['c_text' => 'PB gc0', 'c_num' => 2], $acf->pbp_rows_0_gc->toArray());
        $this->assertSame(['c_text' => 'PB rc0', 'c_num' => 1], $acf->pbp_rows_0_rc->toArray());
        $this->assertSame(['c_text' => 'PB gc0', 'c_num' => 2], $acf->clone('pbp_rows_0_gc')->toArray());
    }

    /**
     * ACF's exported JSON holds the clones expanded: seamless clones are
     * replaced by their fields, group clones hold copies under prefixed
     * names. Read from it, the values are the same.
     *
     * @group TC-130
     */
    #[Group('TC-130')]
    public function test_expanded_json_clone_sub_fields(): void
    {
        $registered = self::reader(self::META);
        $expected = [
            'pbp_card' => $registered->pbp_card->toArray(),
            'pbp_rows' => $registered->pbp_rows[0]->toArray(),
            'pbp_clone_flex' => $registered->pbp_clone_flex[0]->toArray(),
            'pbp_seo' => $registered->pbp_seo->toArray(),
            'pbp_seo_pfx' => $registered->pbp_seo_pfx->toArray(),
        ];
        $expected['pbp_rows']['gc'] = $expected['pbp_rows']['gc']->toArray();

        Acf::forgetFieldGroups();
        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf-pro/json']);
        $json = self::reader(self::META);
        $actual = [
            'pbp_card' => $json->pbp_card->toArray(),
            'pbp_rows' => $json->pbp_rows[0]->toArray(),
            'pbp_clone_flex' => $json->pbp_clone_flex[0]->toArray(),
            'pbp_seo' => $json->pbp_seo instanceof GroupValue ? $json->pbp_seo->toArray() : $json->pbp_seo,
            'pbp_seo_pfx' => $json->pbp_seo_pfx instanceof GroupValue ? $json->pbp_seo_pfx->toArray() : $json->pbp_seo_pfx,
        ];
        $actual['pbp_rows']['gc'] = $actual['pbp_rows']['gc']->toArray();

        $this->assertSame($expected, $actual);
        $this->assertSame(['c_text' => 'PB card', 'c_num' => 5], $actual['pbp_card']);
        $this->assertSame(['c_text' => 'PB seo text', 'c_num' => 4], $actual['pbp_seo']);
        $this->assertSame(['c_text' => 'PB seo pfx'], $actual['pbp_seo_pfx']);
    }

    /**
     * The seamless clones an expanded export replaces by their fields are
     * found again by their key, but are not counted as field keys.
     *
     * @group TC-130
     */
    #[Group('TC-130')]
    public function test_expanded_seamless_clones_are_found_but_not_counted(): void
    {
        Acf::forgetFieldGroups();
        $definitions = FieldDefinitions::forModel(new Post);
        $before = $definitions->count();
        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf-pro/json']);

        $seo = $definitions->find('field_pbp_seo');
        $this->assertIsArray($seo);
        $this->assertSame('clone', $seo['type']);
        $this->assertSame('seamless', $seo['display']);
        $this->assertSame(['c_text', 'c_num'], array_column($seo['sub_fields'], 'name'));
        $this->assertNull($definitions->find('field_pbp_nope'));

        Acf::useJsonPaths([]);
        Acf::registerFieldGroup(['key' => 'group_counted', 'fields' => [
            ['key' => 'field_counted_k_field_counted_t', 'name' => 't', 'type' => 'text', '_clone' => 'field_counted_k'],
        ]]);
        $this->assertSame($before + 1, $definitions->count());
        $this->assertIsArray($definitions->find('field_counted_k'));
    }

    /**
     * A stored definition can't set where a clone's rows are read: the
     * internal path key is dropped from stored definitions.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_stored_definitions_cannot_set_the_internal_path(): void
    {
        Acf::registerFieldGroup(['key' => 'group_forged', 'fields' => [
            self::clone('field_forged', 'forged', ['field_pbp_c_text'], 'group', 0) + [ContainerTypes::PATH => 'other_'],
        ]]);

        $forged = self::reader(['forged' => '', '_forged' => 'field_forged', 'c_text' => 'PB mine', 'other_c_text' => 'PB other'])->forged;

        $this->assertInstanceOf(GroupValue::class, $forged);
        $this->assertSame(['c_text' => 'PB mine'], $forged->toArray());
        $this->assertArrayNotHasKey(ContainerTypes::PATH, (array) FieldDefinitions::forModel(new Post)->find('field_forged'));
    }

    /**
     * A clone holding containers built on read still serializes (for the
     * cache and queued jobs) and dumps as its values only.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_values_serialize_and_dump_without_internals(): void
    {
        Acf::registerFieldGroup(['key' => 'group_ser', 'fields' => [
            ['key' => 'field_ser_hero', 'name' => 'hero', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_ser_t', 'name' => 't', 'type' => 'text'],
            ]],
            self::clone('field_ser_c', 'c', ['field_ser_hero'], 'group', 1),
            ['key' => 'field_ser_flex', 'name' => 'flex', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_ser_a', 'name' => 'a', 'label' => 'A', 'sub_fields' => [
                    self::clone('field_ser_a_c', 'ac', ['field_ser_hero'], 'group', 0),
                ]],
            ]],
        ]]);
        $acf = self::reader([
            'c' => '', '_c' => 'field_ser_c', 'c_hero_t' => 'PB t', '_c_hero_t' => 'field_ser_t',
            'flex' => serialize(['a']), '_flex' => 'field_ser_flex', 'flex_0_hero_t' => 'PB ft',
        ]);

        $c = $acf->c;
        $this->assertInstanceOf(GroupValue::class, $c);
        $copy = unserialize(serialize($c));
        $this->assertInstanceOf(GroupValue::class, $copy);
        $this->assertSame('PB t', $copy->hero->t);
        $this->assertEquals($c->toArray(), $copy->toArray());
        $this->assertSame(json_encode($c), json_encode($copy));

        $layouts = $acf->flex;
        $this->assertInstanceOf(Collection::class, $layouts);
        $layout = unserialize(serialize($layouts[0]));
        $this->assertInstanceOf(Layout::class, $layout);
        $this->assertSame('a', $layout->layout());
        $this->assertSame(0, $layout->index());
        $this->assertSame('PB ft', $layout->ac->hero->t);

        $fresh = self::reader(['c' => '', '_c' => 'field_ser_c', 'c_hero_t' => 'PB t'])->c;
        $dump = print_r($fresh, true);
        $this->assertStringNotContainsString('Deferred', $dump);
        $this->assertStringNotContainsString('_pb_', $dump);
        $this->assertStringNotContainsString('Closure', $dump);
        $this->assertStringContainsString('PB t', $dump);
        $this->assertSame(['hero'], array_keys($fresh->__debugInfo()));
        $this->assertSame(['acf_fc_layout', 'ac'], array_keys($layouts[0]->__debugInfo()));
    }

    /**
     * Encoding the whole value of a clone of ten clones of its own group,
     * in each display mode, does bounded work: past a shared budget of
     * clone expansions, further clones read as empty.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_encoding_self_clones_is_bounded(): void
    {
        foreach ([['group', 1], ['group', 0], ['seamless', 1], ['seamless', 0]] as [$display, $prefix]) {
            Acf::forgetFieldGroups();
            $clones = [];
            $groupClones = [];

            for ($i = 1; $i <= 10; $i++) {
                $clones[] = self::clone("field_self_k{$i}", "k{$i}", ['group_self'], $display, $prefix);
                $groupClones[] = self::clone("field_selfg_k{$i}", "k{$i}", ['group_selfg'], $display, $prefix);
            }

            Acf::registerFieldGroup(['key' => 'group_self', 'fields' => array_merge(
                [['key' => 'field_self_x', 'name' => 'x', 'type' => 'text']],
                $clones
            )]);
            Acf::registerFieldGroup(['key' => 'group_selfg', 'fields' => [
                ['key' => 'field_selfg_g', 'name' => 'g', 'type' => 'group', 'sub_fields' => array_merge(
                    [['key' => 'field_selfg_x', 'name' => 'x', 'type' => 'text']],
                    $groupClones
                )],
            ]]);

            $store = new CountingStore(self::post([
                'x' => 'PB x', '_x' => 'field_self_x',
                'k1' => '', '_k1' => 'field_self_k1',
                'g' => '', '_g' => 'field_selfg_g',
                'g_x' => 'PB gx', '_g_x' => 'field_selfg_x',
            ]));
            $acf = new AdvancedCustomFields($store->post, $store);
            $label = "{$display}, prefix {$prefix}";

            $this->assertNotFalse(json_encode($acf->k1), $label);
            $this->assertLessThan(3000, $store->reads, "{$label}: reads to encode k1");

            $store->reads = 0;
            $this->assertNotFalse(json_encode($acf->g), $label);
            $this->assertLessThan(15000, $store->reads, "{$label}: reads to encode g");

            $store->reads = 0;
            $this->assertNotFalse(json_encode($acf->all()), $label);
            $this->assertLessThan(20000, $store->reads, "{$label}: reads to encode all()");
        }
    }

    /**
     * Expanded sub-fields lose the prefix only when the clone prefixes
     * names: without it, their names are the source names already.
     *
     * @group TC-130
     */
    #[Group('TC-130')]
    public function test_expanded_sub_fields_without_prefix_keep_their_names(): void
    {
        Acf::forgetFieldGroups();
        Acf::registerFieldGroup(['key' => 'group_x', 'fields' => [
            self::clone('field_x', 'x', ['field_y'], 'group', 0) + ['sub_fields' => [
                ['key' => 'field_y', 'name' => 'x_y', 'type' => 'text'],
            ]],
        ]]);

        $x = self::reader(['x' => '', '_x' => 'field_x', 'x_y' => 'PB stored', '_x_y' => 'field_y'])->x;

        $this->assertInstanceOf(GroupValue::class, $x);
        $this->assertSame(['x_y' => 'PB stored'], $x->toArray());
    }

    /**
     * A clone that reaches itself through a group, directly or through
     * another clone, stops there instead of looping.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_clone_cycles_through_containers_stop(): void
    {
        Acf::registerFieldGroup(['key' => 'group_loop', 'fields' => [
            ['key' => 'field_loop_g', 'name' => 'g', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_loop_t', 'name' => 't', 'type' => 'text'],
                self::clone('field_loop_seamless', 's', ['group_loop'], 'seamless', 0),
                self::clone('field_loop_grouped', 'k', ['group_loop'], 'group', 1),
            ]],
        ]]);

        $g = self::reader(['g' => '', '_g' => 'field_loop_g', 'g_t' => 'PB t', '_g_t' => 'field_loop_t', 'g_k_g_t' => 'PB kgt'])->g;

        $this->assertInstanceOf(GroupValue::class, $g);
        $this->assertSame('PB t', $g->t);
        $this->assertSame('PB kgt', $g->k->g->t);
        $this->assertNull($g->k->g->k->g);
        $this->assertNotFalse(json_encode($g));
    }

    /**
     * Reading one value from a group holding ten clones of its own field
     * group (and from a clone of a group of ten clones of itself, in each
     * display mode) expands only what the read reaches.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_self_clones_stay_cheap(): void
    {
        foreach ([['group', 1], ['seamless', 0], ['seamless', 1]] as [$display, $prefix]) {
            Acf::forgetFieldGroups();
            $clones = [];
            $groupClones = [];

            for ($i = 1; $i <= 10; $i++) {
                $clones[] = self::clone("field_self_k{$i}", "k{$i}", ['group_self'], $display, $prefix);
                $groupClones[] = self::clone("field_selfg_k{$i}", "k{$i}", ['group_selfg'], $display, $prefix);
            }

            Acf::registerFieldGroup(['key' => 'group_self', 'fields' => array_merge(
                [['key' => 'field_self_x', 'name' => 'x', 'type' => 'text']],
                $clones
            )]);
            Acf::registerFieldGroup(['key' => 'group_selfg', 'fields' => [
                ['key' => 'field_selfg_g', 'name' => 'g', 'type' => 'group', 'sub_fields' => array_merge(
                    [['key' => 'field_selfg_x', 'name' => 'x', 'type' => 'text']],
                    $groupClones
                )],
            ]]);

            $store = new CountingStore(self::post([
                'x' => 'PB x', '_x' => 'field_self_x',
                'k1' => '', '_k1' => 'field_self_k1',
                'g' => '', '_g' => 'field_selfg_g',
                'g_x' => 'PB gx', '_g_x' => 'field_selfg_x',
            ]));
            $acf = new AdvancedCustomFields($store->post, $store);

            $label = "{$display}, prefix {$prefix}";
            $this->assertSame('PB gx', $acf->g->x, $label);
            $this->assertLessThan(100, $store->reads, "{$label}: reads for g->x");

            $store->reads = 0;
            $k1 = $acf->k1;
            $this->assertInstanceOf(GroupValue::class, $k1, $label);
            $this->assertLessThan(1000, $store->reads, "{$label}: reads for k1");

            if ($display === 'seamless' && $prefix === 0) {
                $this->assertSame('PB x', $k1->x, $label);
            }
        }
    }

    /**
     * The expansion budget never cuts stored data: a repeater of 400 rows,
     * each holding a clone of a clone, reads every row.
     *
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_budget_does_not_cut_long_repeaters(): void
    {
        Acf::registerFieldGroup(['key' => 'group_big', 'fields' => [
            self::clone('field_big_inner', 'ic', ['field_pbp_c_text'], 'group', 1),
            ['key' => 'field_big', 'name' => 'big', 'type' => 'repeater', 'sub_fields' => [
                self::clone('field_big_bc', 'bc', ['field_big_inner'], 'group', 1),
            ]],
        ]]);
        $meta = ['big' => '400', '_big' => 'field_big'];

        for ($i = 0; $i < 400; $i++) {
            $meta["big_{$i}_bc_ic_c_text"] = "PB {$i}";
            $meta["_big_{$i}_bc_ic_c_text"] = 'field_pbp_c_text';
        }

        $rows = self::reader($meta)->big;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(400, $rows);
        $this->assertSame('PB 0', $rows[0]->bc->ic->c_text);
        $this->assertSame('PB 399', $rows[399]->bc->ic->c_text);
    }

    /**
     * @param  list<string>  $clone
     * @return array<string, mixed>
     */
    private static function clone(string $key, string $name, array $clone, string $display, int $prefix): array
    {
        return ['key' => $key, 'name' => $name, 'type' => 'clone', 'clone' => $clone, 'display' => $display, 'prefix_name' => $prefix];
    }

    /**
     * @param  array<string, string>  $meta
     */
    private static function reader(array $meta): AdvancedCustomFields
    {
        return new AdvancedCustomFields(self::post($meta));
    }

    /**
     * @param  array<string, string>  $meta
     */
    private static function post(array $meta): Post
    {
        $rows = [];

        foreach ($meta as $key => $value) {
            $row = new PostMeta;
            $row->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);
            $rows[] = $row;
        }

        $post = new Post;
        $post->setRelation('meta', new MetaCollection($rows));

        return $post;
    }
}

/**
 * A meta store that counts the values read from it.
 */
final class CountingStore implements ValueStore
{
    public int $reads = 0;

    private MetaStore $store;

    public function __construct(public Post $post)
    {
        $this->store = new MetaStore($post);
    }

    public function raw(string $name): mixed
    {
        $this->reads++;

        return $this->store->raw($name);
    }

    public function referenceNames(): iterable
    {
        return $this->store->referenceNames();
    }

    public function size(): int
    {
        return $this->store->size();
    }

    public function knownSize(): int
    {
        return $this->store->knownSize();
    }
}
