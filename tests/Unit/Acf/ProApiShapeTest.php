<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use BadMethodCallException;
use Illuminate\Support\Collection;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The shape of ACF Pro values: rows and layouts read as properties and
 * array keys, convert to arrays one level down (as 2.0's groups do), put
 * acf_fc_layout first, are read-only, and every Pro type has its typed
 * helper.
 *
 * @group TC-136
 */
#[Group('TC-136')]
class ProApiShapeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
    }

    protected function tearDown(): void
    {
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    public function test_row_array_and_property_access(): void
    {
        $row = new Row(['name' => 'PB Ann', 'age' => 30, 'none' => null], 2);

        $this->assertSame('PB Ann', $row->name);
        $this->assertSame('PB Ann', $row['name']);
        $this->assertSame(30, $row['age']);
        $this->assertTrue(isset($row->name));
        $this->assertTrue(isset($row['age']));
        $this->assertFalse(isset($row->none));
        $this->assertFalse(isset($row['missing']));
        $this->assertNull($row->missing);
        $this->assertNull($row['missing']);
        $this->assertSame(['name' => 'PB Ann', 'age' => 30, 'none' => null], iterator_to_array($row));
        $this->assertSame(2, $row->index());
    }

    public function test_collection_to_array_gives_plain_arrays(): void
    {
        $rows = new Collection([
            new Row(['name' => 'PB Ann'], 0),
            new Row(['name' => 'PB Cy'], 1),
        ]);

        $array = $rows->toArray();

        $this->assertSame('PB Ann', $array[0]['name']);
        $this->assertSame([['name' => 'PB Ann'], ['name' => 'PB Cy']], $array);
    }

    /**
     * toArray() converts one level, as 2.0's groups and Corcel's ACF
     * add-on rows do: the sub-field values keep their types (a nested
     * repeater stays a Collection of rows, a group a Group, an image an
     * Image, a post a model). json_encode() gives plain data all the way
     * down.
     */
    public function test_to_array_is_one_level(): void
    {
        $skills = new Collection([new Row(['label' => 'PB S1'], 0)]);
        $inner = new GroupValue(['x' => 1]);
        $meta = new GroupValue(['note' => 'PB note', 'inner' => $inner]);
        $image = new Image(self::attachment());
        $post = new Post;
        $post->setRawAttributes(['ID' => 7, 'post_title' => 'PB linked'], true);
        $links = new Collection([$post]);
        $gallery = new Gallery([$image]);
        $row = new Row(['skills' => $skills, 'meta' => $meta, 'photo' => $image, 'links' => $links, 'g' => $gallery], 0);

        $this->assertSame(['skills' => $skills, 'meta' => $meta, 'photo' => $image, 'links' => $links, 'g' => $gallery], $row->toArray());
        $this->assertSame(['note' => 'PB note', 'inner' => $inner], $meta->toArray());
        $this->assertSame([$image], $gallery->toArray());

        $layout = new Layout('hero', ['meta' => $meta, 'cards' => $skills], 0);
        $this->assertSame(['acf_fc_layout' => 'hero', 'meta' => $meta, 'cards' => $skills], $layout->toArray());

        // A Collection of rows gives arrays of the rows' typed values.
        $this->assertSame([['acf_fc_layout' => 'hero', 'meta' => $meta, 'cards' => $skills]], (new Collection([$layout]))->toArray());

        $this->assertSame(
            '{"acf_fc_layout":"hero","meta":{"note":"PB note","inner":{"x":1}},"cards":[{"label":"PB S1"}]}',
            json_encode($layout)
        );
    }

    /**
     * dd() and print_r() show the typed values, not their arrays.
     */
    public function test_debug_info_keeps_typed_values(): void
    {
        $inner = new GroupValue(['x' => 1]);
        $layout = new Layout('hero', ['inner' => $inner], 0);

        $this->assertSame(['acf_fc_layout' => 'hero', 'inner' => $inner], $layout->__debugInfo());
        $this->assertSame(['inner' => $inner], (new Row(['inner' => $inner], 0))->__debugInfo());
    }

    public function test_layout_json_puts_layout_first(): void
    {
        $layout = new Layout('hero', ['heading' => 'PB Welcome', 'inner' => new GroupValue(['x' => 1])], 3);

        $json = json_encode($layout);

        $this->assertIsString($json);
        $this->assertStringStartsWith('{"acf_fc_layout":', $json);
        $this->assertSame('{"acf_fc_layout":"hero","heading":"PB Welcome","inner":{"x":1}}', $json);
        $this->assertSame('[{"acf_fc_layout":"hero","heading":"PB Welcome","inner":{"x":1}}]', json_encode(new Collection([$layout])));
    }

    public function test_rows_are_read_only(): void
    {
        foreach ([new Row(['t' => 'A'], 0), new Layout('a', ['t' => 'A'], 0)] as $row) {
            try {
                $row['t'] = 'B';
                $this->fail('setting a row value throws');
            } catch (LogicException) {
            }

            try {
                unset($row['t']);
                $this->fail('unsetting a row value throws');
            } catch (LogicException) {
            }

            $this->assertSame('A', $row['t']);
        }
    }

    public function test_typed_helpers_exist(): void
    {
        $acf = new AdvancedCustomFields(self::post());

        foreach (['repeater', 'flexibleContent', 'flexible', 'clone', 'gallery'] as $helper) {
            try {
                $acf->{$helper}('pbp_absent');
            } catch (BadMethodCallException $e) {
                $this->fail("{$helper}() is a typed helper: {$e->getMessage()}");
            }
        }

        $this->assertInstanceOf(Collection::class, $acf->repeater('pbp_absent'));
        $this->assertInstanceOf(Collection::class, $acf->flexibleContent('pbp_absent'));
        $this->assertInstanceOf(Collection::class, $acf->flexible('pbp_absent'));
        $this->assertInstanceOf(Gallery::class, $acf->gallery('pbp_absent'));
    }

    private static function post(): Post
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([]));

        return $post;
    }

    private static function attachment(): Attachment
    {
        $attachment = new Attachment;
        $attachment->setRawAttributes([
            'ID' => 10,
            'post_type' => 'attachment',
            'post_mime_type' => 'image/jpeg',
            'guid' => 'https://example.com/photo.jpg',
        ], true);

        $file = new PostMeta;
        $file->setRawAttributes(['meta_key' => '_wp_attached_file', 'meta_value' => 'photo.jpg'], true);
        $attachment->setRelation('meta', new MetaCollection([$file]));

        return $attachment;
    }
}
