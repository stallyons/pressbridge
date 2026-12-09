<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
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

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
