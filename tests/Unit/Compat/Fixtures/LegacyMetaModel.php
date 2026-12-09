<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat\Fixtures;

use Corcel\Traits\HasMetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\PostMeta;

/**
 * A user model written for Corcel: it uses Corcel's trait name. Autoloaded
 * only after the Corcel aliases are registered.
 */
class LegacyMetaModel extends Model
{
    use HasMetaFields;

    protected $table = 'posts';

    protected $primaryKey = 'ID';

    protected string $metaClass = PostMeta::class;

    protected string $metaForeignKey = 'post_id';
}
