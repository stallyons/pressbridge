<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Content\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Content\ContentStep;

class ShoutStep implements ContentStep
{
    public function apply(string $html, Model $post): string
    {
        return strtoupper($html);
    }
}
