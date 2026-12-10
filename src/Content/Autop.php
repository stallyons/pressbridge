<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Content;

/**
 * Adds paragraphs and line breaks to classic (non-block) content, the way
 * WordPress formats it for display.
 *
 * A blank line starts a new paragraph, a single newline becomes `<br />`,
 * block-level elements are not wrapped in paragraphs, and the contents of
 * `<pre>` are left exactly as written. Each step below is named after the
 * rule it applies; the recorded WordPress output in
 * tests/fixtures/content/autop.json is the reference for every rule.
 */
final class Autop
{
    /**
     * Elements that stand in a paragraph slot of their own (samples
     * "element-on-one-line", "more-elements-on-one-line" and the earlier
     * per-element samples). Matched by exact tag name.
     */
    private const BLOCK_TAGS = 'address|article|aside|blockquote|caption|colgroup|dd|details|div|dl|dt|fieldset|figure|footer|form|h[1-6]|header|hgroup|hr|legend|li|map|menu|nav|ol|pre|p|section|style|summary|table|tbody|td|tfoot|thead|th|tr|ul';

    /**
     * A line ending in a tag whose name starts with one of these keeps its
     * newline bare. The block tags plus `figcaption`, `col` and `area`
     * ("table-colgroup", "map-area"); matched as a name prefix, so
     * `</track>` counts as `tr`, `<picture>` and `<param>` as `p`, `<link>`
     * as `li` and `<menuitem>` as `menu` (samples "element-on-one-line",
     * "more-elements-on-own-lines", "prefix-tags-mid-line").
     */
    private const LINE_END_TAGS = self::BLOCK_TAGS.'|figcaption|col|area';

    /**
     * A line starting with a tag whose name starts with one of these keeps
     * the newline before it bare; `</thead>` counts as `th`, `<picture>` and
     * `<param>` as `p` and `<link>` as `li` (samples "element-on-own-lines",
     * "more-elements-on-own-lines", "details", "select",
     * "prefix-tags-line-start").
     */
    private const LINE_START_TAGS = 'dd|div|dl|dt|li|ol|p|td|th|ul';

    /**
     * Elements whose single newlines are code, not line breaks (samples
     * "script-and-style", "inline-svg", "inline-math").
     */
    private const RAW_TEXT_TAGS = 'script|style|svg|math';

    /** Characters a tag name may be followed by (whitespace, `/`, `>` or a placeholder). */
    private const NAME_END = '(?=[\s\/>\x00])';

    /** Start of every placeholder; never present in the text being formatted. */
    private string $mark;

    /** Placeholder for a newline that must survive untouched. */
    private string $newline;

    /** @var array<string, string> placeholder => original text */
    private array $stash = [];

    private function __construct(string $text)
    {
        $mark = "\x00pb";
        while (str_contains($text, $mark)) {
            $mark .= '~';
        }
        $this->mark = $mark;
        $this->newline = $mark.'n'.$mark;
    }

    /**
     * Wraps the paragraphs of `$html` in `<p>` tags and, when `$br` is true,
     * turns the remaining single newlines into `<br />`. Never throws.
     */
    public static function apply(string $html, bool $br = true): string
    {
        $text = self::normaliseLineEndings($html);
        if (trim($text) === '') {
            return '';
        }

        $autop = new self($text);
        $text = $autop->protectPreformattedText($text);
        $text = $autop->protectNewlinesInsideTagsAndComments($text);
        $text = $autop->protectSingleNewlinesInRawText($text);
        if ($br) {
            $text = self::normaliseBreakTags($text);
        }
        $text = self::separateBlockTags($text);
        $text = self::removeWhitespaceAroundEmbeddedElements($text);

        $output = '';
        foreach (self::paragraphs($text) as $paragraph) {
            $paragraph = self::wrapParagraph($paragraph);
            $output .= ($br ? self::addLineBreaks($paragraph) : $paragraph)."\n";
        }

        return $autop->restore($output);
    }

    /**
     * Whether the HTML starts, after whitespace and HTML comments, with the
     * opening tag of an element that stands in its own paragraph slot.
     *
     * @internal used by the content pipeline to place shortcode output
     */
    public static function startsWithBlockTag(string $html): bool
    {
        return preg_match('#^(?:\s*<!--(?:(?!-->).)*-->)*\s*<(?:'.self::BLOCK_TAGS.')'.self::NAME_END.'#is', $html) === 1;
    }

    /**
     * CRLF and lone CR become LF (sample "mixed-line-endings").
     */
    private static function normaliseLineEndings(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * Everything between `<pre>` and `</pre>` is kept as written, blank lines
     * included (sample "pre").
     */
    private function protectPreformattedText(string $text): string
    {
        return self::mapElementContents($text, 'pre', function (string $content): string {
            $token = $this->mark.'s'.count($this->stash).$this->mark;
            $this->stash[$token] = $content;

            return $token;
        });
    }

    /**
     * A newline inside a tag or comment is part of the tag: it neither breaks
     * a paragraph nor becomes `<br />` (sample "split-tag-attributes").
     */
    private function protectNewlinesInsideTagsAndComments(string $text): string
    {
        $output = '';
        $offset = 0;
        while (($start = strpos($text, '<!--', $offset)) !== false) {
            $end = strpos($text, '-->', $start + 4);
            if ($end === false) {
                break;
            }
            $output .= substr($text, $offset, $start - $offset)
                .str_replace("\n", $this->newline, substr($text, $start, $end + 3 - $start));
            $offset = $end + 3;
        }
        $text = $output.substr($text, $offset);

        return self::replace('#<[a-z\/!?][^<>]*>#i', function (array $m): string {
            return str_replace("\n", $this->newline, $m[0]);
        }, $text);
    }

    /**
     * Single newlines inside `<script>`, `<style>`, `<svg>` and `<math>` get
     * no `<br />`. Blank lines still split paragraphs there, as WordPress
     * records (samples "script-and-style", "inline-svg", "inline-math").
     */
    private function protectSingleNewlinesInRawText(string $text): string
    {
        return self::mapElementContents($text, self::RAW_TEXT_TAGS, function (string $content): string {
            return self::replace('#\n\s*\n|\n#', function (array $n): string {
                return $n[0] === "\n" ? $this->newline : $n[0];
            }, $content);
        });
    }

    /**
     * `<br>` and `<br/>` are written as `<br />`, only when line breaks are
     * on (samples "existing-paragraphs", "without-line-breaks").
     */
    private static function normaliseBreakTags(string $text): string
    {
        return self::replace('#<br\s*/?>#i', fn (): string => '<br />', $text);
    }

    /**
     * A block-level element always stands in its own paragraph slot: a blank
     * line goes before each opening tag and after each closing tag, and after
     * `<hr>`, which has no closing tag (samples "list", "headings", "hr",
     * "table", "div", "element-on-one-line").
     */
    private static function separateBlockTags(string $text): string
    {
        return self::replace(
            '#<(?:'.self::BLOCK_TAGS.')'.self::NAME_END.'[^<>]*>|</(?:'.self::BLOCK_TAGS.')\s*>#i',
            function (array $m): string {
                if (str_starts_with($m[0], '</')) {
                    return $m[0]."\n\n";
                }
                if (preg_match('#^<hr'.self::NAME_END.'#i', $m[0]) === 1) {
                    return "\n\n".$m[0]."\n\n";
                }

                return "\n\n".$m[0];
            },
            $text,
        );
    }

    /**
     * Whitespace, blank lines included, is removed next to some inline
     * elements; it runs after the block separation, so it also joins their
     * neighbours' paragraph slots (sample "element-on-own-lines":
     * `</dt><embed>`):
     *  - before `<figcaption>`, `<option>`, `<embed>`, `<source>`, `<track>`
     *    ("figure", "select", "element-on-one-line");
     *  - after the opening tag of `<embed>`, `<source>`, `<track>`, `<audio>`,
     *    `<video>`, `<object>` ("element-on-own-lines");
     *  - before the closing tag of `<embed>`, `<audio>`, `<video>`,
     *    `<object>` ("element-on-own-lines");
     *  - after `</figcaption>`, `</option>`, `</embed>`
     *    ("figcaption-then-newline", "select", "element-on-one-line").
     */
    private static function removeWhitespaceAroundEmbeddedElements(string $text): string
    {
        $text = self::replace('#(?<!\s)\s+(?=<(?:figcaption|option|embed|source|track)'.self::NAME_END.')#i', fn (): string => '', $text);
        $text = self::replace('#(<(?:embed|source|track|audio|video|object)'.self::NAME_END.'[^<>]*>)\s+#i', fn (array $m): string => $m[1], $text);
        $text = self::replace('#(?<!\s)\s+(?=</(?:embed|audio|video|object)\s*>)#i', fn (): string => '', $text);

        return self::replace('#(</(?:figcaption|option|embed)\s*>)\s+#i', fn (array $m): string => $m[1], $text);
    }

    /**
     * Text split at blank lines, without the newlines at either end and
     * without whitespace-only pieces. Spaces inside the text are kept (sample
     * "surrounding-whitespace").
     *
     * @return list<string>
     */
    private static function paragraphs(string $text): array
    {
        $pieces = preg_split('#\n\s*\n#', $text);
        if ($pieces === false) {
            $pieces = [$text];
        }

        $paragraphs = [];
        foreach ($pieces as $piece) {
            if (trim($piece) === '') {
                continue;
            }
            $paragraphs[] = self::trimEdgeNewlines($piece);
        }

        return $paragraphs;
    }

    /**
     * Removes leading whitespace up to its last newline and trailing
     * whitespace from its first newline, keeping spaces next to the text.
     */
    private static function trimEdgeNewlines(string $text): string
    {
        $lead = strspn($text, " \t\n\x0B\f");
        $newline = strrpos(substr($text, 0, $lead), "\n");
        if ($newline !== false) {
            $text = substr($text, $newline + 1);
        }

        $kept = rtrim($text, " \t\n\x0B\f");
        $newline = strpos(substr($text, strlen($kept)), "\n");
        if ($newline !== false) {
            $text = substr($text, 0, strlen($kept) + $newline);
        }

        return $text;
    }

    /**
     * Wraps one paragraph slot in `<p>`:
     *  - the paragraph goes inside a leading `<blockquote>` ("blockquote",
     *    "blockquote-blank-lines");
     *  - a slot that starts with a block tag gets no `<p>` ("div", "table");
     *  - an opened paragraph closes before a trailing `</blockquote>`
     *    ("blockquote"); before a trailing `</div>`, `</address>` or
     *    `</form>` only when the paragraph holds no tag ("div-blank-line",
     *    "address-blank-line", "form-blank-line",
     *    "text-after-heading-before-div-close"; not in
     *    "div-blank-line-inline-markup"), and it stays unclosed before any
     *    other trailing block tag ("section-blank-line", "details",
     *    "cell-blank-line");
     *  - otherwise `</p>` is added unless the slot ends with a block tag
     *    ("hr") or starts with `<li>` ("nested-lists"); a slot that only
     *    starts with a block tag keeps it, as WordPress records
     *    ("script-and-style", "div-blank-line", "cell-with-list"). Block
     *    tags match as a name prefix here too: `<link>`, `<param>` and
     *    `<menuitem>` start such a slot ("prefix-tags-line-start").
     */
    private static function wrapParagraph(string $slot): string
    {
        $prefix = '';
        while (preg_match('#^\s*<blockquote'.self::NAME_END.'[^<>]*>#i', $slot, $m) === 1) {
            $prefix .= $m[0];
            $slot = substr($slot, strlen($m[0]));
        }

        if (trim($slot) === '') {
            return $prefix;
        }

        if (self::startsWithTag($slot, self::BLOCK_TAGS)) {
            $close = self::endsWithTag($slot, self::LINE_END_TAGS) || self::startsWithListItem($slot) ? '' : '</p>';

            return $prefix.$slot.$close;
        }

        $suffix = '';
        while (($tag = self::trailingClosingTag($slot)) !== null) {
            $before = substr($slot, 0, -strlen($tag));
            if (! self::isClosingTag($tag, 'blockquote') && str_contains($before, '<')) {
                break;
            }
            $suffix = $tag.$suffix;
            $slot = $before;
        }
        $close = $suffix === '' && self::endsWithTag($slot, self::LINE_END_TAGS) ? '' : '</p>';

        return $prefix.'<p>'.$slot.$close.$suffix;
    }

    /**
     * The trailing `</blockquote>`, `</div>`, `</address>` or `</form>` of a
     * slot, with any whitespace after it, or null.
     */
    private static function trailingClosingTag(string $slot): ?string
    {
        $trimmed = rtrim($slot);
        $start = strrpos($trimmed, '</');
        if ($start === false || preg_match('#^</(?:blockquote|div|address|form)\s*>$#i', substr($trimmed, $start)) !== 1) {
            return null;
        }

        return substr($slot, $start);
    }

    private static function isClosingTag(string $tag, string $name): bool
    {
        return preg_match('#^</'.$name.'\s*>#i', $tag) === 1;
    }

    /**
     * Each newline inside a paragraph becomes `<br />` followed by the
     * newline, with the spaces before it removed ("trailing-spaces",
     * "trailing-spaces-next-to-tags"), except:
     *  - after a line ending in a block tag or `</figcaption>` ("div",
     *    "element-on-own-lines");
     *  - after an existing `<br />` ("existing-paragraphs");
     *  - before a line starting with a list, `<div>`, `<p>` or table-cell
     *    tag ("div", "element-on-own-lines").
     */
    private static function addLineBreaks(string $paragraph): string
    {
        $lines = explode("\n", $paragraph);
        $last = count($lines) - 1;
        $output = '';
        foreach ($lines as $i => $line) {
            if ($i === $last) {
                $output .= $line;
                break;
            }

            $line = rtrim($line, " \t");
            $keepBare = self::endsWithTag($line, self::LINE_END_TAGS)
                || str_ends_with($line, '<br />')
                || self::startsWithTag($lines[$i + 1], self::LINE_START_TAGS);

            $output .= $line.($keepBare ? '' : '<br />')."\n";
        }

        return $output;
    }

    /**
     * True when the text, after leading whitespace, starts with an opening
     * or closing tag whose name begins with one of `$names`.
     */
    private static function startsWithTag(string $text, string $names): bool
    {
        return preg_match('#^\s*</?(?:'.$names.')#i', $text) === 1;
    }

    /**
     * True when the text, before trailing whitespace, ends with an opening
     * or closing tag whose name begins with one of `$names`.
     */
    private static function endsWithTag(string $text, string $names): bool
    {
        $text = rtrim($text);
        if (! str_ends_with($text, '>')) {
            return false;
        }
        $start = strrpos($text, '<');

        return $start !== false
            && preg_match('#^</?(?:'.$names.')#i', substr($text, $start)) === 1;
    }

    private static function startsWithListItem(string $text): bool
    {
        return preg_match('#^\s*<li'.self::NAME_END.'#i', $text) === 1;
    }

    /**
     * Replaces the contents of each `$names` element with `$map($contents)`.
     * Scans forward only: an element with no closing tag is left alone, and
     * once a name has no closing tag left its later openers are skipped, so
     * unclosed elements cost linear time.
     *
     * @param  callable(string): string  $map
     */
    private static function mapElementContents(string $text, string $names, callable $map): string
    {
        $pattern = '#<('.$names.')'.self::NAME_END.'[^<>]*>#i';
        $unclosed = [];
        $output = '';
        $offset = 0;
        while (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $name = strtolower($m[1][0]);
            $contentStart = $m[0][1] + strlen($m[0][0]);
            $close = isset($unclosed[$name]) ? null : self::findClosingTag($text, $name, $contentStart);
            if ($close === null) {
                $unclosed[$name] = true;
                $output .= substr($text, $offset, $contentStart - $offset);
                $offset = $contentStart;

                continue;
            }

            [$closeStart, $closeEnd] = $close;
            $output .= substr($text, $offset, $contentStart - $offset)
                .$map(substr($text, $contentStart, $closeStart - $contentStart))
                .substr($text, $closeStart, $closeEnd - $closeStart);
            $offset = $closeEnd;
        }

        return $output.substr($text, $offset);
    }

    /**
     * Start and end offsets of the first `</name>` at or after `$from`.
     *
     * @return array{int, int}|null
     */
    private static function findClosingTag(string $text, string $name, int $from): ?array
    {
        while (($start = stripos($text, '</'.$name, $from)) !== false) {
            if (preg_match('#\G</'.$name.'\s*>#i', $text, $m, 0, $start) === 1) {
                return [$start, $start + strlen($m[0])];
            }
            $from = $start + 1;
        }

        return null;
    }

    /**
     * Puts the protected newlines and `<pre>` contents back.
     */
    private function restore(string $text): string
    {
        return strtr($text, [$this->newline => "\n"] + $this->stash);
    }

    /**
     * preg_replace_callback that returns the subject unchanged if PCRE fails
     * (for example on its backtracking limit), so formatting never throws.
     *
     * @param  callable(array<int|string, string>): string  $callback
     */
    private static function replace(string $pattern, callable $callback, string $subject): string
    {
        $result = preg_replace_callback($pattern, $callback, $subject);

        return $result ?? $subject;
    }
}
