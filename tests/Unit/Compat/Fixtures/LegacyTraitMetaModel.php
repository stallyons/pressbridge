<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat\Fixtures;

use Corcel\Traits\HasMetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\PostMeta;

/**
 * A user model written for Corcel before 7.0: it uses Corcel's old trait
 * name. Autoloaded only after the Corcel aliases are registered.
 */
class LegacyTraitMetaModel extends Model
{
    use HasMetaFields;

    protected $table = 'posts';

    protected $primaryKey = 'ID';

    protected string $metaClass = PostMeta::class;

    protected string $metaForeignKey = 'post_id';
}
