<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Store\MetaStore;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Acf\CountingStore;
use Stallyons\PressBridge\Tests\Support\Models\KeyCountingMeta;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The repeater caster: rows from the stored count, typed sub-values,
 * nesting, and the guards against bad stored values.
 */
class RepeaterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_rep', 'fields' => [
            ['key' => 'field_r', 'name' => 'r', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_r_t', 'name' => 't', 'type' => 'text', 'parent_key' => 'field_r'],
            ]],
            self::teamDefinition(),
            ['key' => 'field_big', 'name' => 'big', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_big_a', 'name' => 'a', 'type' => 'text'],
                ['key' => 'field_big_b', 'name' => 'b', 'type' => 'text'],
                ['key' => 'field_big_c', 'name' => 'c', 'type' => 'text'],
                ['key' => 'field_big_d', 'name' => 'd', 'type' => 'text'],
            ]],
            ['key' => 'field_outer', 'name' => 'outer', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_outer_inner', 'name' => 'inner', 'type' => 'repeater', 'sub_fields' => [
                    ['key' => 'field_outer_inner_t', 'name' => 't', 'type' => 'text'],
                ]],
            ]],
        ]]);
    }

    protected function tearDown(): void
    {
        KeyCountingMeta::$keyReads = 0;
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_rows_follow_the_count(): void
    {
        $rows = self::reader([
            'r' => '2', '_r' => 'field_r',
            'r_0_t' => 'A', '_r_0_t' => 'field_r_t',
            'r_1_t' => 'B', '_r_1_t' => 'field_r_t',
            'r_2_t' => 'STALE', '_r_2_t' => 'field_r_t',
        ])->r;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(2, $rows);
        $this->assertSame([0, 1], $rows->keys()->all());
        $this->assertInstanceOf(Row::class, $rows->get(1));
        $this->assertSame(1, $rows->get(1)->index());
        $this->assertSame('A', $rows[0]->t);
        $this->assertSame('B', $rows[1]['t']);
    }

    /**
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_count_beyond_rows_gives_null_rows(): void
    {
        $rows = self::reader([
            'r' => '4', '_r' => 'field_r',
            'r_0_t' => 'A', '_r_0_t' => 'field_r_t',
            'r_1_t' => 'B', '_r_1_t' => 'field_r_t',
        ])->r;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(4, $rows);
        $this->assertNull($rows[3]->t);
        $this->assertSame(['t' => null], $rows[2]->toArray());
    }

    /**
     * A count that isn't a whole number of rows (negative, exponent, float,
     * text, empty, missing) reads as no rows, without an error.
     *
     * @group TC-124
     *
     * @dataProvider badCounts
     */
    #[Group('TC-124')]
    #[DataProvider('badCounts')]
    public function test_negative_and_float_counts_read_as_empty(?string $count): void
    {
        $meta = ['_r' => 'field_r', 'r_0_t' => 'A', '_r_0_t' => 'field_r_t'];

        if ($count !== null) {
            $meta['r'] = $count;
        }

        $rows = self::reader($meta)->r;

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertTrue($rows->isEmpty());
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function badCounts(): array
    {
        return [
            'negative' => ['-3'],
            'exponent' => ['1e9'],
            'float' => ['2.5'],
            'text' => ['abc'],
            'empty' => [''],
            'missing' => [null],
            'trailing newline' => ["2\n"],
            'signed' => ['+2'],
        ];
    }

    /**
     * A hand-edited huge count is capped at the number of stored rows, so
     * it can't loop.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_count_is_capped_at_store_size(): void
    {
        $rows = self::reader([
            'r' => '999999999', '_r' => 'field_r',
            'r_0_t' => 'A', '_r_0_t' => 'field_r_t',
        ])->r;

        $this->assertInstanceOf(Collection::class, $rows);
        // 4 stored rows: the count is cut to the store size.
        $this->assertCount(4, $rows);
        $this->assertSame('A', $rows[0]->t);
        $this->assertNull($rows[3]->t);

        $huge = self::reader(['r' => str_repeat('9', 40), '_r' => 'field_r'])->r;
        $this->assertInstanceOf(Collection::class, $huge);
        $this->assertCount(2, $huge);
    }

    /**
     * A large repeater reads each sub-value with a fixed number of store
     * lookups, each one constant work: doubling the rows doubles the work.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_large_repeater_reads_in_linear_work(): void
    {
        $work = [];

        foreach ([200, 400] as $count) {
            $meta = ['big' => (string) $count, '_big' => 'field_big'];

            for ($i = 0; $i < $count; $i++) {
                foreach (['a', 'b', 'c', 'd'] as $sub) {
                    $meta["big_{$i}_{$sub}"] = "{$sub}{$i}";
                    $meta["_big_{$i}_{$sub}"] = "field_big_{$sub}";
                }
            }

            [$post, $store] = self::countingPost($meta);
            KeyCountingMeta::$keyReads = 0;

            $rows = (new AdvancedCustomFields($post, $store))->big;

            $this->assertInstanceOf(Collection::class, $rows);
            $this->assertCount($count, $rows);
            $this->assertSame('d'.($count - 1), $rows[$count - 1]->d);

            // Three lookups a sub-value: its reference row, then its
            // reference row and value when the row is built. No raw read
            // of a text sub-field while looking for objects to prefetch.
            $this->assertLessThanOrEqual(3 * 4 * $count + 8, $store->reads, "{$count} rows: store lookups");
            // Each lookup is constant work: the meta rows are scanned a
            // fixed number of times, not once per lookup.
            $this->assertLessThanOrEqual(4 * count($meta), KeyCountingMeta::$keyReads, "{$count} rows: meta_key reads");
            $work[$count] = $store->reads + KeyCountingMeta::$keyReads;
        }

        $this->assertLessThan(2.2, $work[400] / $work[200]);
    }

    /**
     * Corrupt counts in nested repeaters build no more rows, in all, than
     * the store holds: one row budget for the whole value, shared by every
     * repeater in it, so the work stays linear in the stored rows.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_corrupt_nested_counts_share_one_row_budget(): void
    {
        foreach ([250, 500] as $count) {
            $meta = ['outer' => (string) $count, '_outer' => 'field_outer'];

            for ($i = 0; $i < $count; $i++) {
                $meta["outer_{$i}_inner"] = '999999999';
                $meta["_outer_{$i}_inner"] = 'field_outer_inner';
            }

            [$post, $store] = self::countingPost($meta);
            $rows = (new AdvancedCustomFields($post, $store))->outer;

            $this->assertInstanceOf(Collection::class, $rows);
            $built = $rows->count();

            foreach ($rows as $row) {
                $inner = $row->inner;
                $this->assertInstanceOf(Collection::class, $inner);
                $built += $inner->count();
            }

            $this->assertSame($count, $rows->count());
            $this->assertLessThanOrEqual(count($meta), $built, "{$count} rows: rows built");
            $this->assertLessThanOrEqual(8 * count($meta), $store->reads, "{$count} rows: store lookups");
        }
    }

    /**
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_integer_count_is_used(): void
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('_r', 'field_r'),
            self::meta('r_0_t', 'A'),
            self::meta('_r_0_t', 'field_r_t'),
        ]));
        $reader = new AdvancedCustomFields($post);

        $rows = Types::cast('repeater', 1, ['name' => 'r', 'type' => 'repeater', 'sub_fields' => [
            ['key' => 'field_r_t', 'name' => 't', 'type' => 'text'],
        ]], $post, $reader);

        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame('A', $rows[0]->t);

        $none = Types::cast('repeater', -1, ['name' => 'r', 'type' => 'repeater', 'sub_fields' => []], $post, $reader);
        $this->assertInstanceOf(Collection::class, $none);
        $this->assertTrue($none->isEmpty());
    }

    /**
     * @group TC-095
     */
    #[Group('TC-095')]
    public function test_nested_repeater_and_group_in_row(): void
    {
        $team = self::reader(self::teamMeta())->pbp_team;

        $this->assertInstanceOf(Collection::class, $team);
        $this->assertCount(2, $team);
        $this->assertInstanceOf(Collection::class, $team[0]->skills);
        $this->assertSame(['PB S1', 'PB S2'], $team[0]->skills->pluck('label')->all());
        $this->assertInstanceOf(GroupValue::class, $team[0]->meta);
        $this->assertSame('PB note A', $team[0]->meta->note);
        $this->assertSame('PB Ann', $team[0]->name);
        $this->assertSame('PB Cy', $team[1]->name);
        $this->assertTrue($team[1]->skills->isEmpty());
        $this->assertSame('PB note C', $team[1]->meta->note);
        $this->assertSame(
            [
                ['name' => 'PB Ann', 'skills' => [['label' => 'PB S1'], ['label' => 'PB S2']], 'meta' => ['note' => 'PB note A']],
                ['name' => 'PB Cy', 'skills' => [], 'meta' => ['note' => 'PB note C']],
            ],
            json_decode((string) json_encode($team), true)
        );
    }

    /**
     * Without any definition, the typed helper builds rows from the count,
     * each value keyed by the rest of its name.
     *
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_typed_helper_without_definition(): void
    {
        Acf::forgetFieldGroups();

        $acf = self::reader(self::teamMeta());
        $team = $acf->repeater('pbp_team');

        $this->assertInstanceOf(Collection::class, $team);
        $this->assertCount(2, $team);
        $this->assertSame('PB Ann', $team[0]->name);
        $this->assertSame('PB Cy', $team[1]->name);
        $this->assertSame('PB S1', $team[0]->skills_0_label);
        $this->assertSame('2', $acf->pbp_team, 'without a definition, __get gives the stored count');
    }

    /**
     * The helper still uses the definition when the reference finds one.
     *
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_typed_helper_uses_the_definition(): void
    {
        $team = self::reader(self::teamMeta())->repeater('pbp_team');

        $this->assertInstanceOf(Collection::class, $team);
        $this->assertSame(['PB S1', 'PB S2'], $team[0]->skills->pluck('label')->all());
    }

    /**
     * Review focus: a custom caster for a sub-field type applies inside
     * rows and never sees the reader's internal keys.
     *
     * @group TC-095
     */
    #[Group('TC-095')]
    public function test_custom_type_applies_inside_rows_without_internal_keys(): void
    {
        Acf::registerType('text', static fn (mixed $raw, ?array $field): array => [$raw, array_key_exists('_pb_path', $field ?? [])]);

        $team = self::reader(self::teamMeta())->pbp_team;

        $this->assertInstanceOf(Collection::class, $team);
        $this->assertSame(['PB Ann', false], $team[0]->name);
        $this->assertSame(['PB S1', false], $team[0]->skills[0]->label);
        $this->assertSame(['PB note A', false], $team[0]->meta->note);
    }

    /**
     * A custom caster registered for a container type, reached inside a
     * row, gets the definition with the full storage name and without the
     * internal path key.
     *
     * @group TC-138
     */
    #[Group('TC-138')]
    public function test_registered_container_type_never_sees_internal_keys(): void
    {
        $seen = [];
        Acf::registerType('group', static function (mixed $raw, ?array $field) use (&$seen): string {
            $seen[] = $field;

            return 'custom';
        });

        $team = self::reader(self::teamMeta())->pbp_team;

        $this->assertInstanceOf(Collection::class, $team);
        $this->assertSame('custom', $team[0]->meta);
        $this->assertCount(2, $seen);
        $this->assertIsArray($seen[0]);
        $this->assertArrayNotHasKey('_pb_path', $seen[0]);
        $this->assertSame('pbp_team_0_meta', $seen[0]['name']);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_group_behaviour_unchanged(): void
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('hero_title', 'Hi'),
            self::meta('hero_count', '7'),
        ]));
        $reader = new AdvancedCustomFields($post);

        $group = Types::cast('group', '', ['key' => 'field_hero', 'name' => 'hero', 'type' => 'group', 'sub_fields' => [
            ['key' => 'field_hero_title', 'name' => 'title', 'type' => 'text'],
            ['key' => 'field_hero_count', 'name' => 'count', 'type' => 'number'],
        ]], $post, $reader);

        $this->assertInstanceOf(GroupValue::class, $group);
        $this->assertNotInstanceOf(Row::class, $group);
        $this->assertSame(['title' => 'Hi', 'count' => 7], $group->toArray());
    }

    /**
     * Containers nested more than 32 deep return their stored value.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_container_depth_is_bounded(): void
    {
        $field = ['key' => 'field_l40', 'name' => 'l40', 'type' => 'repeater', 'sub_fields' => [
            ['key' => 'field_l40_t', 'name' => 't', 'type' => 'text'],
        ]];

        for ($level = 39; $level >= 1; $level--) {
            $field = ['key' => "field_l{$level}", 'name' => "l{$level}", 'type' => 'repeater', 'sub_fields' => [$field]];
        }

        Acf::registerFieldGroup(['key' => 'group_deep', 'fields' => [$field]]);

        $meta = ['_l1' => 'field_l1'];
        $path = 'l1';

        for ($level = 1; $level <= 40; $level++) {
            $meta[$path] = '1';
            $path .= '_0_l'.($level + 1);
        }

        $value = self::reader($meta)->l1;

        for ($level = 2; $level <= 32; $level++) {
            $this->assertInstanceOf(Collection::class, $value, "level {$level}");
            $value = $value[0]->{"l{$level}"};
        }

        $this->assertInstanceOf(Collection::class, $value, 'level 32');
        $this->assertSame('1', $value[0]->l33);
    }

    /**
     * Groups count towards the same depth limit: a group nested 40 deep
     * gives the stored value from level 33 on.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_group_depth_is_bounded(): void
    {
        $field = ['key' => 'field_g40', 'name' => 'g40', 'type' => 'group', 'sub_fields' => [
            ['key' => 'field_g40_t', 'name' => 't', 'type' => 'text'],
        ]];

        for ($level = 39; $level >= 1; $level--) {
            $field = ['key' => "field_g{$level}", 'name' => "g{$level}", 'type' => 'group', 'sub_fields' => [$field]];
        }

        Acf::registerFieldGroup(['key' => 'group_deep_groups', 'fields' => [$field]]);

        $meta = ['_g1' => 'field_g1'];
        $path = 'g1';

        for ($level = 1; $level <= 40; $level++) {
            $meta[$path] = 'stored '.$level;
            $path .= '_g'.($level + 1);
        }

        $value = self::reader($meta)->g1;

        for ($level = 2; $level <= 33; $level++) {
            $this->assertInstanceOf(GroupValue::class, $value, 'level '.($level - 1));
            $value = $value->{"g{$level}"};
        }

        $this->assertSame('stored 33', $value);
    }

    /**
     * Repeaters and groups share one depth count.
     *
     * @group TC-124
     */
    #[Group('TC-124')]
    public function test_mixed_container_depth_is_bounded(): void
    {
        $field = ['key' => 'field_m40', 'name' => 'm40', 'type' => 'text'];

        for ($level = 39; $level >= 1; $level--) {
            $type = $level % 2 === 1 ? 'repeater' : 'group';
            $field = ['key' => "field_m{$level}", 'name' => "m{$level}", 'type' => $type, 'sub_fields' => [$field]];
        }

        Acf::registerFieldGroup(['key' => 'group_deep_mixed', 'fields' => [$field]]);

        $meta = ['_m1' => 'field_m1'];
        $path = 'm1';

        for ($level = 1; $level <= 40; $level++) {
            $meta[$path] = $level % 2 === 1 ? '1' : '';
            $path .= ($level % 2 === 1 ? '_0_m' : '_m').($level + 1);
        }

        $value = self::reader($meta)->m1;

        for ($level = 1; $level <= 32; $level++) {
            if ($level % 2 === 1) {
                $this->assertInstanceOf(Collection::class, $value, "level {$level}");
                $value = $value[0]->{'m'.($level + 1)};
            } else {
                $this->assertInstanceOf(GroupValue::class, $value, "level {$level}");
                $value = $value->{'m'.($level + 1)};
            }
        }

        $this->assertSame('1', $value, 'level 33 is the stored count');
    }

    /**
     * A type registered for "repeater" wins over the built-in one.
     *
     * @group TC-138
     */
    #[Group('TC-138')]
    public function test_registered_repeater_type_wins(): void
    {
        Acf::registerType('repeater', static fn (mixed $raw): mixed => $raw);

        $acf = self::reader(['pbp_team' => '3', '_pbp_team' => 'field_pbp_team']);

        $this->assertSame('3', $acf->pbp_team);
        $this->assertSame('3', $acf->repeater('pbp_team'));
    }

    public function test_row_reads_like_a_group(): void
    {
        $row = new Row(['t' => 'A'], 4);

        $this->assertInstanceOf(GroupValue::class, $row);
        $this->assertSame(4, $row->index());
        $this->assertSame('A', $row->t);
        $this->assertSame('{"t":"A"}', json_encode($row));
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

    /**
     * @return array<string, string>
     */
    private static function teamMeta(): array
    {
        return [
            'pbp_team_0_name' => 'PB Ann', '_pbp_team_0_name' => 'field_pbp_team_name',
            'pbp_team_0_skills_0_label' => 'PB S1', '_pbp_team_0_skills_0_label' => 'field_pbp_team_skills_label',
            'pbp_team_0_skills_1_label' => 'PB S2', '_pbp_team_0_skills_1_label' => 'field_pbp_team_skills_label',
            'pbp_team_0_skills' => '2', '_pbp_team_0_skills' => 'field_pbp_team_skills',
            'pbp_team_0_meta_note' => 'PB note A', '_pbp_team_0_meta_note' => 'field_pbp_team_meta_note',
            'pbp_team_0_meta' => '', '_pbp_team_0_meta' => 'field_pbp_team_meta',
            'pbp_team_1_name' => 'PB Cy', '_pbp_team_1_name' => 'field_pbp_team_name',
            'pbp_team_1_skills' => '', '_pbp_team_1_skills' => 'field_pbp_team_skills',
            'pbp_team_1_meta_note' => 'PB note C', '_pbp_team_1_meta_note' => 'field_pbp_team_meta_note',
            'pbp_team_1_meta' => '', '_pbp_team_1_meta' => 'field_pbp_team_meta',
            'pbp_team' => '2', '_pbp_team' => 'field_pbp_team',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function teamDefinition(): array
    {
        return ['key' => 'field_pbp_team', 'name' => 'pbp_team', 'type' => 'repeater', 'sub_fields' => [
            ['key' => 'field_pbp_team_name', 'name' => 'name', 'type' => 'text'],
            ['key' => 'field_pbp_team_skills', 'name' => 'skills', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_pbp_team_skills_label', 'name' => 'label', 'type' => 'text'],
            ]],
            ['key' => 'field_pbp_team_meta', 'name' => 'meta', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_pbp_team_meta_note', 'name' => 'note', 'type' => 'text'],
            ]],
        ]];
    }

    /**
     * A post whose meta rows count their meta_key reads, and a store over
     * it that counts its lookups.
     *
     * @param  array<string, string>  $meta
     * @return array{Post, CountingStore}
     */
    private static function countingPost(array $meta): array
    {
        $rows = [];

        foreach ($meta as $key => $value) {
            $rows[] = KeyCountingMeta::make($key, $value);
        }

        $post = new Post;
        $post->setRelation('meta', new MetaCollection($rows));

        return [$post, new CountingStore(new MetaStore($post))];
    }

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
