<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Field;

use Stallyons\PressBridge\Model\Attachment;

/**
 * Reads the attachment details the image and file values copy.
 *
 * @internal
 */
final class AttachmentDetails
{
    /**
     * A column of the attachment row as a string, or null when it is missing.
     */
    public static function column(Attachment $attachment, string $column): ?string
    {
        $value = $attachment->getAttributes()[$column] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * The file name without folders: from _wp_attached_file, else from the
     * metadata "file", else null.
     */
    public static function filename(Attachment $attachment): ?string
    {
        $file = $attachment->getRawMeta('_wp_attached_file');

        if (! is_string($file) || trim($file) === '') {
            $file = $attachment->metadata()['file'] ?? null;
        }

        return is_string($file) && trim($file) !== '' ? basename(trim($file)) : null;
    }

    /**
     * A width or height as an int, or null when it is not a number.
     */
    public static function dimension(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
