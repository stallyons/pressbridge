---
title: Media
description: Read featured images, attachments, image sizes and srcset, and serve uploads from a CDN with PressBridge.
---

# Media

[Back to the docs index](../index.md)

Featured images, attachments, image sizes and upload URLs.

## Media

```php
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\ThumbnailMeta;

$post = Post::find(1);

$post->image;                                   // full URL of the featured image, or null
$post->thumbnail?->size(ThumbnailMeta::SIZE_MEDIUM)?->url;
$post->thumbnail?->url('large');                // URL of one size, or null
$post->thumbnail?->srcset();                    // "https://.../photo-300x200.jpg 300w, ..."

$photo = Attachment::find(10);
$photo->url;                                    // https://example.com/wp-content/uploads/2024/05/photo.jpg
$photo->alt;                                    // alt text, or null
$photo->size('medium');                         // ImageSize: url, width, height, mime_type, file
$photo->sizes();                                // every size, "full" last
$photo->srcset('large');                        // sizes with the same aspect ratio
$photo->isImage();

$post->setThumbnail($photo);                    // or an attachment ID
$post->removeThumbnail();
```

- `size()` always returns an `ImageSize`. A size the image does not have falls back to the original, whose `name` is `full`. `ImageSize` also reads as an array (`$size['url']`, `$size['mime-type']`), casts to its URL and serializes with `toArray()` / JSON.
- `size()`, `sizes()` and `srcset()` are methods: `$photo->sizes` (property access) throws.
- `(string) $post->thumbnail` gives the full URL (`''` when there is none), as in Corcel.
- `setThumbnail()` stores the ID as given; it does not check that the attachment exists.
- On a featured image whose attachment was deleted, `size()` and `url()` return null, `sizes()` returns `[]`, `srcset()` returns `''` and `$post->image` is null. Nothing throws.
- The attachment URL is built from `_wp_attached_file` and the site's upload settings (`siteurl`, `upload_path`, `upload_url_path`), not from `guid`. The `guid` is used only when no file is recorded. A file stored as a full URL (by offload plugins) is used as it is.
- `alt` is an accessor. To query or eager-load it, use the meta key: `Attachment::hasMeta('_wp_attachment_image_alt')`, `withMeta('_wp_attachment_image_alt')`.
- `$post->image` is not part of `toArray()` / JSON, so serializing posts never queries their thumbnails. Add it yourself with `$post->append('image')` or `setAppends()` when you need it.
- An attachment's `toArray()` / JSON adds `title`, `url`, `type`, `description`, `caption` and `alt` to its columns (Corcel's fields).

### Eager loading media

```php
Post::withThumbnail()->get();                   // featured images and their media meta, in 3 extra queries
Post::with('thumbnail')->get();                 // featured images and their attachments, in 2 extra queries
Attachment::withMedia()->get();                 // only the meta the media helpers read
```

- With `withThumbnail()`, reading `image`, `size()`, `sizes()`, `srcset()` and `alt` across the whole result costs no further queries, apart from one read of the site options per connection.
- `with('thumbnail')` also loads each attachment (as in Corcel), but not the attachment's meta: reading `image` or `size()` then makes one meta query per post. Use `withThumbnail()` for lists.
- Without either, each post loads its thumbnail when first read.

### Upload base URL (CDN)

```php
// config/pressbridge.php
'media' => [
    'base_url' => 'https://cdn.example.com/uploads',              // every connection
    // 'base_url' => ['wordpress' => 'https://cdn.a', 'shop' => 'https://cdn.b'],
],
```

```php
// Without Laravel (or to override the config)
Attachment::useUploadBaseUrl('https://cdn.example.com/uploads');           // every connection
Attachment::useUploadBaseUrl('https://cdn.b', 'shop');                      // one connection
Attachment::useUploadBaseUrl(null);                                         // clear
```

- When a base URL is set, the site options are never read.
- Otherwise the options are read once per connection and table prefix, and kept for the life of the process. A long-running worker (queue worker, Octane) that must see a changed upload setting calls `Stallyons\PressBridge\Media\UploadUrl::flush()`.
- The options are read with the model's table prefix, so a model with `$tablePrefix = 'wp_2_'` (or `setTablePrefix('wp_2_')`) reads site 2's `siteurl`.
- Multisite: per-site upload folders (`uploads/sites/<id>`) are not resolved yet. Point `media.base_url` at each site's connection for now.
