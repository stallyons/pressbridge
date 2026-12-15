<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Model\Post;

/**
 * Flexible content definitions from the acf-pro fixture: the acf-field
 * posts ACF Pro wrote, and the local JSON it exported for the same group,
 * give the same layouts.
 *
 * @group TC-131
 */
#[Group('TC-131')]
class DefinitionsTest extends AcfProTestCase
{
    public function test_fixture_definitions_from_db_and_json(): void
    {
        $fromDatabase = $this->layouts();

        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::useJsonPaths([dirname(__DIR__, 4).'/tests/fixtures/acf-pro/json']);
        $fromJson = $this->layouts();

        $this->assertSame(['hero', 'list', 'nested'], array_column($fromDatabase, 'name'));
        $this->assertSame([
            'layout_pbp_hero' => ['field_pbp_sections_hero_heading', 'field_pbp_sections_hero_bg'],
            'layout_pbp_list' => ['field_pbp_sections_list_entries'],
            'layout_pbp_nested' => ['field_pbp_sections_nested_inner'],
        ], $this->subFieldKeys($fromDatabase));
        $this->assertSame(array_column($fromDatabase, 'name'), array_column($fromJson, 'name'));
        $this->assertSame($this->subFieldKeys($fromDatabase), $this->subFieldKeys($fromJson));
    }

    public function test_fixture_clone_and_composite_keys_from_the_database(): void
    {
        $definitions = FieldDefinitions::forModel(new Post);

        $this->assertSame(['field_pbp_c_text', 'field_pbp_c_num'], array_column($definitions->groupFields('group_pbp_clone_src'), 'key'));
        $this->assertSame(
            ['field_pbp_c_text', 'field_pbp_c_num'],
            array_column($definitions->cloneFields($definitions->find('field_pbp_card') ?? []), 'key')
        );

        $composite = $definitions->find('field_pbp_rows_rc_field_pbp_c_text');
        $this->assertNotNull($composite);
        $this->assertSame('text', $composite['type']);
        $this->assertSame('c_text', $composite['name']);
        $this->assertSame('field_pbp_rows', $composite['parent_key']);
        $this->assertNull($definitions->find('group_pbp_clone_src'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function layouts(): array
    {
        $sections = FieldDefinitions::forModel(new Post)->find('field_pbp_sections');
        $this->assertNotNull($sections);
        $this->assertSame('flexible_content', $sections['type']);
        $this->assertIsArray($sections['layouts'] ?? null);

        /** @var array<string, array<string, mixed>> $layouts */
        $layouts = $sections['layouts'];

        return $layouts;
    }

    /**
     * @param  array<string, array<string, mixed>>  $layouts
     * @return array<string, list<mixed>>
     */
    private function subFieldKeys(array $layouts): array
    {
        $keys = [];

        foreach ($layouts as $layoutKey => $layout) {
            $this->assertIsArray($layout['sub_fields'] ?? null);
            $keys[$layoutKey] = array_column($layout['sub_fields'], 'key');
        }

        return $keys;
    }
}
