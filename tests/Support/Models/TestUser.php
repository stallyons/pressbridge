<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model;

class TestUser extends Model
{
    protected $table = 'users';

    protected $primaryKey = 'ID';

    public $timestamps = false;
}
