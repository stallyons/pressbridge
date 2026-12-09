<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Post;

/**
 * A post with a relation whose related model is a constrained taxonomy subclass.
 */
class PostWithCategories extends Post
{
    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'term_relationships', 'object_id', 'term_taxonomy_id');
    }
}
