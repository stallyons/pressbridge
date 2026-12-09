<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The image and file values built from an attachment in memory.
 */
class ImageTest extends TestCase
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private static function attachment(?array $metadata, string $mime = 'image/jpeg'): Attachment
    {
        $attachment = new Attachment;
        $attachment->setRawAttributes([
            'ID' => 10,
            'post_type' => 'attachment',
            'post_title' => 'Photo',
            'post_content' => 'A description',
            'post_excerpt' => 'A caption',
            'post_mime_type' => $mime,
            'guid' => 'https://example.com/wp-content/uploads/2026/01/photo.jpg',
        ], true);

        $rows = [self::meta('_wp_attached_file', '2026/01/photo.jpg')];
        if ($metadata !== null) {
            $rows[] = self::meta('_wp_attachment_metadata', serialize($metadata));
        }
        $attachment->setRelation('meta', new MetaCollection($rows));

        return $attachment;
    }

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }

    /** @return array<string, mixed> */
    private static function metadata(): array
    {
        return [
            'width' => 1200,
            'height' => 800,
            'file' => '2026/01/photo.jpg',
            'sizes' => [
                'thumbnail' => ['file' => 'photo-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg'],
                'medium' => ['file' => 'photo-300x200.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg'],
            ],
        ];
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_image_properties(): void
    {
        $attachment = self::attachment(self::metadata());
        $image = new Image($attachment);

        $this->assertSame($attachment, $image->attachment);
        $this->assertSame('https://example.com/wp-content/uploads/2026/01/photo.jpg', $image->url);
        $this->assertSame(1200, $image->width);
        $this->assertSame(800, $image->height);
        $this->assertSame('photo.jpg', $image->filename);
        $this->assertSame('A description', $image->description);
        $this->assertSame('image/jpeg', $image->mime_type);
        $this->assertSame($image->url, (string) $image);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_sizes(): void
    {
        $image = new Image(self::attachment(self::metadata()));

        $medium = $image->size('medium');
        $this->assertNotSame($image, $medium);
        $this->assertSame('https://example.com/wp-content/uploads/2026/01/photo-300x200.jpg', $medium->url);
        $this->assertSame(300, $medium->width);
        $this->assertSame(200, $medium->height);
        $this->assertSame('photo-300x200.jpg', $medium->filename);
        $this->assertSame('image/jpeg', $medium->mime_type);
        $this->assertSame($image->attachment, $medium->attachment);

        // An unknown size gives the thumbnail, unless the original is asked for.
        $this->assertSame(150, $image->size('huge')->width);
        $this->assertSame($image, $image->size('huge', true));

        // Without recorded sizes, every size is the image itself.
        $plain = new Image(self::attachment(['width' => 2, 'height' => 2]));
        $this->assertSame($plain, $plain->size('medium'));
        $this->assertSame($plain, $plain->size('medium', true));

        $broken = new Image(self::attachment(null));
        $this->assertNull($broken->width);
        $this->assertSame($broken, $broken->size('medium'));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_file_properties(): void
    {
        $attachment = self::attachment(null, 'application/pdf');
        $file = new File($attachment);

        $this->assertSame($attachment, $file->attachment);
        $this->assertSame('https://example.com/wp-content/uploads/2026/01/photo.jpg', $file->url);
        $this->assertSame('Photo', $file->title);
        $this->assertSame('photo.jpg', $file->filename);
        $this->assertSame('A description', $file->description);
        $this->assertSame('A caption', $file->caption);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame($file->url, (string) $file);
    }
}
