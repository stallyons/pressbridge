<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Illuminate\Database\Eloquent\Builder;
use Stallyons\PressBridge\Model\Page;

/**
 * A page class with a global scope that keeps published pages only.
 */
class PublishedPage extends Page
{
    protected static function booted(): void
    {
        static::addGlobalScope('pub', static function (Builder $query): void {
            $query->where('post_status', 'publish');
        });
    }
}
