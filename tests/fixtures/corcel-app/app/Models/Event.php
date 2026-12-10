<?php

namespace App\Models;

use Corcel\Model\Post;

/**
 * An event, stored as a post of type "event".
 *
 * @property-read \Corcel\Model\Collection\MetaCollection $meta
 */
class Event extends Post
{
    protected $postType = 'event';
}
