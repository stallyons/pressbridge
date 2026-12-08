<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Events\Dispatcher;
use InvalidArgumentException;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Media\ImageSize;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Meta\ThumbnailMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class ThumbnailTest extends TestCase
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

        $this->attachment(10, '2024/05/photo.jpg');
        $this->post(1, 10);
        $this->post(2, null);
    }

    protected function tearDown(): void
    {
        PostMeta::flushEventListeners();
        PostMeta::unsetEventDispatcher();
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

    private function attachment(int $id, string $file): void
    {
        $metadata = [
            'width' => 1200,
            'height' => 800,
            'file' => $file,
            'sizes' => [
                'thumbnail' => ['file' => 'photo-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg'],
                'medium' => ['file' => 'photo-300x200.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg'],
            ],
        ];

        $this->db()->table('posts')->insert([
            'ID' => $id, 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit',
        ]);
        $this->db()->table('postmeta')->insert([
            ['post_id' => $id, 'meta_key' => '_wp_attached_file', 'meta_value' => $file],
            ['post_id' => $id, 'meta_key' => '_wp_attachment_metadata', 'meta_value' => serialize($metadata)],
            ['post_id' => $id, 'meta_key' => '_wp_attachment_image_alt', 'meta_value' => "Alt $id"],
        ]);
    }

    private function post(int $id, ?int $thumbnail): void
    {
        $this->db()->table('posts')->insert(['ID' => $id, 'post_type' => 'post', 'post_status' => 'publish']);

        if ($thumbnail !== null) {
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => '_thumbnail_id', 'meta_value' => (string) $thumbnail]);
        }
    }

    private function find(int $id): Post
    {
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    public function test_thumbnail_size_and_image(): void
    {
        $post = $this->find(1);
        $thumbnail = $post->thumbnail;

        $this->assertInstanceOf(ThumbnailMeta::class, $thumbnail);
        $this->assertInstanceOf(Attachment::class, $thumbnail->attachment);
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $post->image);

        $medium = $thumbnail->size(ThumbnailMeta::SIZE_MEDIUM);
        $this->assertInstanceOf(ImageSize::class, $medium);
        $this->assertSame(self::BASE.'2024/05/photo-300x200.jpg', $medium->url);
        $this->assertSame('full', $thumbnail->size(ThumbnailMeta::SIZE_LARGE)?->name);
        $this->assertSame(['thumbnail', 'medium', 'full'], array_keys($thumbnail->sizes()));
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $thumbnail->url());
        $this->assertSame(self::BASE.'2024/05/photo-150x150.jpg', $thumbnail->url('thumbnail'));
        $this->assertSame(
            self::BASE.'2024/05/photo-300x200.jpg 300w, '.self::BASE.'2024/05/photo.jpg 1200w',
            $thumbnail->srcset()
        );
        $this->assertSame(self::BASE.'2024/05/photo.jpg', (string) $thumbnail);
        $this->assertSame(
            ['thumbnail', 'medium', 'medium_large', 'large', 'full'],
            [ThumbnailMeta::SIZE_THUMBNAIL, ThumbnailMeta::SIZE_MEDIUM, ThumbnailMeta::SIZE_MEDIUM_LARGE, ThumbnailMeta::SIZE_LARGE, ThumbnailMeta::SIZE_FULL]
        );
    }

    public function test_post_without_thumbnail(): void
    {
        $post = $this->find(2);

        $this->assertNull($post->thumbnail);
        $this->assertNull($post->image);
    }

    public function test_deleted_attachment_is_safe(): void
    {
        $this->db()->table('posts')->where('ID', 10)->delete();

        $post = $this->find(1);
        $thumbnail = $post->thumbnail;

        $this->assertInstanceOf(ThumbnailMeta::class, $thumbnail);
        $this->assertNull($thumbnail->attachment);
        $this->assertNull($post->image);
        $this->assertNull($thumbnail->size());
        $this->assertNull($thumbnail->size('medium'));
        $this->assertSame([], $thumbnail->sizes());
        $this->assertNull($thumbnail->url());
        $this->assertSame('', $thumbnail->srcset());
        $this->assertSame('', (string) $thumbnail);

        $eager = Post::query()->withThumbnail()->find(1);
        $this->assertInstanceOf(Post::class, $eager);
        $this->assertNull($eager->image);
    }

    public function test_url_is_null_when_the_attachment_has_no_url(): void
    {
        $this->db()->table('posts')->insert(['ID' => 11, 'post_type' => 'attachment', 'post_mime_type' => 'image/png', 'guid' => '']);
        $this->post(3, 11);

        $post = $this->find(3);

        $this->assertNull($post->thumbnail?->url());
        $this->assertNull($post->thumbnail?->url('medium'));
        $this->assertNull($post->image);
    }

    public function test_set_thumbnail_throws_when_a_model_event_cancels_it(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (): bool => false);
        $post = $this->find(2);

        $this->expectException(RuntimeException::class);

        try {
            $post->setThumbnail(10);
        } finally {
            $this->assertSame(0, $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->count());
        }
    }

    public function test_set_and_remove_thumbnail(): void
    {
        $this->attachment(12, '2024/06/other.jpg');
        $post = $this->find(2);
        $this->assertNull($post->thumbnail);

        $post->setThumbnail(10);
        $this->assertSame('10', $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->value('meta_value'));
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $post->image);

        $other = Attachment::query()->find(12);
        $this->assertInstanceOf(Attachment::class, $other);
        $post->setThumbnail($other);
        $this->assertSame(1, $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->count());
        $this->assertSame('12', $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->value('meta_value'));
        $this->assertSame(self::BASE.'2024/06/other.jpg', $post->image);

        $post->removeThumbnail();
        $this->assertSame(0, $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->count());
        $this->assertNull($post->thumbnail);
        $this->assertNull($post->image);

        foreach ([0, -1, new Attachment] as $invalid) {
            try {
                $post->setThumbnail($invalid);
                $this->fail('setThumbnail() accepted an invalid attachment.');
            } catch (InvalidArgumentException) {
                $this->assertSame(0, $this->db()->table('postmeta')->where('post_id', 2)->where('meta_key', '_thumbnail_id')->count());
            }
        }
    }

    /**
     * @return array{int, int}
     */
    private function countWithThumbnail(int $posts): array
    {
        for ($i = 0; $i < $posts; $i++) {
            $attachment = 1000 + $i;
            $this->attachment($attachment, "2024/05/p$attachment.jpg");
            $this->post(100 + $i, $attachment);
        }

        UploadUrl::flush();
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        /** @var array<int, Post> $loaded */
        $loaded = Post::query()->withThumbnail()->type('post')->where('ID', '>=', 100)->orderBy('ID')->get()->all();
        $this->assertCount($posts, $loaded);
        $afterLoad = count($this->db()->getQueryLog());

        foreach ($loaded as $post) {
            $attachment = 1000 + (int) $post->ID - 100;
            $this->assertSame(self::BASE."2024/05/p$attachment.jpg", $post->image);
            $this->assertSame(300, $post->thumbnail?->size('medium')?->width);
            $this->assertNotSame('', $post->thumbnail?->srcset());
            $this->assertSame("Alt $attachment", $post->thumbnail?->attachment?->alt);
        }

        $total = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();
        $this->db()->table('postmeta')->where('post_id', '>=', 100)->delete();
        $this->db()->table('posts')->where('ID', '>=', 100)->delete();

        return [$afterLoad, $total];
    }

    public function test_with_thumbnail_query_count_is_constant(): void
    {
        [$loadFive, $totalFive] = $this->countWithThumbnail(5);
        [$loadTwenty, $totalTwenty] = $this->countWithThumbnail(20);

        // Posts, thumbnail meta, attachments, attachment meta; then the site options once.
        $this->assertSame(4, $loadFive);
        $this->assertSame(5, $totalFive);
        $this->assertSame($loadFive, $loadTwenty);
        $this->assertSame($totalFive, $totalTwenty);
    }

    private function countWithThumbnailRelation(int $posts): int
    {
        for ($i = 0; $i < $posts; $i++) {
            $attachment = 1000 + $i;
            $this->attachment($attachment, "2024/05/p$attachment.jpg");
            $this->post(100 + $i, $attachment);
        }

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        /** @var array<int, Post> $loaded */
        $loaded = Post::query()->with('thumbnail')->type('post')->where('ID', '>=', 100)->get()->all();
        $this->assertCount($posts, $loaded);

        foreach ($loaded as $post) {
            $this->assertInstanceOf(Attachment::class, $post->thumbnail?->attachment);
        }

        $count = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();
        $this->db()->table('postmeta')->where('post_id', '>=', 100)->delete();
        $this->db()->table('posts')->where('ID', '>=', 100)->delete();

        return $count;
    }

    public function test_with_thumbnail_relation_loads_the_attachments_too(): void
    {
        // Posts, thumbnail meta, attachments: the attachment comes with the thumbnail.
        $this->assertSame(3, $this->countWithThumbnailRelation(5));
        $this->assertSame(3, $this->countWithThumbnailRelation(20));
    }

    public function test_with_thumbnail_works_on_a_nested_constraint(): void
    {
        $post = Post::query()
            ->with(['thumbnail.attachment' => static function ($relation): void {
                $relation->withMedia();
            }])
            ->find(1);

        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame(self::BASE.'2024/05/photo.jpg', $post->image);
    }

    public function test_image_is_not_appended(): void
    {
        $post = $this->find(1);

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        $array = $post->toArray();

        $this->assertArrayNotHasKey('image', $array);
        $this->assertArrayNotHasKey('thumbnail', $array);
        $this->assertSame([], $this->db()->getQueryLog());

        $this->assertSame(self::BASE.'2024/05/photo.jpg', $post->append('image')->toArray()['image']);
    }

    public function test_sizes_is_a_method_not_a_property(): void
    {
        $attachment = Attachment::query()->find(10);
        $this->assertInstanceOf(Attachment::class, $attachment);

        $this->expectException(\LogicException::class);
        $attachment->sizes;
    }
}
