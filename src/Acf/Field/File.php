<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Field;

use Stallyons\PressBridge\Model\Attachment;

/**
 * The value of an ACF file field: the attachment it points to and the
 * details Corcel's File field had. Casting it to a string gives the URL.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class File
{
    /** The attachment's URL as WordPress recorded it (its guid). */
    public ?string $url;

    /** The attachment's title. */
    public ?string $title;

    /** The file name, without folders. */
    public ?string $filename;

    /** The attachment's description (its content). */
    public ?string $description;

    /** The attachment's caption (its excerpt). */
    public ?string $caption;

    /** The file's MIME type. */
    public ?string $mime_type;

    /** The attachment the field points to. */
    public Attachment $attachment;

    /**
     * The file value of this attachment.
     */
    public function __construct(Attachment $attachment)
    {
        $this->attachment = $attachment;
        $this->url = AttachmentDetails::column($attachment, 'guid');
        $this->title = AttachmentDetails::column($attachment, 'post_title');
        $this->filename = AttachmentDetails::filename($attachment);
        $this->description = AttachmentDetails::column($attachment, 'post_content');
        $this->caption = AttachmentDetails::column($attachment, 'post_excerpt');
        $this->mime_type = AttachmentDetails::column($attachment, 'post_mime_type');
    }

    /**
     * The URL, or '' when the attachment has none.
     */
    public function __toString(): string
    {
        return $this->url ?? '';
    }
}
