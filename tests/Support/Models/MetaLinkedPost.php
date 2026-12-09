<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\WooCommerce\Relations\HasManyByMeta;

/**
 * A post related to the posts whose meta "_pb_linked_to" holds its ID: a
 * meta-keyed relation from a table to itself.
 */
class MetaLinkedPost extends Post
{
    /**
     * @return HasManyByMeta<self, $this>
     */
    public function linked(): HasManyByMeta
    {
        $related = $this->newRelatedInstance(self::class);

        return new HasManyByMeta($related->newQuery(), $this, 'postmeta', 'post_id', '_pb_linked_to', 'ID', 'ID');
    }
}
