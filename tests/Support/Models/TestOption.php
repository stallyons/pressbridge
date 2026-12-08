<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model;

class TestOption extends Model
{
    protected $table = 'options';

    protected $primaryKey = 'option_id';

    public $timestamps = false;
}
