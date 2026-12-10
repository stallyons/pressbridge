<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Content;

use Closure;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockParser;

/**
 * Builds the excerpt WordPress shows for a post that has no manual excerpt.
 *
 * A fixed process: it never runs the content pipeline, shortcode handlers or
 * block renderers. Each rule is taken from excerpts recorded from WordPress
 * 7.1.5 (tests/fixtures/content/excerpts.json); the sample behind it is
 * named in a comment.
 *
 * @internal used by Post::excerpt()
 */
final class Excerpt
{
    /**
     * Shortcodes WordPress itself registers, removed even when the app has no
     * handler for them. The list WordPress 7.1.5 reported while recording
     * excerpts.json ("registered_shortcodes"), without its test-only tag.
     */
    public const BUILT_IN_SHORTCODES = [
        'audio',
        'caption',
        'embed',
        'gallery',
        'playlist',
        'video',
        'wp_caption',
    ];

    /**
     * Blocks whose text reaches the excerpt; inner blocks count only when
     * they are kept themselves. Kept: paragraph ("long"), heading
     * ("blocks-and-shortcodes"), group, columns and column ("nested-blocks"),
     * quote with its citation ("block-quote"), pullquote ("block-pullquote"),
     * table ("block-table"), preformatted ("block-preformatted"), verse
     * ("block-verse"), media-text ("block-media-text") and html
     * ("block-html").
     *
     * Every other block is dropped with everything inside it, as recorded
     * for list (its list items are not kept: "block-list"), code, buttons,
     * details, cover, image (with or without a caption), separator, spacer,
     * shortcode, latest-posts and an unknown static block ("block-custom"),
     * which is the rule for any block type not listed here.
     */
    private const KEPT_BLOCKS = [
        'core/paragraph',
        'core/heading',
        'core/group',
        'core/columns',
        'core/column',
        'core/quote',
        'core/pullquote',
        'core/table',
        'core/preformatted',
        'core/verse',
        'core/media-text',
        'core/html',
    ];

    /**
     * @param  int<1, max>  $words  checked by the caller
     * @param  Closure(string): string  $removeShortcodes  removes the registered shortcodes
     */
    public static function make(string $content, int $words, string $more, Closure $removeShortcodes): string
    {
        // "multi-page", "multi-page-blocks": only the first page is used,
        // the page-break block's opening comment included (it is dropped
        // with the other blocks not kept).
        $break = strpos($content, '<!--nextpage-->');

        if ($break !== false) {
            $content = substr($content, 0, $break);
        }

        // "more-tag": only the text before <!--more--> is used.
        if (preg_match('/<!--more(.*?)?-->/', $content, $match, PREG_OFFSET_CAPTURE) === 1) {
            $content = substr($content, 0, (int) $match[0][1]);
        }

        if (BlockParser::hasBlocks($content)) {
            $content = self::blocks(BlockParser::parse($content));
        }

        // "blocks-and-shortcodes": registered shortcodes go with the text they
        // enclose; unregistered ones stay as written.
        $content = $removeShortcodes($content);

        // "html-and-entities": tags go, entities stay as written.
        // "script-and-style": script and style contents go too.
        $content = self::removeScriptsAndStyles($content);
        $content = strip_tags($content);

        // "html-and-entities", "multibyte": words are split on ASCII
        // whitespace only, so &nbsp; does not split and no character is cut.
        $list = preg_split('/[ \t\n\r\f\x0B]+/', trim($content, " \t\n\r\f\x0B"), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // "short", "image-only": nothing is appended when nothing is cut.
        if (count($list) <= $words) {
            return implode(' ', $list);
        }

        // "long", "long-length-20": the first $words words, then $more.
        return implode(' ', array_slice($list, 0, $words)).$more;
    }

    /**
     * Removes each script and style element with its contents, in one
     * forward pass. An opening tag that is never closed is left for the tag
     * stripping (so the text after it stays), and that tag name is not
     * looked for again: no closing tag can follow.
     */
    private static function removeScriptsAndStyles(string $content): string
    {
        $names = array_values(array_filter(['script', 'style'], static fn (string $name): bool => stripos($content, '<'.$name) !== false));
        $kept = '';
        $position = 0;

        while ($names !== [] && preg_match('/<('.implode('|', $names).')(?=[\s\/>]|$)/i', $content, $match, PREG_OFFSET_CAPTURE, $position) === 1) {
            $start = (int) $match[0][1];
            $after = $start + strlen($match[0][0]);
            $close = stripos($content, '</'.$match[1][0], $after);
            $end = $close === false ? false : strpos($content, '>', $close);

            if ($end === false) {
                // Unclosed: keep the tag and everything after it.
                $names = array_values(array_diff($names, [strtolower($match[1][0])]));
                $kept .= substr($content, $position, $after - $position);
                $position = $after;

                continue;
            }

            $kept .= substr($content, $position, $start - $position);
            $position = $end + 1;
        }

        return $kept.substr($content, $position);
    }

    /**
     * @param  list<Block>  $blocks
     */
    private static function blocks(array $blocks): string
    {
        $html = '';

        foreach ($blocks as $block) {
            $html .= self::block($block);
        }

        return $html;
    }

    /**
     * The block's HTML with its kept inner blocks in place ("nested-blocks"),
     * or '' for a block that is not kept. Freeform HTML is kept ("more-tag").
     */
    private static function block(Block $block): string
    {
        if ($block->name !== null && ! in_array($block->name, self::KEPT_BLOCKS, true)) {
            return '';
        }

        $html = '';
        $inner = 0;

        foreach ($block->innerContent as $chunk) {
            if ($chunk !== null) {
                $html .= $chunk;

                continue;
            }

            if (isset($block->innerBlocks[$inner])) {
                $html .= self::block($block->innerBlocks[$inner]);
            }

            $inner++;
        }

        return $html;
    }
}
