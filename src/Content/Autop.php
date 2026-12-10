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
     * Elements that are never wrapped in a paragraph. The HTML block-level
     * elements, the table family and `<style>`.
     */
    private const BLOCK_TAGS = 'address|article|aside|blockquote|caption|colgroup|col|dd|details|dialog|div|dl|dt|fieldset|figure|footer|form|h[1-6]|header|hgroup|hr|li|main|nav|ol|pre|p|section|style|table|tbody|td|tfoot|thead|th|tr|ul';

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
        $text = $autop->protectSingleNewlinesInScriptAndStyle($text);
        $text = self::joinFigcaptionToItsNeighbours($text);
        if ($br) {
            $text = self::normaliseBreakTags($text);
        }
        $text = self::separateBlockTags($text);

        $output = '';
        foreach (self::paragraphs($text) as $paragraph) {
            $output .= self::wrapParagraph($paragraph, $br)."\n";
        }

        return $autop->restore($output);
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
        return self::replace('#(<pre'.self::NAME_END.'[^>]*>)(.*?)(</pre\s*>)#is', function (array $m): string {
            $token = $this->mark.'s'.count($this->stash).$this->mark;
            $this->stash[$token] = $m[2];

            return $m[1].$token.$m[3];
        }, $text);
    }

    /**
     * A newline inside a tag or comment is part of the tag: it neither breaks
     * a paragraph nor becomes `<br />` (sample "split-tag-attributes").
     */
    private function protectNewlinesInsideTagsAndComments(string $text): string
    {
        return self::replace('#<!--.*?-->|<[a-z\/!?][^<>]*>#is', function (array $m): string {
            return str_replace("\n", $this->newline, $m[0]);
        }, $text);
    }

    /**
     * Single newlines inside `<script>` and `<style>` are code, not line
     * breaks. Blank lines still split paragraphs there, as WordPress records
     * (sample "script-and-style").
     */
    private function protectSingleNewlinesInScriptAndStyle(string $text): string
    {
        return self::replace('#<(script|style)'.self::NAME_END.'[^>]*>.*?</\1\s*>#is', function (array $m): string {
            return self::replace('#\n\s*\n|\n#', function (array $n): string {
                return $n[0] === "\n" ? $this->newline : $n[0];
            }, $m[0]);
        }, $text);
    }

    /**
     * Whitespace before `<figcaption>` and after `</figcaption>` is removed,
     * so a caption never gets a `<br />` or a paragraph of its own (sample
     * "figure").
     */
    private static function joinFigcaptionToItsNeighbours(string $text): string
    {
        $text = self::replace('#(?<!\s)\s+(?=<figcaption'.self::NAME_END.')#i', fn (): string => '', $text);

        return self::replace('#(</figcaption\s*>)\s+#i', fn (array $m): string => $m[1], $text);
    }

    /**
     * `<br>` and `<br/>` are written as `<br />` (sample "existing-paragraphs").
     */
    private static function normaliseBreakTags(string $text): string
    {
        return self::replace('#<br\s*/?>#i', fn (): string => '<br />', $text);
    }

    /**
     * A block-level element always stands in its own paragraph slot: a blank
     * line goes before each opening tag and after each closing tag, and after
     * `<hr>`, which has no closing tag (samples "list", "headings", "hr",
     * "table", "div").
     */
    private static function separateBlockTags(string $text): string
    {
        return self::replace(
            '#<(?:'.self::BLOCK_TAGS.')'.self::NAME_END.'[^>]*>|</(?:'.self::BLOCK_TAGS.')\s*>#i',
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
     *  - a slot that starts with a block-level tag gets no `<p>`, and one that
     *    ends with a block-level tag gets no `</p>` ("div", "table", "hr");
     *    a slot that only starts with one keeps its `</p>`, as WordPress
     *    records for a blank line inside `<style>` ("script-and-style");
     *  - a slot that starts with `<li>` gets no `</p>` either, so text before
     *    a nested list stays bare ("nested-lists");
     *  - the paragraph goes inside `<blockquote>`, not around it
     *    ("blockquote").
     */
    private static function wrapParagraph(string $slot, bool $br): string
    {
        $prefix = '';
        while (preg_match('#^\s*<blockquote'.self::NAME_END.'[^>]*>#i', $slot, $m) === 1) {
            $prefix .= $m[0];
            $slot = substr($slot, strlen($m[0]));
        }

        $suffix = '';
        while (preg_match('#</blockquote\s*>\s*$#i', $slot, $m, PREG_OFFSET_CAPTURE) === 1) {
            $suffix = $m[0][0].$suffix;
            $slot = substr($slot, 0, $m[0][1]);
        }

        if (trim($slot) === '') {
            return $prefix.$suffix;
        }

        $body = $br ? self::addLineBreaks($slot) : $slot;
        $open = self::startsWithBlockTag($slot) ? '' : '<p>';
        $close = self::endsWithBlockTag($slot) || self::startsWithListItem($slot) ? '' : '</p>';

        return $prefix.$open.$body.$close.$suffix;
    }

    /**
     * Each newline inside a paragraph becomes `<br />` followed by the
     * newline, except next to a block-level tag ("div", "table") or right
     * after an existing `<br />` ("existing-paragraphs").
     */
    private static function addLineBreaks(string $slot): string
    {
        $lines = explode("\n", $slot);
        $output = $lines[0];
        for ($i = 1, $count = count($lines); $i < $count; $i++) {
            $previous = $lines[$i - 1];
            $next = $lines[$i];
            $keepBare = self::endsWithBlockTag($previous)
                || str_ends_with(rtrim($previous), '<br />')
                || self::startsWithBlockTag($next);

            $output .= ($keepBare ? '' : '<br />')."\n".$next;
        }

        return $output;
    }

    private static function startsWithBlockTag(string $text): bool
    {
        return preg_match('#^\s*</?(?:'.self::BLOCK_TAGS.')'.self::NAME_END.'#i', $text) === 1;
    }

    private static function endsWithBlockTag(string $text): bool
    {
        $text = rtrim($text);
        if (! str_ends_with($text, '>')) {
            return false;
        }
        $start = strrpos($text, '<');

        return $start !== false
            && preg_match('#^</?(?:'.self::BLOCK_TAGS.')'.self::NAME_END.'#i', substr($text, $start)) === 1;
    }

    private static function startsWithListItem(string $text): bool
    {
        return preg_match('#^\s*<li'.self::NAME_END.'#i', $text) === 1;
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
