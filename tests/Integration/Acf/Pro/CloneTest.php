<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Acf\GetFieldShape;

/**
 * Clone fields on the acf-pro fixture read the same values get_field()
 * returned, from the database definitions and from both local JSON forms.
 */
class CloneTest extends AcfProTestCase
{
    private ?string $jsonCopy = null;

    protected function tearDown(): void
    {
        if ($this->jsonCopy !== null) {
            foreach (glob($this->jsonCopy.'/*.json') ?: [] as $file) {
                unlink($file);
            }

            rmdir($this->jsonCopy);
        }

        parent::tearDown();
    }

    /**
     * Seamless and group display, with and without a prefix, a whole group
     * and a single field, and the source fields read by their own names.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_clone_fields_match_get_field(): void
    {
        $acf = $this->post('pbp-clone')->acf;

        foreach (['pbp_seo', 'pbp_seo_pfx', 'pbp_card', 'c_text', 'c_num'] as $field) {
            $this->assertMatchesGetField($this->expected('posts', 'pbp-clone', $field), $acf->{$field}, $field);
        }

        $this->assertInstanceOf(GroupValue::class, $acf->pbp_seo);
        $this->assertSame(['c_text' => 'PB seo text', 'c_num' => 4], $acf->pbp_seo->toArray());
        $this->assertSame('PB seo pfx', $acf->pbp_seo_pfx->c_text);
        $this->assertSame(['c_text' => 'PB card', 'c_num' => 5], $acf->pbp_card->toArray());
    }

    /**
     * A seamless clone puts its fields straight into a repeater row or a
     * flexible layout; a group clone in a row is a group under its name.
     *
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_clones_in_rows_and_layouts_match_get_field(): void
    {
        $acf = $this->post('pbp-clone')->acf;

        foreach (['pbp_rows', 'pbp_clone_flex'] as $field) {
            $this->assertMatchesGetField($this->expected('posts', 'pbp-clone', $field), $acf->{$field}, $field);
        }

        $rows = $acf->pbp_rows;
        $this->assertSame('PB rc0', $rows[0]->c_text);
        $this->assertNull($rows[0]->rc);
        $this->assertSame('PB gc0', $rows[0]->gc->c_text);
        $this->assertSame('PB lc0', $acf->pbp_clone_flex[0]->c_text);
    }

    /**
     * A seamless clone inside a group: its fields sit in the group, keyed
     * by source name without a prefix and by `{clone}_{source}` with one.
     *
     * @group TC-128
     */
    #[Group('TC-128')]
    public function test_seamless_clones_in_groups_match_get_field(): void
    {
        $acf = $this->post('pbp-clone')->acf;

        foreach (['pbp_clone_grp', 'pbp_clone_grp_pfx'] as $field) {
            $this->assertMatchesGetField($this->expected('posts', 'pbp-clone', $field), $acf->{$field}, $field);
        }

        $this->assertSame(['title' => 'PB grp title', 'c_text' => 'PB gs', 'c_num' => 6], $acf->pbp_clone_grp->toArray());
        $this->assertSame(['gp_c_text' => 'PB gp', 'gp_c_num' => 7], $acf->pbp_clone_grp_pfx->toArray());
    }

    /**
     * Two clones without a prefix write the same row: both read the last save.
     *
     * @group TC-127
     */
    #[Group('TC-127')]
    public function test_collision_reads_the_last_save(): void
    {
        $acf = $this->post('pbp-clone-collision')->acf;

        foreach (['pbp_a', 'pbp_b', 'c_num'] as $field) {
            $this->assertMatchesGetField($this->expected('posts', 'pbp-clone-collision', $field), $acf->{$field}, $field);
        }

        $this->assertSame(9, $acf->pbp_a->c_num);
        $this->assertSame(9, $acf->pbp_b->c_num);
    }

    /**
     * With the database definitions off, ACF's expanded JSON export and a
     * hand-made unexpanded one read the same values as the database.
     *
     * @group TC-130
     */
    #[Group('TC-130')]
    public function test_same_values_from_expanded_and_unexpanded_json(): void
    {
        $fields = ['pbp_rows', 'pbp_card', 'pbp_clone_flex', 'pbp_seo', 'pbp_seo_pfx', 'pbp_clone_grp', 'pbp_clone_grp_pfx'];
        $database = $this->read($fields);

        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::useJsonPaths([self::fixtures().'/json']);
        $expanded = $this->read($fields);

        $this->jsonCopy = sys_get_temp_dir().'/pressbridge-acf-json-'.bin2hex(random_bytes(6));
        mkdir($this->jsonCopy);

        foreach (glob(self::fixtures().'/json/*.json') ?: [] as $file) {
            if (basename($file) !== 'group_pbp_clone.json') {
                copy($file, $this->jsonCopy.'/'.basename($file));
            }
        }

        Acf::useJsonPaths([self::fixtures().'/json-unexpanded', $this->jsonCopy]);
        $unexpanded = $this->read($fields);

        $this->assertSame($database, $expanded, 'expanded JSON');
        $this->assertSame($database, $unexpanded, 'unexpanded JSON');
        $this->assertSame(['c_text' => 'PB card', 'c_num' => '5'], $database['pbp_card']);
        $this->assertSame(['c_text' => 'PB seo text', 'c_num' => '4'], $database['pbp_seo']);
        $this->assertSame(['c_text' => 'PB seo pfx'], $database['pbp_seo_pfx']);
        $this->assertMatchesGetField($this->expected('posts', 'pbp-clone', 'pbp_rows'), $database['pbp_rows']);
    }

    /**
     * The fields' values on the clone post, shaped as get_field() returns
     * them.
     *
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function read(array $fields): array
    {
        Acf::flush();
        $acf = $this->post('pbp-clone')->acf;
        $values = [];

        foreach ($fields as $field) {
            $values[$field] = GetFieldShape::of($acf->{$field});
        }

        return $values;
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3).'/fixtures/acf-pro';
    }
}
