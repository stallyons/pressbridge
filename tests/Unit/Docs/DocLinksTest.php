<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Every relative link in the public docs points at a file that exists, and
 * every #anchor matches a heading of the page it names.
 */
class DocLinksTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function docs(): array
    {
        $root = self::root();
        $files = array_merge(
            [$root.'/README.md', $root.'/docs/README.md', $root.'/docs/moving-from-corcel.md'],
            glob($root.'/docs/guide/*.md') ?: []
        );

        $docs = [];
        foreach ($files as $file) {
            if (is_file($file)) {
                $docs[substr($file, strlen($root) + 1)] = [$file];
            }
        }

        return $docs;
    }

    /**
     * @group TC-116
     *
     * @dataProvider docs
     */
    #[Group('TC-116')]
    #[DataProvider('docs')]
    public function test_every_relative_link_resolves(string $file): void
    {
        $markdown = (string) file_get_contents($file);
        $links = self::links($markdown);
        $broken = [];

        foreach ($links as $link) {
            if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $link) === 1) {
                continue; // http(s), mailto and other absolute links
            }

            $hash = strpos($link, '#');
            $path = $hash === false ? $link : substr($link, 0, $hash);
            $anchor = $hash === false ? null : substr($link, $hash + 1);
            $target = $path === '' ? $file : dirname($file).'/'.rawurldecode($path);

            if (! file_exists($target)) {
                $broken[] = "{$link}: no such file";

                continue;
            }

            if ($anchor !== null && $anchor !== '' && str_ends_with(strtolower($target), '.md')) {
                if (! in_array(strtolower($anchor), self::anchors((string) file_get_contents($target)), true)) {
                    $broken[] = "{$link}: no heading with that anchor";
                }
            }
        }

        $this->assertSame([], $broken, 'Broken links in '.basename($file));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_anchors_follow_github_slug_rules(): void
    {
        $markdown = implode("\n", [
            '# Moving from Corcel to PressBridge',
            '## 1. Swap the package',
            '### WooCommerce orders (HPOS or classic storage, same code)',
            '## Why PressBridge?',
            '#### Meta casts and aliases',
            '### `Post::compose()` and [links](x.md)',
            '```bash',
            '# not a heading',
            '```',
            '## Eager loading',
            '## Eager loading',
        ]);

        $this->assertSame([
            'moving-from-corcel-to-pressbridge',
            '1-swap-the-package',
            'woocommerce-orders-hpos-or-classic-storage-same-code',
            'why-pressbridge',
            'meta-casts-and-aliases',
            'postcompose-and-links',
            'eager-loading',
            'eager-loading-1',
        ], self::anchors($markdown));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_links_outside_code_are_found(): void
    {
        $markdown = implode("\n", [
            'See [the guide](docs/guide/posts.md#scopes) and <a href="LICENSE">x</a> <img src="logo.png">.',
            '```php',
            '$a = [$b](c.md);',
            '```',
            'Inline `[not](a-link.md)` code.',
        ]);

        $this->assertSame(['docs/guide/posts.md#scopes', 'LICENSE', 'logo.png'], self::links($markdown));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_a_fence_closes_only_with_the_same_character_and_at_least_its_length(): void
    {
        $markdown = implode("\n", [
            '````md',
            '```',
            '[inside](a.md)',
            '~~~~',
            '[inside](b.md)',
            '````',
            '[outside](c.md)',
        ]);

        $this->assertSame(['c.md'], self::links($markdown));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_a_line_indented_four_spaces_is_not_a_fence(): void
    {
        $markdown = implode("\n", [
            '    ```',
            '[outside](a.md)',
            '```',
            '    ```',
            '[inside](b.md)',
            '```',
            '[outside](c.md)',
        ]);

        $this->assertSame(['a.md', 'c.md'], self::links($markdown));
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * The link targets of a Markdown file, outside fenced and inline code.
     *
     * @return list<string>
     */
    private static function links(string $markdown): array
    {
        $links = [];
        foreach (self::proseLines($markdown) as $line) {
            $line = (string) preg_replace('/`[^`]*`/', '', $line);
            preg_match_all('/\]\(\s*<?([^)\s>]+)>?(?:\s+"[^"]*")?\s*\)/', $line, $markdownLinks);
            preg_match_all('/\b(?:href|src)="([^"]+)"/i', $line, $htmlLinks);
            foreach (array_merge($markdownLinks[1], $htmlLinks[1]) as $link) {
                $links[] = $link;
            }
        }

        return $links;
    }

    /**
     * The anchors GitHub gives the headings of a Markdown file.
     *
     * @return list<string>
     */
    private static function anchors(string $markdown): array
    {
        $anchors = [];
        $seen = [];
        foreach (self::proseLines($markdown) as $line) {
            if (preg_match('/^#{1,6}\s+(.+?)\s*#*\s*$/', $line, $match) !== 1) {
                continue;
            }

            $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $match[1]);
            $text = mb_strtolower(strip_tags($text));
            $slug = str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N}\p{M} _-]/u', '', $text));

            $count = $seen[$slug] ?? 0;
            $anchors[] = $count === 0 ? $slug : $slug.'-'.$count;
            $seen[$slug] = $count + 1;
        }

        return $anchors;
    }

    /**
     * The lines of a Markdown file outside fenced code blocks.
     *
     * @return list<string>
     */
    private static function proseLines(string $markdown): array
    {
        $lines = [];
        $fence = null;
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            // A fence is indented at most three spaces. It closes with the
            // same character, at least as many times, and nothing after it.
            if ($fence === null) {
                if (preg_match('/^ {0,3}(`{3,}|~{3,})/', $line, $match) === 1) {
                    $fence = $match[1];

                    continue;
                }
            } else {
                if (preg_match('/^ {0,3}('.preg_quote($fence[0], '/').'{'.strlen($fence).',})\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }

            if ($fence === null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
