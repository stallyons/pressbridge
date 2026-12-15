<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Blocks;

use __PHP_Incomplete_Class;
use Illuminate\Support\Collection;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Blocks\RenderContext;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * `$context->acf($block)` reads an ACF block's data attribute like post
 * fields: typed through the `_name` references, empty for unusable data.
 */
class AcfBlockTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        Blocks::forgetRenderers();
        Database::reset();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->pdo = $capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($this->pdo);
        $this->pdo->exec("INSERT INTO wp_posts (ID, post_type, post_status, post_mime_type, guid) VALUES (4, 'attachment', 'inherit', 'image/jpeg', 'https://example.com/a.jpg')");
        $this->pdo->exec("INSERT INTO wp_posts (ID, post_type, post_status, post_mime_type, guid) VALUES (5, 'attachment', 'inherit', 'image/png', 'https://example.com/b.png')");
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_sp_blk', 'fields' => [
            ['key' => 'field_sp_blk_heading', 'name' => 'heading', 'type' => 'text'],
            ['key' => 'field_sp_blk_members', 'name' => 'members', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_sp_blk_members_name', 'name' => 'name', 'type' => 'text'],
                ['key' => 'field_sp_blk_members_photo', 'name' => 'photo', 'type' => 'image', 'return_format' => 'id'],
            ]],
            ['key' => 'field_sp_blk_gal', 'name' => 'gal', 'type' => 'gallery'],
        ]]);
    }

    protected function tearDown(): void
    {
        Blocks::forgetRenderers();
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * The flattened shape ACF stores: names, `_name` references, repeater
     * rows as `members_0_name` and JSON types kept (counts and IDs as ints).
     *
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_reads_flattened_block_data(): void
    {
        $fields = self::fields(new Block('acf/sp-team', ['name' => 'acf/sp-team', 'data' => self::flattened()], '', [], []));
        $members = $fields->members;

        $this->assertInstanceOf(Collection::class, $members);
        $this->assertCount(2, $members);
        $this->assertInstanceOf(Row::class, $members[0]);
        $this->assertSame('PB Ann', $members[0]->name);
        $this->assertSame('PB Bob', $members[1]->name);
        $this->assertInstanceOf(Image::class, $members[0]->photo);
        $this->assertSame(4, (int) $members[0]->photo->attachment->ID);
        $this->assertSame('PB Team', $fields->heading);

        $gallery = $fields->gal;
        $this->assertInstanceOf(Collection::class, $gallery);
        $this->assertSame([5, 4], $gallery->map(fn (Image $image): int => (int) $image->attachment->ID)->all());

        $this->assertSame(['heading', 'members', 'gal'], array_keys($fields->all()));
    }

    /**
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_int_values_from_json(): void
    {
        $data = self::flattened();
        $this->assertSame(2, $data['members']);

        $members = self::fields(new Block('acf/sp-team', ['data' => $data], '', [], []))->members;

        $this->assertInstanceOf(Collection::class, $members);
        $this->assertCount(2, $members);
    }

    /**
     * Named, nested data without references is not read as ACF fields; the
     * stored value stays available through raw().
     *
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_unreferenced_data_reads_null_and_raw_keeps_it(): void
    {
        $fields = self::fields(new Block('acf/sp-team', ['data' => [
            'members' => [['name' => 'PB Di', 'photo' => 4]],
        ]], '', [], []));

        $this->assertNull($fields->members);
        $this->assertSame([['name' => 'PB Di', 'photo' => 4]], $fields->raw('members'));
        $this->assertSame([], $fields->all());
    }

    /**
     * Block data comes from post content: anything but a keyed array reads
     * as a block without fields, without an error.
     *
     * @group TC-133
     *
     * @dataProvider unusableAttrs
     *
     * @param  array<mixed>|null  $attrs
     */
    #[Group('TC-133')]
    #[DataProvider('unusableAttrs')]
    public function test_blocks_without_usable_data_read_as_empty(?array $attrs): void
    {
        $fields = self::fields(new Block('acf/sp-team', $attrs, '', [], []));

        $this->assertNull($fields->heading);
        $this->assertNull($fields->members);
        $this->assertNull($fields->raw('heading'));
        $this->assertFalse($fields->has('heading'));
        $this->assertSame([], $fields->all());
    }

    /**
     * @return array<string, array{0: array<mixed>|null}>
     */
    public static function unusableAttrs(): array
    {
        return [
            'attrs null' => [null],
            'attrs empty' => [[]],
            'data null' => [['data' => null]],
            'data string' => [['data' => 'x']],
            'data list' => [['data' => [1, 2]]],
            'data int' => [['data' => 7]],
            'data empty' => [['data' => []]],
        ];
    }

    /**
     * Serialized strings in block data are unserialized as meta values are:
     * never into objects.
     *
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_serialized_strings_never_become_objects(): void
    {
        $fields = self::fields(new Block('acf/sp-team', ['data' => [
            'heading' => 'O:8:"stdClass":1:{s:1:"a";i:1;}',
            '_heading' => 'field_sp_blk_heading',
            'list' => 'a:1:{i:0;s:1:"x";}',
        ]], '', [], []));

        // allowed_classes => false, as for meta: an incomplete class, never a stdClass.
        $this->assertInstanceOf(__PHP_Incomplete_Class::class, $fields->raw('heading'));
        $this->assertInstanceOf(__PHP_Incomplete_Class::class, $fields->heading);
        $this->assertSame(['x'], $fields->raw('list'));
    }

    /**
     * A hand-edited huge count reads no more rows than the data holds.
     *
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_huge_count_is_bounded_by_the_data(): void
    {
        $data = self::flattened();
        $data['members'] = 1000000000;

        $members = self::fields(new Block('acf/sp-team', ['data' => $data], '', [], []))->members;

        $this->assertInstanceOf(Collection::class, $members);
        // Capped at the store size (14 entries), the rows past the data null-filled.
        $this->assertCount(14, $data);
        $this->assertSame(14, $members->count());
        $this->assertSame('PB Bob', $members[1]->name);
        $this->assertNull($members[13]->name);
    }

    /**
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_values_and_reader_survive_serialize(): void
    {
        $fields = self::fields(new Block('acf/sp-team', ['data' => self::flattened()], '', [], []));

        $members = unserialize(serialize($fields->members));
        $this->assertInstanceOf(Collection::class, $members);
        $this->assertSame('PB Ann', $members[0]->name);
        $this->assertInstanceOf(Image::class, $members[0]->photo);

        $copy = unserialize(serialize($fields));
        $this->assertInstanceOf(AdvancedCustomFields::class, $copy);
        $this->assertSame('PB Team', $copy->heading);
    }

    /**
     * The reader's owner is the rendered post, or a new Post without one.
     *
     * @group TC-133
     */
    #[Group('TC-133')]
    public function test_owner_is_the_rendered_post(): void
    {
        $block = new Block('acf/sp-team', ['data' => self::flattened()], '', [], []);
        $post = new Post;
        $post->setAttribute('ID', 12);

        $this->assertSame($post, self::fields($block, $post)->owner());
        $this->assertInstanceOf(Post::class, AdvancedCustomFields::forBlock($block)->owner());
        $this->assertSame('PB Team', AdvancedCustomFields::forBlock($block)->heading);
    }

    /**
     * The reader a renderer gets from `$context->acf($block)`.
     */
    private static function fields(Block $block, ?Post $post = null): AdvancedCustomFields
    {
        $found = null;
        Blocks::registerRenderer('acf/*', function (Block $block, RenderContext $context) use (&$found): string {
            $found = $context->acf($block);

            return '';
        });

        Blocks::render([$block], $post);
        self::assertInstanceOf(AdvancedCustomFields::class, $found);

        return $found;
    }

    /**
     * Block data in the shape ACF stores it [shape 1].
     *
     * @return array<string, mixed>
     */
    private static function flattened(): array
    {
        $data = json_decode('{"heading":"PB Team","_heading":"field_sp_blk_heading","members_0_name":"PB Ann","_members_0_name":"field_sp_blk_members_name","members_0_photo":4,"_members_0_photo":"field_sp_blk_members_photo","members_1_name":"PB Bob","_members_1_name":"field_sp_blk_members_name","members_1_photo":"","_members_1_photo":"field_sp_blk_members_photo","members":2,"_members":"field_sp_blk_members","gal":["5","4"],"_gal":"field_sp_blk_gal"}', true);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}
