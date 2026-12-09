<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Media;

use ArrayAccess;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use LogicException;

/**
 * One rendition of an image attachment: where it is and how big it is.
 *
 * @property-read string $name
 * @property-read string $url
 * @property-read string $file
 * @property-read int|null $width
 * @property-read int|null $height
 * @property-read string|null $mime_type
 *
 * @implements ArrayAccess<mixed, mixed>
 * @implements Arrayable<string, mixed>
 */
final class ImageSize implements Arrayable, ArrayAccess, JsonSerializable
{
    /**
     * Built by Attachment::size() and sizes(); you receive these, you don't
     * usually make them.
     *
     * @param  string  $name  the size name, such as "medium" or "full"
     * @param  string  $url  the public URL of the file
     * @param  string  $file  the file as recorded in the attachment metadata
     * @param  string|null  $mimeType  the rendition's MIME type, else the attachment's
     */
    public function __construct(
        private string $name,
        private string $url,
        private string $file,
        private ?int $width,
        private ?int $height,
        private ?string $mimeType,
    ) {}

    /**
     * @return array{name: string, url: string, file: string, width: int|null, height: int|null, mime_type: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'url' => $this->url,
            'file' => $this->file,
            'width' => $this->width,
            'height' => $this->height,
            'mime_type' => $this->mimeType,
        ];
    }

    /**
     * @return array{name: string, url: string, file: string, width: int|null, height: int|null, mime_type: string|null}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->url;
    }

    public function __get(string $key): mixed
    {
        return $this->toArray()[$this->normalize($key)] ?? null;
    }

    public function __isset(string $key): bool
    {
        return isset($this->toArray()[$this->normalize($key)]);
    }

    public function __set(string $key, mixed $value): void
    {
        throw new LogicException('An ImageSize is read-only.');
    }

    /**
     * Whether a field is set; "mime-type" is accepted for mime_type.
     */
    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && $this->__isset($offset);
    }

    /**
     * A field by name (url, width...), "mime-type" included, or null.
     */
    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? $this->__get($offset) : null;
    }

    /**
     * Always throws: an image size is read-only.
     *
     * @throws LogicException
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('An ImageSize is read-only.');
    }

    /**
     * Always throws: an image size is read-only.
     *
     * @throws LogicException
     */
    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('An ImageSize is read-only.');
    }

    private function normalize(string $key): string
    {
        return $key === 'mime-type' ? 'mime_type' : $key;
    }
}
