<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields as Reader;
use Stallyons\PressBridge\Acf\Exception\AcfDisabled;

/**
 * Gives a model `$model->acf`, the reader for its ACF fields. Used by
 * Post (and every class extending it), Term, Taxonomy, User and Comment.
 */
trait AdvancedCustomFields
{
    /**
     * The ACF reader for this model, created on each access (it is cheap:
     * the meta rows come from the model's meta relation).
     *
     * @throws AcfDisabled when the reader is turned off (pressbridge.acf.enabled
     *                     or Acf::enable(false))
     */
    public function getAcfAttribute(): Reader
    {
        if (! Acf::enabled()) {
            throw new AcfDisabled('The ACF reader is turned off (pressbridge.acf.enabled is false, or Acf::enable(false) was called).');
        }

        return new Reader($this);
    }
}
