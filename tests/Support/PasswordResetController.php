<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support;

use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords;
use Stallyons\PressBridge\Model\User;

/**
 * A reset controller without its own guard(): the trait logs in through the
 * app's auth manager.
 */
class PasswordResetController
{
    use ResetsPasswords;

    public function reset(User $user, string $password): void
    {
        $this->resetPassword($user, $password);
    }
}
