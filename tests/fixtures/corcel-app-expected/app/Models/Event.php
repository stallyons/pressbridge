<?php

namespace App\Models;

use Stallyons\PressBridge\Model\Post;

/**
 * An event, stored as a post of type "event".
 *
 * @property-read \Stallyons\PressBridge\Model\Meta\MetaCollection $meta
 */
class Event extends Post
{
    protected $postType = 'event';
}
