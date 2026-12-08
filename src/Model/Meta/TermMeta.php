<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

/**
 * A row of the WordPress termmeta table.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $meta_id
 * @property int $term_id
 */
class TermMeta extends Meta
{
    protected $table = 'termmeta';
}
