<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures;

class NotAShortcode
{
    public function render(): string
    {
        return 'never';
    }
}
