<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use ErrorException;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Media\ImageSize;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class AttachmentMediaTest extends TestCase
{
    private const BASE = 'http://example.test/wp-content/uploads/';

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        UploadUrl::reset();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->db()->table('options')->insert(['option_name' => 'siteurl', 'option_value' => 'http://example.test']);

        $this->attachment(10, 'image/jpeg', '2024/05/photo.jpg', serialize(self::photoMetadata()), [
            'post_title' => 'Photo',
            'post_content' => 'A long description',
            'post_excerpt' => 'A caption',
            'guid' => 'http://old.example/?attachment_id=10',
        ]);
        $this->db()->table('postmeta')->insert(['post_id' => 10, 'meta_key' => '_wp_attachment_image_alt', 'meta_value' => 'Alt text']);
    }

    protected function tearDown(): void
    {
        UploadUrl::reset();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private static function photoMetadata(): array
    {
        return [
            'width' => 1200,
            'height' => 800,
            'file' => '2024/05/photo.jpg',
            'sizes' => [
                'thumbnail' => ['file' => 'photo-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg'],
                'medium' => ['file' => 'photo-300x200.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg'],
                'large' => ['file' => 'photo-1024x683.jpg', 'width' => 1024, 'height' => 683, 'mime-type' => 'image/jpeg'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function attachment(int $id, string $mime, ?string $file, ?string $metadata, array $columns = []): void
    {
        $this->db()->table('posts')->insert(array_merge([
            'ID' => $id,
            'post_type' => 'attachment',
            'post_mime_type' => $mime,
            'post_status' => 'inherit',
        ], $columns));

        if ($file !== null) {
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => '_wp_attached_file', 'meta_value' => $file]);
        }

        if ($metadata !== null) {
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => '_wp_attachment_metadata', 'meta_value' => $metadata]);
        }
    }

    private function find(int $id): Attachment
    {
        $attachment = Attachment::query()->find($id);
        $this->assertInstanceOf(Attachment::class, $attachment);

        return $attachment;
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_size_returns_image_size(): void
    {
        $size = $this->find(10)->size('medium');

        $this->assertInstanceOf(ImageSize::class, $size);
        $this->assertSame('medium', $size->name);
        $this->assertSame(self::BASE.'2024/05/photo-300x200.jpg', $size->url);
        $this->assertSame('2024/05/photo-300x200.jpg', $size->file);
        $this->assertSame(300, $size->width);
        $this->assertSame(200, $size->height);
        $this->assertSame('image/jpeg', $size->mime_type);
        $this->assertSame('image/jpeg', $size['mime-type']);
        $this->assertSame(300, $size['width']);
    }

    /**
     * @group TC-040
     */
    #[Group('TC-040')]
    public function test_missing_size_falls_back_to_full(): void
    {
        $size = $this->find(10)->size('huge');

        $this->assertSame('full', $size->name);
        $this->assertSame('2024/05/photo.jpg', $size->file);
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $size->url);
        $this->assertSame(1200, $size->width);
        $this->assertSame(800, $size->height);
        $this->assertSame('image/jpeg', $size->mime_type);
    }

    /**
     * @group TC-040
     */
    #[Group('TC-040')]
    public function test_size_names_are_case_sensitive(): void
    {
        $this->assertSame('full', $this->find(10)->size('Medium')->name);
    }

    public function test_sizes_lists_all_with_full_last(): void
    {
        $sizes = $this->find(10)->sizes();

        $this->assertSame(['thumbnail', 'medium', 'large', 'full'], array_keys($sizes));
        $this->assertContainsOnlyInstancesOf(ImageSize::class, $sizes);
        $this->assertSame(self::BASE.'2024/05/photo-150x150.jpg', $sizes['thumbnail']->url);
    }

    public function test_srcset_same_ratio_only(): void
    {
        $expected = self::BASE.'2024/05/photo-300x200.jpg 300w, '
            .self::BASE.'2024/05/photo-1024x683.jpg 1024w, '
            .self::BASE.'2024/05/photo.jpg 1200w';

        $attachment = $this->find(10);

        $this->assertSame($expected, $attachment->srcset('full'));
        $this->assertSame($expected, $attachment->srcset());
        $this->assertSame($expected, $attachment->srcset('medium'));
        $this->assertSame('', $attachment->srcset('thumbnail'));
    }

    public function test_srcset_drops_duplicate_widths(): void
    {
        $metadata = self::photoMetadata();
        $metadata['sizes']['medium_copy'] = ['file' => 'photo-300x200-copy.jpg', 'width' => 300, 'height' => 200];
        $this->attachment(11, 'image/jpeg', '2024/05/photo.jpg', serialize($metadata));

        $srcset = $this->find(11)->srcset();

        $this->assertStringContainsString('photo-300x200.jpg 300w', $srcset);
        $this->assertStringNotContainsString('copy', $srcset);
    }

    public function test_srcset_empty_with_fewer_than_two(): void
    {
        $this->attachment(12, 'application/pdf', '2024/05/doc.pdf', null);

        $this->assertSame('', $this->find(12)->srcset());
    }

    public function test_url_falls_back_to_guid_then_null(): void
    {
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $this->find(10)->url);

        $this->attachment(13, 'image/png', null, null, ['guid' => 'http://example.test/old.png']);
        $this->assertSame('http://example.test/old.png', $this->find(13)->url);

        $this->attachment(14, 'image/png', '', null, ['guid' => '']);
        $this->assertNull($this->find(14)->url);

        $this->attachment(15, 'image/png', 'https://cdn.example/offloaded.png', null);
        $this->assertSame('https://cdn.example/offloaded.png', $this->find(15)->url);
    }

    public function test_post_url_alias_still_reads_guid(): void
    {
        $this->db()->table('posts')->insert(['ID' => 20, 'post_type' => 'post', 'guid' => 'http://example.test/?p=20']);
        $post = Post::query()->find(20);

        $this->assertInstanceOf(Post::class, $post);
        $this->assertNotInstanceOf(Attachment::class, $post);
        $this->assertSame('http://example.test/?p=20', $post->url);
    }

    public function test_use_upload_base_url_forwards_to_the_resolver(): void
    {
        Attachment::useUploadBaseUrl('https://cdn.example/uploads/');

        $this->assertSame('https://cdn.example/uploads/2024/05/photo.jpg', $this->find(10)->url);

        Attachment::useUploadBaseUrl(null);
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $this->find(10)->url);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedMetadata(): array
    {
        return [
            'not serialized' => ['this is not serialized'],
            'serialized string' => ['s:3:"abc";'],
            'sizes is a string' => [serialize(['width' => 1200, 'height' => 800, 'sizes' => 'oops'])],
            'size without file' => [serialize(['width' => '1200', 'height' => '800', 'sizes' => ['medium' => ['width' => 300, 'height' => 200], 'odd' => 'x']])],
        ];
    }

    /**
     * @dataProvider malformedMetadata
     */
    #[DataProvider('malformedMetadata')]
    public function test_malformed_metadata_never_breaks(string $raw): void
    {
        $this->attachment(30, 'image/jpeg', '2024/05/broken.jpg', $raw);

        set_error_handler(static function (int $severity, string $message): bool {
            throw new ErrorException($message, 0, $severity);
        });

        try {
            $attachment = $this->find(30);
            $metadata = $attachment->metadata();
            $size = $attachment->size('medium');
            $sizes = $attachment->sizes();
            $srcset = $attachment->srcset('medium');
            $array = $attachment->toArray();
        } finally {
            restore_error_handler();
        }

        $this->assertIsArray($metadata);
        $this->assertInstanceOf(ImageSize::class, $size);
        $this->assertSame('full', $size->name);
        $this->assertSame(self::BASE.'2024/05/broken.jpg', $size->url);
        $this->assertSame(['full'], array_keys($sizes));
        $this->assertSame('', $srcset);
        $this->assertSame(self::BASE.'2024/05/broken.jpg', $array['url']);
    }

    public function test_numeric_string_dimensions_are_ints(): void
    {
        $this->attachment(31, 'image/jpeg', 'a.jpg', serialize(['width' => '640', 'height' => '480', 'sizes' => [
            'medium' => ['file' => 'a-300x225.jpg', 'width' => '300', 'height' => '225'],
        ]]));
        $attachment = $this->find(31);

        $this->assertSame(640, $attachment->size()->width);
        $this->assertSame(480, $attachment->size()->height);
        $this->assertSame(300, $attachment->size('medium')->width);
        $this->assertSame('image/jpeg', $attachment->size('medium')->mime_type);
    }

    public function test_sizes_keep_the_upload_folder(): void
    {
        $attachment = $this->find(10);

        $this->assertSame(self::BASE.'2024/05/photo-300x200.jpg', $attachment->size('medium')->url);
        $this->assertSame('2024/05/photo-300x200.jpg', $attachment->size('medium')->file);

        $this->attachment(32, 'image/jpeg', 'flat.jpg', serialize(['width' => 10, 'height' => 10, 'sizes' => [
            'thumbnail' => ['file' => 'flat-5x5.jpg', 'width' => 5, 'height' => 5],
        ]]));
        $this->assertSame(self::BASE.'flat-5x5.jpg', $this->find(32)->size('thumbnail')->url);
    }

    public function test_alt_caption_description_and_to_array_shape(): void
    {
        $attachment = $this->find(10);

        $this->assertSame('Alt text', $attachment->alt);
        $this->assertSame('A caption', $attachment->caption);
        $this->assertSame('A long description', $attachment->description);
        $this->assertSame('Photo', $attachment->title);
        $this->assertSame('image/jpeg', $attachment->type);
        $this->assertTrue($attachment->isImage());

        $array = $attachment->toArray();

        // Corcel's attachment fields, in Corcel's order: they replace Post's appends.
        $this->assertSame(
            ['title', 'url', 'type', 'description', 'caption', 'alt'],
            array_values(array_diff(array_keys($array), array_keys($attachment->getAttributes()), ['meta']))
        );

        $this->assertSame('Alt text', $array['alt']);
        $this->assertSame('A caption', $array['caption']);
        $this->assertSame('A long description', $array['description']);
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $array['url']);
        $this->assertSame('image/jpeg', $array['type']);

        $this->attachment(33, 'image/png', 'b.png', null);
        $this->assertNull($this->find(33)->alt);
        $this->assertNull($this->find(33)->toArray()['alt']);
    }

    public function test_metadata_reads_the_stored_array(): void
    {
        $this->assertSame(self::photoMetadata(), $this->find(10)->metadata());

        $this->attachment(34, 'image/png', 'c.png', null);
        $this->assertSame([], $this->find(34)->metadata());
    }

    public function test_with_media_loads_media_without_extra_queries(): void
    {
        for ($id = 40; $id < 45; $id++) {
            $this->attachment($id, 'image/jpeg', "2024/05/p$id.jpg", serialize(self::photoMetadata()));
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => '_wp_attachment_image_alt', 'meta_value' => "Alt $id"]);
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => 'unrelated', 'meta_value' => 'x']);
        }

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        /** @var array<int, Attachment> $attachments */
        $attachments = Attachment::query()->withMedia()->where('ID', '>=', 40)->orderBy('ID')->get()->all();
        $this->assertCount(5, $attachments);
        $this->assertSame(2, count($this->db()->getQueryLog()));

        foreach ($attachments as $attachment) {
            $attachment->url;
            $attachment->sizes();
            $attachment->srcset();
            $this->assertSame('Alt '.$attachment->ID, $attachment->alt);
            $attachment->toArray();
        }

        // One extra query: the memoized site options.
        $this->assertSame(3, count($this->db()->getQueryLog()));
    }

    public function test_pdf_has_full_only(): void
    {
        $this->attachment(50, 'application/pdf', '2024/05/doc.pdf', null);
        $pdf = $this->find(50);

        $this->assertFalse($pdf->isImage());
        $this->assertSame(['full'], array_keys($pdf->sizes()));
        $this->assertSame(self::BASE.'2024/05/doc.pdf', $pdf->size()->url);
        $this->assertNull($pdf->size()->width);
        $this->assertSame('application/pdf', $pdf->size()->mime_type);
    }

    public function test_srcset_skips_sizes_without_url(): void
    {
        $this->attachment(60, 'image/jpeg', null, serialize(self::photoMetadata()), ['guid' => '']);
        $attachment = $this->find(60);

        $this->assertSame('', $attachment->size()->url);
        $this->assertSame(
            self::BASE.'2024/05/photo-300x200.jpg 300w, '.self::BASE.'2024/05/photo-1024x683.jpg 1024w',
            $attachment->srcset('medium')
        );
    }

    public function test_sizes_use_the_metadata_folder_without_an_attached_file(): void
    {
        $this->attachment(61, 'image/jpeg', null, serialize(self::photoMetadata()), ['guid' => 'http://example.test/?attachment_id=61']);

        $medium = $this->find(61)->size('medium');

        $this->assertSame(self::BASE.'2024/05/photo-300x200.jpg', $medium->url);
        $this->assertSame('2024/05/photo-300x200.jpg', $medium->file);
    }

    public function test_partial_meta_load_reads_metadata_lazily_once(): void
    {
        $attachment = Attachment::query()->withMeta('_wp_attached_file')->find(10);
        $this->assertInstanceOf(Attachment::class, $attachment);

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        $this->assertSame(self::BASE.'2024/05/photo-300x200.jpg', $attachment->size('medium')->url);
        $this->assertSame(300, $attachment->size('medium')->width);
        $attachment->sizes();
        $attachment->srcset();

        $metaQueries = array_filter(
            $this->db()->getQueryLog(),
            static fn (array $entry): bool => str_contains((string) $entry['query'], 'postmeta')
        );
        $this->assertCount(1, $metaQueries);
    }

    public function test_offloaded_attached_file_keeps_its_folder_for_sizes(): void
    {
        $this->attachment(62, 'image/jpeg', 'https://cdn.x/2024/05/photo.jpg', serialize(self::photoMetadata()));
        $attachment = $this->find(62);

        $this->assertSame('https://cdn.x/2024/05/photo.jpg', $attachment->url);
        $this->assertSame('https://cdn.x/2024/05/photo-300x200.jpg', $attachment->size('medium')->url);
    }

    public function test_saved_metadata_is_read_on_the_next_size(): void
    {
        $attachment = $this->find(10);
        $this->assertSame(300, $attachment->size('medium')->width);

        $metadata = self::photoMetadata();
        $metadata['sizes']['medium'] = ['file' => 'photo-400x267.jpg', 'width' => 400, 'height' => 267];
        $attachment->saveMeta('_wp_attachment_metadata', $metadata);

        $this->assertSame(400, $attachment->size('medium')->width);
        $this->assertSame(self::BASE.'2024/05/photo-400x267.jpg', $attachment->size('medium')->url);
        $this->assertSame($metadata, $attachment->metadata());
    }

    public function test_metadata_follows_a_changed_meta_row(): void
    {
        $attachment = $this->find(10);
        $this->assertSame(1200, $attachment->size()->width);

        $row = $attachment->meta->first(static fn ($meta): bool => $meta->meta_key === '_wp_attachment_metadata');
        $this->assertNotNull($row);
        $row->meta_value = serialize(['width' => 640, 'height' => 480]);

        $this->assertSame(640, $attachment->size()->width);
        $this->assertSame(['full'], array_keys($attachment->sizes()));
    }
}
