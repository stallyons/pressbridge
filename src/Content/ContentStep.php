<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Content;

use Illuminate\Database\Eloquent\Model;

/**
 * A custom step in the content pipeline: it receives the HTML the earlier
 * steps produced and the post being rendered, and returns the new HTML.
 */
interface ContentStep
{
    /**
     * The HTML after this step.
     */
    public function apply(string $html, Model $post): string;
}
