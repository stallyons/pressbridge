<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures;

use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockRenderer;
use Stallyons\PressBridge\Blocks\RenderContext;

class WrapRenderer implements BlockRenderer
{
    public function __construct(private string $tag = 'section') {}

    public function render(Block $block, RenderContext $context): string
    {
        return '<'.$this->tag.'>'.trim($context->renderInner($block)).'</'.$this->tag.'>';
    }

    public static function shout(Block $block, RenderContext $context): string
    {
        return 'SHOUT';
    }
}
