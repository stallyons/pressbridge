<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait OrderScopes
{
    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeNewest(Builder $query): Builder
    {
        return $query->orderBy($this->getCreatedAtColumn() ?? $this->getKeyName(), 'desc');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOldest(Builder $query): Builder
    {
        return $query->orderBy($this->getCreatedAtColumn() ?? $this->getKeyName(), 'asc');
    }
}
