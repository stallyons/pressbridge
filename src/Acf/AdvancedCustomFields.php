<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Eloquent\Model;

/**
 * Reads a model's ACF fields: `$post->acf->field_name` and the typed helpers.
 */
class AdvancedCustomFields
{
    private Model $owner;

    /**
     * A reader for the fields stored on this model (a post, term, user or comment).
     */
    public function __construct(Model $owner)
    {
        $this->owner = $owner;
    }

    /**
     * The model whose fields this reader reads.
     */
    public function owner(): Model
    {
        return $this->owner;
    }
}
