<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Meta;

/**
 * A row of the WordPress usermeta table.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $umeta_id
 * @property int $user_id
 */
class UserMeta extends Meta
{
    protected $table = 'usermeta';

    protected $primaryKey = 'umeta_id';
}
