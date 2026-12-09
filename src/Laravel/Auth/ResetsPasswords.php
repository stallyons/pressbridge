<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel\Auth;

use Illuminate\Container\Container;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stallyons\PressBridge\Model\User;

/**
 * resetPassword() for a password reset controller: stores the new password
 * in a format the site's WordPress reads, rotates the remember token and
 * logs the user in. A user WordPress refuses (multisite spam or deleted)
 * gets an InvalidArgumentException and nothing changes; a save cancelled by
 * a model event stops before the token, the event and the login. It does not define guard(), so it can sit next to
 * Laravel's own ResetsPasswords trait:
 *
 *     use ResetsPasswords, \Stallyons\PressBridge\Laravel\Auth\ResetsPasswords {
 *         \Stallyons\PressBridge\Laravel\Auth\ResetsPasswords::resetPassword insteadof ResetsPasswords;
 *     }
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait ResetsPasswords
{
    /**
     * @param  mixed  $user  A PressBridge User (or subclass).
     * @param  string  $password
     */
    protected function resetPassword($user, #[\SensitiveParameter] $password): void
    {
        if (! $user instanceof User) {
            throw new InvalidArgumentException('resetPassword() expects a '.User::class.' instance.');
        }

        // WordPress refuses these users, so a reset must not hand them a session here.
        if ($user->isRefusedLogin()) {
            throw new InvalidArgumentException('The password of a user marked as spam or deleted is not reset.');
        }

        // Always hashed, even when the new password happens to look like a hash.
        $user->user_pass = $user->passwordHasher()->make($password);

        // A model event cancelled the save: no new token, no event, no login.
        if (! $user->save()) {
            return;
        }

        $user->setRememberToken(Str::random(60));

        $container = Container::getInstance();
        $event = 'Illuminate\\Auth\\Events\\PasswordReset';

        if ($container->bound('events') && class_exists($event)) {
            $container->make('events')->dispatch(new $event($user));
        }

        if (method_exists($this, 'guard')) {
            $this->guard()->login($user);
        } elseif ($container->bound('auth')) {
            $container->make('auth')->guard()->login($user);
        }
    }
}
