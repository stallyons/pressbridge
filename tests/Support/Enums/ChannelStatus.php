<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Enums;

/**
 * A backed enum for cast tests. Only loaded on PHP 8.1 and later.
 */
enum ChannelStatus: string
{
    case Live = 'live';
    case Paused = 'paused';
}
