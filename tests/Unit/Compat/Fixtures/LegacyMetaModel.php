<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat\Fixtures;

use Corcel\Concerns\MetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\PostMeta;

/**
 * A user model written for Corcel: it uses Corcel's concern name. Autoloaded
 * only after the Corcel aliases are registered.
 */
class LegacyMetaModel extends Model
{
    use MetaFields;

    protected $table = 'posts';

    protected $primaryKey = 'ID';

    protected string $metaClass = PostMeta::class;

    protected string $metaForeignKey = 'post_id';
}
