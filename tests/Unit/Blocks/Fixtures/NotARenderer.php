<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures;

class NotARenderer
{
    public function render(): string
    {
        return 'never';
    }
}
