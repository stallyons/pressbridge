<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Blocks;

/**
 * Renders one block to HTML. Register an implementation with
 * Blocks::registerRenderer() or the pressbridge.blocks.renderers config.
 */
interface BlockRenderer
{
    /**
     * The block's HTML. $context->renderInner($block) gives the block's saved
     * HTML with its inner blocks rendered.
     */
    public function render(Block $block, RenderContext $context): string;
}
