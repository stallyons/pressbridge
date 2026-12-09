<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;

/**
 * A post with meta casts and meta aliases, plus Corcel-style $casts and
 * $aliases entries on meta keys.
 */
class Channel extends Post
{
    /** @var array<string, string> */
    protected $metaCasts = [
        'price' => 'float',
        'count' => 'int',
        'flag' => 'bool',
        'tags' => 'array',
        'list' => 'collection',
        'launch' => 'datetime',
        'day' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'json_blob' => 'json',
        'label' => 'string',
    ];

    /** @var array<string, string> */
    protected static $metaAliases = ['cost' => 'price'];

    /** @var array<string, string> */
    protected $casts = ['channel_failures' => 'int', 'secret' => 'encrypted'];

    /** @var array<string, string> */
    protected static $aliases = ['failures' => 'channel_failures'];
}
