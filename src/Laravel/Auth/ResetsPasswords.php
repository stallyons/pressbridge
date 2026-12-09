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
 * logs the user in. It does not define guard(), so it can sit next to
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

        // Always hashed, even when the new password happens to look like a hash.
        $user->user_pass = $user->passwordHasher()->make($password);
        $user->setRememberToken(Str::random(60));
        $user->save();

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
