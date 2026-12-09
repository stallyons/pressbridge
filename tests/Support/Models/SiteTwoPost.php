<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

class SiteTwoPost extends TestPost
{
    protected ?string $tablePrefix = 'wp_2_';
}
