<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Content\Fixtures;

class NotAStep
{
    public function apply(string $html): string
    {
        return $html;
    }
}
