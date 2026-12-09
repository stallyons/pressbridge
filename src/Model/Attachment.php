<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Stallyons\PressBridge\Media\ImageSize;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Support\Serialization;

/**
 * A WordPress attachment (post type "attachment"): its file URL, image
 * sizes, srcset, alt text, caption and description.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string|null $url
 * @property-read string|null $alt
 * @property string $caption
 * @property string $description
 */
class Attachment extends Post
{
    /** The meta keys the media methods read. */
    public const MEDIA_META_KEYS = ['_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_image_alt'];

    private const FULL = 'full';

    /** @var string|null */
    protected $postType = 'attachment';

    /**
     * The last stored metadata value read and its parsed array, so the
     * size methods parse it once per value.
     *
     * @var array{0: mixed, 1: array<array-key, mixed>}|null
     */
    private ?array $parsedMetadata = null;

    /**
     * The attachment fields toArray() adds (Corcel's list; it replaces Post's).
     *
     * @var list<string>
     */
    protected $appends = ['title', 'url', 'type', 'description', 'caption', 'alt'];

    /** @var array<string, string> */
    protected static $aliases = [
        'title' => 'post_title',
        'type' => 'post_mime_type',
        'description' => 'post_content',
        'caption' => 'post_excerpt',
    ];

    /**
     * Set the uploads base URL (a CDN, for example) without Laravel config.
     * A null connection applies to every connection; a null URL clears it.
     */
    public static function useUploadBaseUrl(?string $url, ?string $connection = null): void
    {
        UploadUrl::override($url, $connection);
    }

    /**
     * Eager-loads only the media meta keys, so URLs, sizes and alt text of
     * the whole result need no further meta queries.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithMedia(Builder $query): Builder
    {
        $this->scopeWithMeta($query, self::MEDIA_META_KEYS);

        return $query;
    }

    /**
     * The public URL of the file; the guid when no file is recorded; null
     * when neither is known.
     */
    public function getUrlAttribute(): ?string
    {
        $file = $this->attachedFile();

        if ($file !== '') {
            return UploadUrl::for($this, $file);
        }

        $guid = $this->attributes['guid'] ?? null;

        return is_string($guid) && $guid !== '' ? $guid : null;
    }

    /**
     * The alt text (meta _wp_attachment_image_alt), or null.
     */
    public function getAltAttribute(): ?string
    {
        $alt = $this->getMeta('_wp_attachment_image_alt');

        return is_scalar($alt) ? (string) $alt : null;
    }

    /**
     * The stored attachment metadata, or [] when missing or not an array.
     *
     * @return array<array-key, mixed>
     */
    public function metadata(): array
    {
        $meta = $this->getRelationValue('meta');
        $raw = $meta instanceof MetaCollection ? $meta->storedValue('_wp_attachment_metadata') : null;

        if ($this->parsedMetadata === null || $this->parsedMetadata[0] !== $raw) {
            $metadata = is_string($raw) ? Serialization::maybeUnserialize($raw) : $raw;
            $this->parsedMetadata = [$raw, is_array($metadata) ? $metadata : []];
        }

        return $this->parsedMetadata[1];
    }

    /**
     * A named image size, or the original file ("full") when the size is
     * not recorded. Names compare exactly.
     */
    public function size(string $name = self::FULL): ImageSize
    {
        if ($name !== self::FULL) {
            $size = $this->recordedSizes()[$name] ?? null;

            if ($size !== null) {
                return $size;
            }
        }

        return $this->fullSize();
    }

    /**
     * Every recorded size in stored order, then "full".
     *
     * @return array<string, ImageSize>
     */
    public function sizes(): array
    {
        $sizes = $this->recordedSizes();
        $sizes[self::FULL] = $this->fullSize();

        return $sizes;
    }

    /**
     * A srcset of the sizes with the same aspect ratio (within 1%) as the
     * given size, or '' when fewer than two such sizes exist.
     */
    public function srcset(string $name = self::FULL): string
    {
        $reference = $this->size($name);
        $width = $reference->width;
        $height = $reference->height;

        if ($width === null || $height === null || $width <= 0 || $height <= 0) {
            return '';
        }

        $ratio = $width / $height;
        $candidates = [];

        foreach ($this->sizes() as $size) {
            $w = $size->width;
            $h = $size->height;

            if ($size->url === '' || $w === null || $h === null || $w <= 0 || $h <= 0 || isset($candidates[$w])) {
                continue;
            }

            if (abs($w / $h - $ratio) <= 0.01 * $ratio) {
                $candidates[$w] = $size->url.' '.$w.'w';
            }
        }

        if (count($candidates) < 2) {
            return '';
        }

        ksort($candidates);

        return implode(', ', $candidates);
    }

    /**
     * Whether the attachment's MIME type is an image/* type.
     */
    public function isImage(): bool
    {
        return str_starts_with($this->mimeType() ?? '', 'image/');
    }

    /**
     * The recorded sizes that name a file, keyed by size name.
     *
     * @return array<string, ImageSize>
     */
    private function recordedSizes(): array
    {
        $sizes = $this->metadata()['sizes'] ?? null;

        if (! is_array($sizes)) {
            return [];
        }

        $folder = $this->sizesFolder();
        $found = [];

        foreach ($sizes as $name => $entry) {
            $name = (string) $name;

            if ($name === self::FULL || ! is_array($entry) || ! is_string($entry['file'] ?? null) || $entry['file'] === '') {
                continue;
            }

            $file = $folder.$entry['file'];
            $mime = $entry['mime-type'] ?? null;

            $found[$name] = new ImageSize(
                $name,
                UploadUrl::for($this, $file),
                $file,
                self::dimension($entry['width'] ?? null),
                self::dimension($entry['height'] ?? null),
                is_string($mime) && $mime !== '' ? $mime : $this->mimeType(),
            );
        }

        return $found;
    }

    /**
     * The folder the size files sit in: that of _wp_attached_file, or of
     * the metadata "file" when no attached file is recorded.
     */
    private function sizesFolder(): string
    {
        $path = $this->attachedFile();

        if ($path === '') {
            $file = $this->metadata()['file'] ?? null;
            $path = is_string($file) ? trim($file) : '';
        }

        $slash = strrpos($path, '/');

        return $slash === false ? '' : substr($path, 0, $slash + 1);
    }

    private function fullSize(): ImageSize
    {
        $metadata = $this->metadata();

        return new ImageSize(
            self::FULL,
            $this->getUrlAttribute() ?? '',
            $this->attachedFile(),
            self::dimension($metadata['width'] ?? null),
            self::dimension($metadata['height'] ?? null),
            $this->mimeType(),
        );
    }

    private function attachedFile(): string
    {
        $file = $this->getMeta('_wp_attached_file');

        return is_string($file) ? trim($file) : '';
    }

    private function mimeType(): ?string
    {
        $mime = $this->attributes['post_mime_type'] ?? null;

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    private static function dimension(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
