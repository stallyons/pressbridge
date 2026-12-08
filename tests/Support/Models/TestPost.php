<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stallyons\PressBridge\Model;

/**
 * A bare model on the posts table, for connection tests before the real Post model exists.
 */
class TestPost extends Model
{
    protected $table = 'posts';

    protected $primaryKey = 'ID';

    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return BelongsTo<self, $this>
     */
    public function parentPost(): BelongsTo
    {
        return $this->belongsTo(self::class, 'post_parent');
    }

    /**
     * @return BelongsTo<PinnedConnectionPost, $this>
     */
    public function pinnedPost(): BelongsTo
    {
        return $this->belongsTo(PinnedConnectionPost::class, 'post_parent');
    }
}
