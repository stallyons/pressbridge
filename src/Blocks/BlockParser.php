<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Blocks;

/**
 * Turns block markup (post content saved by the block editor) into a tree of
 * {@see Block} objects, the same tree WordPress builds.
 *
 * Block delimiters are HTML comments: `<!-- wp:name {"json":"attrs"} -->`
 * opens a block, `<!-- /wp:name -->` closes it and `<!-- wp:name /-->` is a
 * self-closing block. Names without a namespace belong to `core/`. HTML
 * outside any block becomes a freeform block (name `null`). Malformed markup
 * never throws: unknown comments stay HTML, unclosed blocks end with the
 * content, closers close the innermost open block (attributes on a closer
 * are ignored), and a closer outside any block ends block parsing: the rest
 * of the content, the closer included, is one freeform block.
 */
final class BlockParser
{
    private const WHITESPACE = " \t\n\r";

    private const NAME = '/\G[a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?/';

    private string $content;

    private int $length;

    /**
     * Last attribute-end search: where it started and what it found.
     *
     * @var array{int, array{int, bool}|null}|null
     */
    private ?array $lastAttrsEnd = null;

    private function __construct(string $content)
    {
        $this->content = $content;
        $this->length = strlen($content);
    }

    /**
     * Parse block markup into top-level blocks.
     *
     * @return list<Block>
     */
    public static function parse(string $content): array
    {
        return (new self($content))->run();
    }

    /**
     * Whether the content holds at least one block opener.
     */
    public static function hasBlocks(string $content): bool
    {
        return str_contains($content, '<!-- wp:');
    }

    /**
     * @return list<Block>
     */
    private function run(): array
    {
        $document = [];
        /** @var list<Block> $stack */
        $stack = [];
        $textStart = 0;
        $scan = 0;

        while (($at = strpos($this->content, '<!--', $scan)) !== false) {
            $delimiter = $this->delimiterAt($at);
            if ($delimiter === null) {
                $scan = $at + 4;

                continue;
            }

            [$kind, $name, $attrs, $end] = $delimiter;
            $scan = $end;

            if ($stack === [] && $kind === 'closer') {
                // A closer with no open block: WordPress stops looking for
                // blocks, and everything left is HTML (samples "stray-closer",
                // "stray-closer-then-block", "stray-closer-after-block").
                break;
            }

            $text = substr($this->content, $textStart, $at - $textStart);
            $textStart = $end;

            if ($stack === []) {
                self::addFreeform($document, $text);
            } else {
                self::addText($stack[count($stack) - 1], $text);
            }

            if ($kind === 'opener') {
                $stack[] = new Block($name, $attrs, '', [], []);
            } elseif ($kind === 'void') {
                self::place($document, $stack, new Block($name, $attrs, '', [], []));
            } else {
                // Closers close the innermost open block, whatever name they carry.
                $closed = $stack[count($stack) - 1];
                array_pop($stack);
                self::place($document, $stack, $closed);
            }
        }

        $rest = substr($this->content, $textStart);
        if ($stack === []) {
            self::addFreeform($document, $rest);

            return $document;
        }

        self::addText($stack[count($stack) - 1], $rest);
        while ($stack !== []) {
            $closed = array_pop($stack);
            self::place($document, $stack, $closed);
        }

        return $document;
    }

    /**
     * Read a block delimiter starting at the `<!--` at $at.
     *
     * @return array{string, string|null, array<mixed>|null, int}|null kind (opener, void or closer), name, attributes and end offset
     */
    private function delimiterAt(int $at): ?array
    {
        $position = $at + 4;
        $space = strspn($this->content, self::WHITESPACE, $position);
        if ($space === 0) {
            return null;
        }
        $position += $space;

        $closer = ($this->content[$position] ?? '') === '/';
        if ($closer) {
            $position++;
        }

        if (! $this->startsWith('wp:', $position)) {
            return null;
        }
        $position += 3;

        if (preg_match(self::NAME, $this->content, $match, 0, $position) !== 1) {
            return null;
        }
        $name = $match[0];
        $position += strlen($name);
        if (! str_contains($name, '/')) {
            $name = 'core/'.$name;
        }

        $space = strspn($this->content, self::WHITESPACE, $position);
        if ($space === 0) {
            return null;
        }
        $position += $space;

        if ($this->startsWith('-->', $position)) {
            return [$closer ? 'closer' : 'opener', $name, [], $position + 3];
        }

        if ($this->startsWith('/-->', $position)) {
            if ($closer) {
                return null;
            }

            return ['void', $name, [], $position + 4];
        }

        if (($this->content[$position] ?? '') !== '{') {
            return null;
        }

        $attrsEnd = $this->attrsEnd($position + 1);
        if ($attrsEnd === null) {
            return null;
        }

        [$brace, $void] = $attrsEnd;
        $after = $brace + 1 + strspn($this->content, self::WHITESPACE, $brace + 1);

        if ($closer) {
            // A closer's attributes are ignored (sample "closer-with-attrs").
            return $void ? null : ['closer', $name, [], $after + 3];
        }

        $decoded = json_decode(substr($this->content, $position, $brace + 1 - $position), true);
        $attrs = is_array($decoded) ? $decoded : null;

        return [$void ? 'void' : 'opener', $name, $attrs, $after + ($void ? 4 : 3)];
    }

    /**
     * Find the first `}` at or after $from that whitespace and `-->` or `/-->` follow.
     *
     * The last search is remembered, so scanning stays linear even when many
     * openers have no attribute end.
     *
     * @return array{int, bool}|null offset of the brace, and whether the block is self-closing
     */
    private function attrsEnd(int $from): ?array
    {
        if ($this->lastAttrsEnd !== null) {
            [$lastFrom, $found] = $this->lastAttrsEnd;
            if ($from >= $lastFrom && ($found === null || $from <= $found[0])) {
                return $found;
            }
        }

        $found = null;
        $search = $from;
        while (($brace = strpos($this->content, '}', $search)) !== false) {
            $search = $brace + 1;
            $space = strspn($this->content, self::WHITESPACE, $search);
            if ($space === 0) {
                continue;
            }
            $after = $search + $space;
            if ($this->startsWith('-->', $after)) {
                $found = [$brace, false];

                break;
            }
            if ($this->startsWith('/-->', $after)) {
                $found = [$brace, true];

                break;
            }
        }

        $this->lastAttrsEnd = [$from, $found];

        return $found;
    }

    private function startsWith(string $needle, int $position): bool
    {
        return $position + strlen($needle) <= $this->length
            && substr_compare($this->content, $needle, $position, strlen($needle)) === 0;
    }

    /**
     * @param  list<Block>  $document
     */
    private static function addFreeform(array &$document, string $html): void
    {
        if ($html !== '') {
            $document[] = new Block(null, [], $html, [], [$html]);
        }
    }

    private static function addText(Block $block, string $html): void
    {
        if ($html !== '') {
            $block->innerHTML .= $html;
            $block->innerContent[] = $html;
        }
    }

    /**
     * Add a finished block to the innermost open block, or to the document.
     *
     * @param  list<Block>  $document
     * @param  list<Block>  $stack
     */
    private static function place(array &$document, array $stack, Block $block): void
    {
        if ($stack === []) {
            $document[] = $block;

            return;
        }

        $parent = $stack[count($stack) - 1];
        $parent->innerBlocks[] = $block;
        $parent->innerContent[] = null;
    }
}
