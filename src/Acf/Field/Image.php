<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Field;

use Stallyons\PressBridge\Model\Attachment;

/**
 * The value of an ACF image field: the attachment it points to and the
 * details Corcel's Image field had, plus its recorded sizes through size().
 * Casting it to a string gives the URL.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class Image
{
    private const THUMBNAIL = 'thumbnail';

    /** The image's URL as WordPress recorded it (its guid). */
    public ?string $url;

    /** The width in pixels, from the attachment metadata. */
    public ?int $width;

    /** The height in pixels, from the attachment metadata. */
    public ?int $height;

    /** The file name, without folders. */
    public ?string $filename;

    /** The attachment's description (its content). */
    public ?string $description;

    /** The image's MIME type. */
    public ?string $mime_type;

    /** The attachment the field points to. */
    public Attachment $attachment;

    /**
     * The image value of this attachment.
     */
    public function __construct(Attachment $attachment)
    {
        $metadata = $attachment->metadata();

        $this->attachment = $attachment;
        $this->url = AttachmentDetails::column($attachment, 'guid');
        $this->width = AttachmentDetails::dimension($metadata['width'] ?? null);
        $this->height = AttachmentDetails::dimension($metadata['height'] ?? null);
        $this->filename = AttachmentDetails::filename($attachment);
        $this->description = AttachmentDetails::column($attachment, 'post_content');
        $this->mime_type = AttachmentDetails::column($attachment, 'post_mime_type');
    }

    /**
     * The image at a size recorded in the attachment metadata ("medium",
     * "large", ...). An unknown size gives the thumbnail, or this image when
     * $useOriginalFallback is true (Corcel's rule). Without recorded sizes,
     * every size is this image.
     */
    public function size(string $size, bool $useOriginalFallback = false): self
    {
        $sizes = $this->attachment->metadata()['sizes'] ?? null;

        if (! is_array($sizes)) {
            return $this;
        }

        $entry = self::entry($sizes[$size] ?? null);

        if ($entry === null) {
            $entry = $useOriginalFallback ? null : self::entry($sizes[self::THUMBNAIL] ?? null);
        }

        return $entry === null ? $this : $this->sized($entry);
    }

    /**
     * The URL, or '' when the attachment has none.
     */
    public function __toString(): string
    {
        return $this->url ?? '';
    }

    /**
     * A recorded size that names a file, or null.
     *
     * @return array<array-key, mixed>|null
     */
    private static function entry(mixed $entry): ?array
    {
        return is_array($entry) && is_string($entry['file'] ?? null) && $entry['file'] !== '' ? $entry : null;
    }

    /**
     * A copy of this image at a recorded size: the size file sits in the
     * folder of the original.
     *
     * @param  array<array-key, mixed>  $entry
     */
    private function sized(array $entry): self
    {
        $file = basename((string) $entry['file']);
        $mime = $entry['mime-type'] ?? null;

        $image = clone $this;
        $image->url = $this->url === null ? null : self::folder($this->url).$file;
        $image->width = AttachmentDetails::dimension($entry['width'] ?? null);
        $image->height = AttachmentDetails::dimension($entry['height'] ?? null);
        $image->filename = $file;
        $image->mime_type = is_string($mime) && $mime !== '' ? $mime : $this->mime_type;

        return $image;
    }

    /**
     * The URL up to and including its last slash.
     */
    private static function folder(string $url): string
    {
        $slash = strrpos($url, '/');

        return $slash === false ? '' : substr($url, 0, $slash + 1);
    }
}
