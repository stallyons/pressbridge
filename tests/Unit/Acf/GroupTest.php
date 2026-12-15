<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The group value: read-only array access, iteration and JSON.
 */
class GroupTest extends TestCase
{
    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_reads_like_an_object_and_an_array(): void
    {
        $group = new GroupValue(['title' => 'Hello', 'count' => 3]);

        $this->assertSame('Hello', $group->title);
        $this->assertSame(3, $group['count']);
        $this->assertTrue(isset($group['title']));
        $this->assertTrue(isset($group->count));
        $this->assertFalse(isset($group['nope']));
        $this->assertNull($group->nope);
        $this->assertNull($group['nope']);
        $this->assertSame(['title' => 'Hello', 'count' => 3], iterator_to_array($group));
        $this->assertSame(['title' => 'Hello', 'count' => 3], $group->toArray());
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_array_access_is_read_only(): void
    {
        $group = new GroupValue(['title' => 'Hello']);

        try {
            $group['title'] = 'Changed';
            $this->fail('offsetSet should throw');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        unset($group['title']);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_json_encodes_as_the_array(): void
    {
        $group = new GroupValue(['title' => 'Hello', 'count' => 3]);

        $this->assertSame('{"title":"Hello","count":3}', json_encode($group));
    }

    /**
     * Sub-values come from the {group}_{sub} rows, typed by the sub-field
     * type when there is no reference row; a group read without a
     * definition is empty.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_caster_reads_sub_fields(): void
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('hero_title', 'Hi'),
            self::meta('hero_count', '7'),
        ]));
        $reader = new AdvancedCustomFields($post);
        $field = ['key' => 'field_hero', 'name' => 'hero', 'type' => 'group', 'sub_fields' => [
            ['key' => 'field_hero_title', 'name' => 'title', 'type' => 'text', 'parent_key' => 'field_hero'],
            ['key' => 'field_hero_count', 'name' => 'count', 'type' => 'number', 'parent_key' => 'field_hero'],
            ['key' => 'field_hero_missing', 'name' => 'missing', 'type' => 'text', 'parent_key' => 'field_hero'],
        ]];

        $group = Types::cast('group', '', $field, $post, $reader);

        $this->assertInstanceOf(GroupValue::class, $group);
        $this->assertSame(['title' => 'Hi', 'count' => 7, 'missing' => null], $group->toArray());

        $empty = Types::cast('group', '', null, $post, $reader);
        $this->assertInstanceOf(GroupValue::class, $empty);
        $this->assertSame([], $empty->toArray());
    }

    /**
     * A sub-field without a resolvable definition of its own (no reference
     * row, or one naming an unknown key) is typed by the sub-field
     * definition the group holds, settings included.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_sub_fields_keep_their_own_definition_without_a_reference(): void
    {
        Database::reset();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec("INSERT INTO wp_terms (term_id, name, slug) VALUES (3, 'Local', 'local')");

        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('hero_colours', 'red'),
            self::meta('hero_topic', serialize(['3'])),
            self::meta('hero_count', '7'),
            self::meta('_hero_count', 'field_unknown'),
        ]));
        $reader = new AdvancedCustomFields($post);
        $field = ['key' => 'field_hero', 'name' => 'hero', 'type' => 'group', 'sub_fields' => [
            ['key' => 'field_hero_colours', 'name' => 'colours', 'type' => 'select', 'multiple' => 1, 'parent_key' => 'field_hero'],
            ['key' => 'field_hero_topic', 'name' => 'topic', 'type' => 'taxonomy', 'field_type' => 'select', 'parent_key' => 'field_hero'],
            ['key' => 'field_hero_count', 'name' => 'count', 'type' => 'number', 'parent_key' => 'field_hero'],
        ]];

        $group = Types::cast('group', '', $field, $post, $reader);

        $this->assertInstanceOf(GroupValue::class, $group);
        $this->assertSame(7, $group->count);
        $this->assertSame(['red'], $group->colours);
        $this->assertInstanceOf(Term::class, $group->topic);
        $this->assertSame(3, (int) $group->topic->term_id);
    }

    /**
     * A group inside a group reads its rows by the full meta-key prefix
     * (outer_inner_leaf), three levels deep, with the reference rows
     * resolving to PHP-registered definitions.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_nested_groups_read_by_the_full_prefix_with_references(): void
    {
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_nested', 'fields' => [self::nestedDefinition()]]);

        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('outer', ''),
            self::meta('_outer', 'field_outer'),
            self::meta('outer_title', 'T'),
            self::meta('_outer_title', 'field_outer_title'),
            self::meta('outer_inner', ''),
            self::meta('_outer_inner', 'field_outer_inner'),
            self::meta('outer_inner_leaf', 'LEAF'),
            self::meta('_outer_inner_leaf', 'field_outer_inner_leaf'),
            self::meta('outer_inner_count', '5'),
            self::meta('_outer_inner_count', 'field_outer_inner_count'),
            self::meta('outer_inner_deep', ''),
            self::meta('_outer_inner_deep', 'field_outer_inner_deep'),
            self::meta('outer_inner_deep_end', '9'),
            self::meta('_outer_inner_deep_end', 'field_outer_inner_deep_end'),
        ]));

        $outer = (new AdvancedCustomFields($post))->outer;

        $this->assertInstanceOf(GroupValue::class, $outer);
        $this->assertSame('T', $outer->title);
        $this->assertInstanceOf(GroupValue::class, $outer->inner);
        $this->assertSame('LEAF', $outer->inner->leaf);
        $this->assertSame(5, $outer->inner->count);
        $this->assertInstanceOf(GroupValue::class, $outer->inner->deep);
        $this->assertSame(9, $outer->inner->deep->end);
    }

    /**
     * The group() helper uses the definition the reference row names (2.0
     * gave an empty group), and a group read by its full storage name reads
     * its own rows (2.0 read {inner}_{sub}).
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_group_helper_and_storage_name_read_the_group_values(): void
    {
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_nested', 'fields' => [self::nestedDefinition()]]);

        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('outer', ''),
            self::meta('_outer', 'field_outer'),
            self::meta('outer_title', 'T'),
            self::meta('_outer_title', 'field_outer_title'),
            self::meta('outer_inner', ''),
            self::meta('_outer_inner', 'field_outer_inner'),
            self::meta('outer_inner_leaf', 'LEAF'),
            self::meta('_outer_inner_leaf', 'field_outer_inner_leaf'),
            self::meta('outer_inner_count', '5'),
            self::meta('_outer_inner_count', 'field_outer_inner_count'),
            self::meta('inner_leaf', 'WRONG'),
            self::meta('inner_count', '99'),
        ]));
        $acf = new AdvancedCustomFields($post);

        $outer = $acf->group('outer');
        $this->assertInstanceOf(GroupValue::class, $outer);
        $this->assertSame('T', $outer->title);
        $this->assertInstanceOf(GroupValue::class, $outer->inner);
        $this->assertSame('LEAF', $outer->inner->leaf);

        $inner = $acf->outer_inner;
        $this->assertInstanceOf(GroupValue::class, $inner);
        $this->assertSame('LEAF', $inner->leaf);
        $this->assertSame(5, $inner->count);

        $helper = $acf->group('outer_inner');
        $this->assertInstanceOf(GroupValue::class, $helper);
        $this->assertSame('LEAF', $helper->leaf);
    }

    /**
     * Without reference rows, nested groups are typed by the sub-field
     * definitions the outer group holds, and still read the full prefix.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_nested_groups_read_by_the_full_prefix_without_references(): void
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('outer_title', 'T'),
            self::meta('outer_inner_leaf', 'LEAF'),
            self::meta('outer_inner_count', '5'),
            self::meta('outer_inner_deep_end', '9'),
            self::meta('inner_leaf', 'WRONG'),
        ]));
        $reader = new AdvancedCustomFields($post);

        $outer = Types::cast('group', '', self::nestedDefinition(), $post, $reader);

        $this->assertInstanceOf(GroupValue::class, $outer);
        $this->assertSame(
            ['title' => 'T', 'inner' => ['leaf' => 'LEAF', 'count' => 5, 'deep' => ['end' => 9]]],
            json_decode((string) json_encode($outer), true)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function nestedDefinition(): array
    {
        return ['key' => 'field_outer', 'name' => 'outer', 'type' => 'group', 'sub_fields' => [
            ['key' => 'field_outer_title', 'name' => 'title', 'type' => 'text'],
            ['key' => 'field_outer_inner', 'name' => 'inner', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_outer_inner_leaf', 'name' => 'leaf', 'type' => 'text'],
                ['key' => 'field_outer_inner_count', 'name' => 'count', 'type' => 'number'],
                ['key' => 'field_outer_inner_deep', 'name' => 'deep', 'type' => 'group', 'sub_fields' => [
                    ['key' => 'field_outer_inner_deep_end', 'name' => 'end', 'type' => 'number'],
                ]],
            ]],
        ]];
    }

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
