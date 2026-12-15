<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Database;

/**
 * Options page fields on the acf-pro fixture read the same values
 * get_field() returned for the post_ids "options", "option", a custom
 * post_id and a sub-page post_id.
 */
class OptionsTest extends AcfProTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function optionsFields(): array
    {
        return [
            'text' => ['pbp_opt_text'],
            'repeater' => ['pbp_opt_rows'],
            'flexible' => ['pbp_opt_layouts'],
            'group' => ['pbp_opt_box'],
            'gallery' => ['pbp_opt_gallery'],
            'seamless clone' => ['pbp_opt_seo'],
        ];
    }

    /**
     * @group TC-097
     *
     * @dataProvider optionsFields
     */
    #[Group('TC-097')]
    #[DataProvider('optionsFields')]
    public function test_options_match_get_field(string $field): void
    {
        $this->assertMatchesGetField($this->expected('options', 'options', $field), Acf::options()->{$field});
    }

    /**
     * Every field the manifest lists under options.options is read, and
     * all() returns them by name. The seamless clone's fields also show up
     * under their own stored names, as on posts.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_all_options_fields(): void
    {
        $fields = $this->manifest()['options']['options']['fields'] ?? null;
        $this->assertIsArray($fields);
        $all = Acf::options()->all();

        $this->assertEqualsCanonicalizing(
            array_merge(array_keys($fields), ['pbp_opt_seo_c_num', 'pbp_opt_seo_c_text']),
            array_keys($all)
        );
        $this->assertSame('PB oseo', $all['pbp_opt_seo_c_text']);

        foreach (array_keys($fields) as $name) {
            $this->assertMatchesGetField($this->expected('options', 'options', $name), $all[$name], (string) $name);
        }

        $this->assertInstanceOf(Gallery::class, $all['pbp_opt_gallery']);
        $this->assertInstanceOf(Collection::class, $all['pbp_opt_layouts']);
        $this->assertInstanceOf(Layout::class, $all['pbp_opt_layouts'][0]);
    }

    /**
     * The flexible field's layout meta is stored as
     * `options__pbp_opt_layouts_layout_meta` and read under that name.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_layout_meta_is_read_under_the_options_name(): void
    {
        $this->assertSame(['disabled' => [], 'renamed' => []], Acf::options()->raw('_pbp_opt_layouts_layout_meta'));
    }

    /**
     * @group TC-097
     *
     * @dataProvider optionsFields
     */
    #[Group('TC-097')]
    #[DataProvider('optionsFields')]
    public function test_option_alias_reads_the_same_rows(string $field): void
    {
        $this->assertMatchesGetField($this->expected('options', 'option', $field), Acf::options('option')->{$field});
        $this->assertEquals(Acf::options()->raw($field), Acf::options('option')->raw($field));
    }

    /**
     * A custom post_id and a sub-page post_id read their own rows. A field
     * never saved under the post_id has no reference row and reads as null
     * (get_field() builds an empty value from the field group).
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_custom_and_sub_page_post_ids(): void
    {
        $custom = Acf::options('pbp_custom');
        $this->assertSame('PB custom text', $custom->pbp_opt_text);
        $this->assertMatchesGetField($this->expected('options', 'pbp_custom', 'pbp_opt_text'), $custom->pbp_opt_text);
        $this->assertMatchesGetField($this->expected('options', 'pbp_custom', 'pbp_opt_rows'), $custom->pbp_opt_rows);
        foreach (['pbp_opt_gallery', 'pbp_opt_box', 'pbp_opt_layouts', 'pbp_opt_seo'] as $neverSaved) {
            $this->assertNull($custom->{$neverSaved}, $neverSaved);
        }
        $this->assertSame(['pbp_opt_text', 'pbp_opt_rows'], array_keys($custom->all()));

        $sub = Acf::options('pbp_sub');
        $this->assertSame('PB sub text', $sub->pbp_opt_text);
        $this->assertMatchesGetField($this->expected('options', 'pbp_sub', 'pbp_opt_text'), $sub->pbp_opt_text);
        $this->assertSame(['pbp_opt_text'], array_keys($sub->all()));
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_named_connection(): void
    {
        Database::connect($this->connectionParams($this->fixture('acf-pro')), 'pbp_fixture');

        $acf = AdvancedCustomFields::forOptions('options', 'pbp_fixture');

        $this->assertSame('pbp_fixture', $acf->owner()->getConnectionName());
        $this->assertMatchesGetField($this->expected('options', 'options', 'pbp_opt_rows'), $acf->pbp_opt_rows);
        $this->assertMatchesGetField($this->expected('options', 'options', 'pbp_opt_gallery'), Acf::options('options', 'pbp_fixture')->pbp_opt_gallery);
    }
}
