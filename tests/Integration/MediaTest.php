<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;

class MediaTest extends IntegrationTestCase
{
    private const PIXEL_URL = 'http://pressbridge.test/wp-content/uploads/pb-pixel.png';

    private bool $connected = false;

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        UploadUrl::override(null);
        UploadUrl::flush();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
        $this->db()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Post::clearRegisteredPostTypes();
        UploadUrl::override(null);
        UploadUrl::flush();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    private function featuredPostId(): int
    {
        return (int) $this->db()->table('postmeta')->where('meta_key', '_thumbnail_id')->orderBy('post_id')->value('post_id');
    }

    private function pixelId(): int
    {
        return (int) $this->db()->table('postmeta')->where('meta_key', '_thumbnail_id')->orderBy('post_id')->value('meta_value');
    }

    public function test_featured_image_url_and_size(): void
    {
        $post = Post::query()->find($this->featuredPostId());
        $this->assertInstanceOf(Post::class, $post);

        $this->assertSame(self::PIXEL_URL, $post->image);

        $attachment = $post->thumbnail?->attachment;
        $this->assertInstanceOf(Attachment::class, $attachment);
        $this->assertSame($this->pixelId(), (int) $attachment->ID);
        $this->assertSame(self::PIXEL_URL, $attachment->url);

        $size = $post->thumbnail?->size('thumbnail');
        $this->assertNotNull($size);
        $this->assertSame('full', $size->name);
        $this->assertSame(self::PIXEL_URL, $size->url);
        $this->assertSame('pb-pixel.png', $size->file);
        $this->assertSame(1, $size->width);
        $this->assertSame(1, $size->height);
        $this->assertSame('image/png', $size->mime_type);
    }

    private function countWithThumbnail(int $limit): int
    {
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();

        /** @var array<int, Post> $posts */
        $posts = Post::query()->withThumbnail()->type('post')->orderByDesc('ID')->limit($limit)->get()->all();

        foreach ($posts as $post) {
            $post->image;
            $post->thumbnail?->size('thumbnail');
            $post->thumbnail?->srcset();
            $post->thumbnail?->attachment?->alt;
        }

        $count = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        return $count;
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_with_thumbnail_query_count_does_not_grow(): void
    {
        $pixel = (string) $this->pixelId();
        $ids = [];

        for ($n = 1; $n <= 10; $n++) {
            $id = $this->db()->table('posts')->insertGetId([
                'post_author' => 1,
                'post_date' => '2026-01-01 00:00:00',
                'post_date_gmt' => '2026-01-01 00:00:00',
                'post_modified' => '2026-01-01 00:00:00',
                'post_modified_gmt' => '2026-01-01 00:00:00',
                'post_content' => '',
                'post_title' => 'Media '.$n,
                'post_excerpt' => '',
                'post_status' => 'publish',
                'post_type' => 'post',
                'post_name' => 'pb-media-'.$n,
                'to_ping' => '',
                'pinged' => '',
                'post_content_filtered' => '',
            ]);
            $ids[] = $id;
            $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => '_thumbnail_id', 'meta_value' => $pixel]);
        }

        $all = (int) $this->db()->table('posts')->where('post_type', 'post')->count();
        $this->assertGreaterThan(10, $all);

        // Warm the memoized site options so both counts measure the same work.
        $this->countWithThumbnail(1);

        $few = $this->countWithThumbnail(2);
        $every = $this->countWithThumbnail($all);

        // Posts, thumbnail meta, attachments, attachment meta.
        $this->assertSame(4, $few);
        $this->assertSame($few, $every);

        $last = Post::query()->withThumbnail()->find(end($ids));
        $this->assertInstanceOf(Post::class, $last);
        $this->assertSame(self::PIXEL_URL, $last->image);
    }
}
