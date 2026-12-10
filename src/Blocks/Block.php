<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Blocks;

/**
 * One parsed block: a named block from a `<!-- wp:name -->` comment, or a
 * freeform run of HTML between blocks (name `null`).
 *
 * Read-only by convention. The property names follow the shape WordPress
 * gives parsed blocks.
 */
final class Block
{
    /**
     * Full block name such as `core/paragraph`; `null` for freeform HTML.
     */
    public ?string $name;

    /**
     * Decoded JSON attributes: `[]` when the comment has none, `null` when its JSON is invalid.
     *
     * @var array<mixed>|null
     */
    public ?array $attrs;

    /**
     * The block's own HTML, without its inner blocks.
     */
    public string $innerHTML;

    /**
     * @var list<Block>
     */
    public array $innerBlocks;

    /**
     * HTML chunks in order, with `null` where each inner block goes.
     *
     * @var list<string|null>
     */
    public array $innerContent;

    /**
     * Create a block.
     *
     * @param  array<mixed>|null  $attrs
     * @param  list<Block>  $innerBlocks
     * @param  list<string|null>  $innerContent
     */
    public function __construct(?string $name, ?array $attrs, string $innerHTML, array $innerBlocks, array $innerContent)
    {
        $this->name = $name;
        $this->attrs = $attrs;
        $this->innerHTML = $innerHTML;
        $this->innerBlocks = $innerBlocks;
        $this->innerContent = $innerContent;
    }

    /**
     * Whether only server code can render this block: it has a name, no inner
     * blocks and no saved HTML beyond whitespace (self-closing or empty).
     */
    public function isDynamic(): bool
    {
        return $this->name !== null
            && $this->innerBlocks === []
            && trim($this->innerHTML) === '';
    }

    /**
     * The block as an array with WordPress's key names, inner blocks included.
     *
     * @return array{blockName: string|null, attrs: array<mixed>|null, innerBlocks: list<array<string, mixed>>, innerHTML: string, innerContent: list<string|null>}
     */
    public function toArray(): array
    {
        return [
            'blockName' => $this->name,
            'attrs' => $this->attrs,
            'innerBlocks' => array_map(fn (Block $block) => $block->toArray(), $this->innerBlocks),
            'innerHTML' => $this->innerHTML,
            'innerContent' => $this->innerContent,
        ];
    }
}
