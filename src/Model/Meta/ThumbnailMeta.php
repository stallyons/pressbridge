<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Media\ImageSize;
use Stallyons\PressBridge\Model\Attachment;

/**
 * The featured image row of a post (meta _thumbnail_id). Its methods read
 * the attachment it points to; when that attachment no longer exists they
 * return null, [] or '' instead of throwing.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read Attachment|null $attachment
 */
class ThumbnailMeta extends PostMeta
{
    public const SIZE_THUMBNAIL = 'thumbnail';

    public const SIZE_MEDIUM = 'medium';

    public const SIZE_MEDIUM_LARGE = 'medium_large';

    public const SIZE_LARGE = 'large';

    public const SIZE_FULL = 'full';

    /**
     * The attachment is loaded with the row, so with('thumbnail') needs no
     * query per post for it.
     *
     * @var list<string>
     */
    protected $with = ['attachment'];

    /**
     * The attachment whose ID is the meta value.
     *
     * @return BelongsTo<Attachment, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'meta_value', 'ID');
    }

    /**
     * A named size of the image (the original when the size is not
     * recorded), or null when the attachment is gone.
     */
    public function size(string $name = self::SIZE_FULL): ?ImageSize
    {
        return $this->image()?->size($name);
    }

    /**
     * Every size of the image, "full" last; [] when the attachment is gone.
     *
     * @return array<string, ImageSize>
     */
    public function sizes(): array
    {
        return $this->image()?->sizes() ?? [];
    }

    /**
     * The URL of a size of the image, or null when there is none.
     */
    public function url(string $name = self::SIZE_FULL): ?string
    {
        $attachment = $this->image();

        if ($attachment === null) {
            return null;
        }

        $url = $name === self::SIZE_FULL ? $attachment->url : $attachment->size($name)->url;

        return $url === null || $url === '' ? null : $url;
    }

    /**
     * The srcset of the image, or '' when the attachment is gone.
     */
    public function srcset(string $name = self::SIZE_FULL): string
    {
        return $this->image()?->srcset($name) ?? '';
    }

    /**
     * The full image URL, or '' when there is none.
     */
    public function __toString(): string
    {
        return $this->url() ?? '';
    }

    private function image(): ?Attachment
    {
        $attachment = $this->getRelationValue('attachment');

        return $attachment instanceof Attachment ? $attachment : null;
    }
}
