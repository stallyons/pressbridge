<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel\Auth;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use RuntimeException;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\ContainerConfig;
use Throwable;

/**
 * Logs Laravel users in against the WordPress users table: by email or login
 * name, with any password hash WordPress stored, remember-me tokens in
 * usermeta, and multisite spam or deleted users refused.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
class AuthUserProvider implements UserProvider
{
    private const REHASH_KEY = 'pressbridge.auth.rehash_on_login';

    /** Credential keys that look up the email address. */
    private const EMAIL_KEYS = ['email', 'user_email'];

    /** Credential keys that look up the login name (falling back to the email). */
    private const LOGIN_KEYS = ['username', 'login', 'user_login'];

    /** Credential keys that look up the ID. */
    private const ID_KEYS = ['ID', 'id'];

    /** @var array<string, mixed> */
    protected $config = [];

    /** @var class-string<User> */
    private string $model;

    /**
     * Hashes of '' checked when no user matched, so a miss costs what a
     * wrong password for a real user of the site costs. Fixed, so a miss
     * never hashes or looks at the users table to make one.
     */
    private const DUMMY_PHPASS = '$P$BAPMqASXsjDXsoRHX0eyRXrbP1z3wl1';

    /** The wp-bcrypt dummy at PHP's default bcrypt cost before PHP 8.4. */
    private const DUMMY_WP_BCRYPT_10 = '$wp$2y$10$oMyJAAOLk3/.D1zCl2vdm.8msmxmJqgjIoCJvO3XHva1/DuVmCJDu';

    /** The wp-bcrypt dummy at PHP's default bcrypt cost from PHP 8.4. */
    private const DUMMY_WP_BCRYPT_12 = '$wp$2y$12$IgXhwrEBAMi2J.exjs/VFO0.oY8A.ZCMOo/YDN30p5h9iCFjuQ6ly';

    /**
     * The wp-bcrypt dummy at the cost this PHP writes, picked (or, for a
     * cost other than 10 or 12, made) once per process.
     */
    private static ?string $wpBcryptDummy = null;

    /**
     * @param  array<string, mixed>  $config  The auth.providers entry; 'model' may name a User subclass.
     */
    public function __construct(array $config = [])
    {
        $model = $config['model'] ?? User::class;

        if (! is_string($model) || ! class_exists($model)) {
            throw new InvalidArgumentException('The PressBridge user provider model must be an existing class that extends '.User::class.'.');
        }

        if (! is_a($model, User::class, true)) {
            throw new InvalidArgumentException(sprintf('The PressBridge user provider model %s must extend %s.', $model, User::class));
        }

        $this->config = $config;
        $this->model = $model;
    }

    /**
     * The user with this ID, or null (also for multisite spam or deleted users).
     *
     * @param  mixed  $identifier
     */
    public function retrieveById($identifier): ?User
    {
        if (! is_int($identifier) && ! is_string($identifier)) {
            return null;
        }

        $user = $this->newQuery()->whereKey($identifier)->first();

        return $user instanceof User && ! $user->isRefusedLogin() ? $user : null;
    }

    /**
     * The user with this ID whose stored remember token matches, or null.
     *
     * @param  mixed  $identifier
     * @param  mixed  $token
     */
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?User
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        $user = $this->retrieveById($identifier);

        if ($user === null) {
            return null;
        }

        $stored = $user->getRememberToken();

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        return hash_equals($stored, $token) ? $user : null;
    }

    /**
     * Stores the token in usermeta; the users row is not saved.
     *
     * @param  mixed  $token
     */
    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
        $user->setRememberToken($token);
    }

    /**
     * Finds the user by email, login name or ID. Keys containing "password"
     * are left out; any other key is refused, so a constraint the app passed
     * is never dropped.
     *
     * @param  array<array-key, mixed>  $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?User
    {
        $constraints = [];
        $login = null;
        $miss = false;

        foreach ($credentials as $key => $value) {
            $key = (string) $key;

            if (str_contains($key, 'password')) {
                continue;
            }

            if ($value instanceof Closure) {
                $constraints[] = $value;

                continue;
            }

            if (in_array($key, self::EMAIL_KEYS, true)) {
                $column = 'user_email';
            } elseif (in_array($key, self::LOGIN_KEYS, true)) {
                $column = 'user_login';
            } elseif (in_array($key, self::ID_KEYS, true)) {
                $column = 'ID';
            } else {
                throw new InvalidArgumentException(sprintf(
                    'The credential "%s" is not supported by the PressBridge user provider; use email, username, user_login or ID, or pass a Closure.',
                    $key
                ));
            }

            // A null value matches nobody: a miss, not an error.
            if ($value === null) {
                $miss = true;

                continue;
            }

            if (! is_string($value) && ! is_int($value)) {
                throw new InvalidArgumentException(sprintf('The credential "%s" must be a string.', $key));
            }

            if ($column === 'user_login') {
                $login = (string) $value;
            }

            $constraints[] = [$column, (string) $value];
        }

        $user = $miss || $constraints === [] ? null : $this->firstMatching($constraints);

        if ($user === null && ! $miss && $login !== null && str_contains($login, '@')) {
            $user = $this->firstMatching(array_map(
                static fn ($constraint) => is_array($constraint) && $constraint[0] === 'user_login' ? ['user_email', $constraint[1]] : $constraint,
                $constraints
            ));
        }

        if (($miss || $constraints !== []) && array_key_exists('password', $credentials)) {
            // Chosen on a hit too, so both pay the same cache round-trip.
            $dummy = $this->dummyHash();

            if ($user === null) {
                // Same work as a wrong password, so a miss doesn't show which accounts exist.
                $password = $credentials['password'];
                $this->verifyPassword(is_string($password) || is_int($password) ? $password : '', $dummy);
            }
        }

        return $user;
    }

    /**
     * Whether the password matches the stored hash, in any format WordPress
     * has used. Multisite spam or deleted users are refused.
     *
     * @param  array<array-key, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        $password = $credentials['password'] ?? null;

        if (! is_string($password) && ! is_int($password)) {
            return false;
        }

        $valid = $this->verifyPassword($password, $user->getAuthPassword());

        // Checked after the hash, so a refused user takes as long as any other.
        if (! $valid || ($user instanceof User && $user->isRefusedLogin())) {
            return false;
        }

        if ($this->rehashOnLogin()) {
            $this->rehash($user, $password, true);
        }

        return true;
    }

    /**
     * Rewrites the hash in the site's format when it is older, if
     * pressbridge.auth.rehash_on_login is on or $force is true.
     *
     * @param  array<array-key, mixed>  $credentials
     */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        if (! $force && ! $this->rehashOnLogin()) {
            return;
        }

        $password = $credentials['password'] ?? null;

        if (! is_string($password) && ! is_int($password)) {
            return;
        }

        $this->rehash($user, $password, false);
    }

    /**
     * The user model class this provider looks users up with.
     *
     * @return class-string<User>
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * Checks a password against a hash in any format WordPress has used.
     *
     * @param  string|int  $password
     */
    protected function verifyPassword(#[\SensitiveParameter] $password, string $hash): bool
    {
        return (new WordPressHasher)->check($password, $hash);
    }

    /**
     * @return Builder<User>
     */
    protected function newQuery(): Builder
    {
        $model = $this->model;

        return (new $model)->newQuery();
    }

    /**
     * @param  list<Closure|array{string, string}>  $constraints
     */
    private function firstMatching(array $constraints): ?User
    {
        $query = $this->newQuery();

        foreach ($constraints as $constraint) {
            if ($constraint instanceof Closure) {
                $constraint($query);
            } else {
                $query->where($constraint[0], '=', $constraint[1]);
            }
        }

        $user = $query->first();

        return $user instanceof User ? $user : null;
    }

    /**
     * Writes a new hash in the site's format, and clears user_activation_key,
     * only if the stored hash is still the one the password was checked
     * against: a password changed meanwhile is never overwritten. Other
     * unsaved changes on the model stay pending.
     *
     * @param  string|int  $password
     * @param  bool  $verified  Whether the password was just checked against the stored hash.
     */
    private function rehash(Authenticatable $user, #[\SensitiveParameter] $password, bool $verified): void
    {
        if (! $user instanceof User || ! $user->exists || ! $user->passwordNeedsRehash()) {
            return;
        }

        $current = $user->getAuthPassword();

        if ($current === '' || (! $verified && ! $this->verifyPassword($password, $current))) {
            return;
        }

        $new = $user->passwordHasher()->make($password);

        // make() trims the password as WordPress does; never write a hash the typed password won't match.
        if (! $this->verifyPassword($password, $new)) {
            return;
        }

        try {
            // The stored value is matched in SQL, not compared here.
            $updated = $user->newQuery()
                ->whereKey($user->getKey())
                ->where('user_pass', '=', $current)
                ->update(['user_pass' => $new, 'user_activation_key' => '']);
        } catch (Throwable $e) {
            // The query error would carry the hashes in its bindings: report the failure without them.
            throw new RuntimeException(sprintf('The password hash of user %s could not be upgraded (%s).', (string) $user->getKey(), get_class($e)));
        }

        if ($updated !== 1) {
            return;
        }

        $columns = ['user_pass' => $new, 'user_activation_key' => ''];
        $user->setRawAttributes(array_merge($user->getAttributes(), $columns));
        $user->syncOriginalAttributes(array_keys($columns));
    }

    private function rehashOnLogin(): bool
    {
        $config = ContainerConfig::repository();

        return $config !== null && filter_var($config->get(self::REHASH_KEY), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The dummy in the format the site writes, as far as that is known
     * without a query (config or a remembered answer). Otherwise phpass:
     * what a site without "$wp$" rows writes.
     */
    private function dummyHash(): string
    {
        $model = $this->model;

        return HashFormat::known(new $model) === WordPressHasher::FORMAT_WP_BCRYPT
            ? self::wpBcryptDummy()
            : self::DUMMY_PHPASS;
    }

    /**
     * The wp-bcrypt dummy at the bcrypt cost PHP writes, so checking it
     * costs what checking a real user's hash costs.
     */
    private static function wpBcryptDummy(): string
    {
        if (self::$wpBcryptDummy !== null) {
            return self::$wpBcryptDummy;
        }

        $cost = defined('PASSWORD_BCRYPT_DEFAULT_COST')
            ? (int) constant('PASSWORD_BCRYPT_DEFAULT_COST')
            : (int) (password_get_info(password_hash('', PASSWORD_BCRYPT))['options']['cost'] ?? 0);

        if ($cost === 10) {
            return self::$wpBcryptDummy = self::DUMMY_WP_BCRYPT_10;
        }

        if ($cost === 12) {
            return self::$wpBcryptDummy = self::DUMMY_WP_BCRYPT_12;
        }

        return self::$wpBcryptDummy = (new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT))->make('');
    }
}
