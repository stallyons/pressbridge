<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Field;

use Illuminate\Support\Collection;

/**
 * The value of an ACF gallery field: a Collection of its attachments in
 * stored order, an Image for each image and a File for anything else.
 * Attachments that no longer exist are left out.
 *
 * Corcel's Gallery field held its images behind get(); get() with no
 * argument still returns the gallery, so code written for Corcel keeps
 * working. With a key it is Collection::get().
 *
 * @extends Collection<int, Image|File>
 */
class Gallery extends Collection
{
    /**
     * This gallery when called with no argument, else the item at $key
     * (or $default).
     *
     * @param  int|null  $key
     * @param  mixed  $default
     * @return mixed
     */
    public function get($key = null, $default = null)
    {
        if (func_num_args() === 0) {
            return $this;
        }

        return parent::get($key, $default);
    }
}
