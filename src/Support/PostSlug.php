<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Support\Str;
use Stallyons\PressBridge\Model\Post;

/**
 * Slugs and GUIDs for new posts: the slug a title gives, the first free slug
 * within a post type, and the default GUID of a saved post.
 *
 * The slug rule is the one term slugs use, duplicated here until both are
 * merged into one helper.
 *
 * @internal
 */
final class PostSlug
{
    /** The length of the posts.post_name column (varchar(200) from WordPress 4.4 to 7.1). */
    private const SLUG_LENGTH = 200;

    /**
     * The slug for a title. HTML tags are removed first. A title in Latin
     * script uses Str::slug ("Café News" -> "cafe-news"). A title with
     * letters of other scripts keeps them, URL-encoded and lowercase
     * ("خبر" -> "%d8%ae%d8%a8%d8%b1"). A title that leaves nothing either way
     * (only symbols) is URL-encoded as it is, with whitespace turned into "-".
     * The result is cut to 200 characters at a character boundary.
     */
    public static function fromTitle(string $title): string
    {
        $name = trim(strip_tags($title));

        if (preg_match('/[^\p{Latin}\P{L}]/u', $name) !== 1) {
            // "@" is dropped, not spelled "at". Str::slug's $dictionary
            // parameter is missing from early illuminate 9 releases, so the
            // sign is removed before slugging.
            $slug = Str::slug(str_replace('@', '', $name));

            if ($slug !== '') {
                return self::fit($slug, self::SLUG_LENGTH);
            }
        }

        $slug = (string) preg_replace('/[^\p{L}\p{M}\p{N}\s-]+/u', '', mb_strtolower($name));
        $slug = trim((string) preg_replace('/[\s-]+/u', '-', $slug), '-');

        if ($slug === '') {
            $slug = (string) preg_replace('/\s+/u', '-', $name);
        }

        return self::fit(strtolower(rawurlencode($slug)), self::SLUG_LENGTH);
    }

    /**
     * The slug, or the slug with -2, -3... : the first one that no other post
     * of the same post type has. The post's own row is ignored.
     */
    public static function unique(Post $post, string $slug): string
    {
        $type = (string) $post->getAttribute('post_type');
        $candidate = self::fit($slug, self::SLUG_LENGTH);

        for ($n = 2; self::taken($post, $type, $candidate); $n++) {
            $suffix = '-'.$n;
            $candidate = self::fit($slug, self::SLUG_LENGTH - strlen($suffix)).$suffix;
        }

        return $candidate;
    }

    /**
     * The default GUID of a saved post, from the site's home URL.
     */
    public static function guid(Post $post, string $home): string
    {
        $home = rtrim($home, '/');
        $id = (int) $post->getKey();
        $type = (string) $post->getAttribute('post_type');

        return match ($type) {
            'post' => "{$home}/?p={$id}",
            'page' => "{$home}/?page_id={$id}",
            'attachment' => "{$home}/?attachment_id={$id}",
            default => "{$home}/?post_type={$type}&p={$id}",
        };
    }

    private static function taken(Post $post, string $type, string $slug): bool
    {
        $query = $post->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from('posts')
            ->where('post_type', $type)
            ->where('post_name', $slug);

        if (is_numeric($post->getKey())) {
            $query->where('ID', '!=', (int) $post->getKey());
        }

        return $query->exists();
    }

    /**
     * The slug cut to at most $length bytes, at a character boundary, so a
     * URL-encoded character (%d8%ae) is never split.
     */
    private static function fit(string $slug, int $length): string
    {
        if (strlen($slug) <= $length) {
            return $slug;
        }

        $fitted = '';

        foreach (mb_str_split(rawurldecode($slug)) as $char) {
            $encoded = strtolower(rawurlencode($char));

            if (strlen($fitted) + strlen($encoded) > $length) {
                break;
            }

            $fitted .= $encoded;
        }

        return rtrim($fitted, '-');
    }
}
