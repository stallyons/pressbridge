<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Enums\ChannelStatus;

/**
 * The model of the README's "Meta casts and aliases" example (the enum
 * stands in for the README's StockStatus).
 */
class ReadmeProduct extends Post
{
    /** @var array<string, string> */
    protected $metaCasts = [
        'price' => 'float',
        'stock' => 'int',
        'featured' => 'bool',
        'sizes' => 'array',
        'launch' => 'datetime',
        'stock_status' => ChannelStatus::class,
    ];

    /** @var array<string, string> */
    protected static $metaAliases = ['cost' => 'price'];
}
