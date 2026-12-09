<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel\Auth;

use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Stallyons\PressBridge\Hashing\FastHash;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\ContainerConfig;

/**
 * A stateless guard for API routes: reads "Authorization: Basic" credentials
 * from the request and accepts a WordPress application password for that
 * user (login name, or email). The account password is not accepted, and
 * multisite spam or deleted users are refused. No session, no cookie: each
 * request carries its own credentials.
 *
 * A plain HTTP request is refused unless
 * pressbridge.auth.application_passwords.require_https is false or the app
 * runs in the local environment.
 *
 * The matched application password is available from applicationPassword(),
 * without its hash.
 *
 * @phpstan-import-type ApplicationPasswordItem from User
 */
class ApplicationPasswordGuard implements Guard
{
    /**
     * A "$generic$" hash checked when no user matched, so a miss does the
     * same hashing as a wrong password for a 6.8+ application password.
     */
    private const DUMMY_HASH = '$generic$FaQQMi5MYiibd0_H7B8hB5NOd8AazudsIH38l7Fq';

    /** The setting that refuses application passwords over plain HTTP. */
    private const REQUIRE_HTTPS_KEY = 'pressbridge.auth.application_passwords.require_https';

    private AuthUserProvider $provider;

    private ?Request $request;

    private ?Authenticatable $user = null;

    /** @var ApplicationPasswordItem|null */
    private ?array $applicationPassword = null;

    /** Whether the current request's credentials were already checked. */
    private bool $resolved = false;

    /** The app the guard was built for: its environment decides whether HTTP is allowed. */
    private ?Container $app;

    /**
     * Without an app, plain HTTP is always refused.
     */
    public function __construct(AuthUserProvider $provider, ?Request $request = null, ?Container $app = null)
    {
        $this->provider = $provider;
        $this->request = $request;
        $this->app = $app;
    }

    /**
     * The "pressbridge-app-password" guard, following the current request
     * (also under Octane, where the request is rebound). Called by the
     * service provider's driver callback; that callback is re-scoped to the
     * auth manager on newer Laravel versions, so it names this class in full
     * rather than relying on self::.
     *
     * @param  array<string, mixed>  $config  The auth.guards entry.
     */
    public static function fromAuthManager(object $auth, mixed $app, array $config): self
    {
        $provider = method_exists($auth, 'createUserProvider') ? $auth->createUserProvider($config['provider'] ?? null) : null;

        if (! $provider instanceof AuthUserProvider) {
            throw new InvalidArgumentException(sprintf(
                'The pressbridge-app-password guard needs a user provider of class %s (driver "pressbridge"); got %s.',
                AuthUserProvider::class,
                is_object($provider) ? get_class($provider) : 'none'
            ));
        }

        $request = $app instanceof Container && $app->bound('request') ? $app->make('request') : null;
        $guard = new self($provider, $request instanceof Request ? $request : null, $app instanceof Container ? $app : null);

        if ($app instanceof IlluminateContainer) {
            $app->refresh('request', $guard, 'setRequest');
        }

        return $guard;
    }

    /**
     * The user the request's application password belongs to, or null.
     * Checked once per request.
     */
    public function user(): ?Authenticatable
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $request = $this->request;

        // Basic credentials sent in the clear are refused before any work is done.
        if ($request !== null && ! $request->isSecure() && $this->requiresHttps()) {
            return null;
        }

        $credentials = $request === null ? null : $this->basicCredentials($request);

        if ($request === null || $credentials === null) {
            return null;
        }

        $match = $this->attempt($credentials[0], $credentials[1], $request->ip());

        if ($match !== null) {
            [$this->user, $this->applicationPassword] = $match;
        }

        return $this->user;
    }

    /**
     * Whether the request carries a valid application password.
     */
    public function check(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Whether the request carries no valid application password.
     */
    public function guest(): bool
    {
        return ! $this->check();
    }

    /**
     * @return int|string|null
     */
    public function id()
    {
        $user = $this->user();

        if ($user === null) {
            return null;
        }

        $id = $user->getAuthIdentifier();

        return is_int($id) || is_string($id) ? $id : null;
    }

    /**
     * Whether "username" (login name or email) and "password" (an
     * application password) match. Sets no user and records no use.
     *
     * @param  array<array-key, mixed>  $credentials
     */
    public function validate(#[\SensitiveParameter] array $credentials = []): bool
    {
        $login = $credentials['username'] ?? null;
        $password = $credentials['password'] ?? null;

        if (! is_string($login) || $login === '' || ! is_string($password) || $password === '') {
            return false;
        }

        return $this->attempt($login, $password, null) !== null;
    }

    /**
     * Whether a user is already known (set, or found from the request),
     * without reading the request's credentials.
     */
    public function hasUser(): bool
    {
        return $this->user !== null;
    }

    /**
     * @return $this
     */
    public function setUser(Authenticatable $user)
    {
        $this->user = $user;
        $this->applicationPassword = null;
        $this->resolved = true;

        return $this;
    }

    /**
     * Switches to another request; the user is checked again from its
     * credentials.
     */
    public function setRequest(Request $request): static
    {
        $this->request = $request;
        $this->user = null;
        $this->applicationPassword = null;
        $this->resolved = false;

        return $this;
    }

    /**
     * The application password the current request used (uuid, app_id,
     * name, created, last_used, last_ip; never the hash), or null.
     *
     * @return ApplicationPasswordItem|null
     */
    public function applicationPassword(): ?array
    {
        $this->user();

        return $this->applicationPassword;
    }

    /**
     * The user provider the guard looks users up with.
     */
    public function getProvider(): AuthUserProvider
    {
        return $this->provider;
    }

    /**
     * The work a wrong application password costs, for a login that matched
     * no user: the same usermeta read (for user 0, which never exists) and
     * one fast hash. Protected so tests can observe it.
     */
    protected function checkWithoutUser(#[\SensitiveParameter] string $password): void
    {
        $model = $this->provider->getModel();
        $nobody = new $model;
        $nobody->setAttribute($nobody->getKeyName(), 0);
        $nobody->meta()->where('meta_key', User::APPLICATION_PASSWORDS_KEY)->first();

        FastHash::check((string) preg_replace('/[^A-Za-z0-9]/', '', $password), self::DUMMY_HASH);
    }

    /**
     * The user and the matched item, or null.
     *
     * @return array{0: User, 1: ApplicationPasswordItem}|null
     */
    private function attempt(string $login, #[\SensitiveParameter] string $password, ?string $ip): ?array
    {
        // A login that is not UTF-8 can't name a WordPress user; refused before any query.
        if (preg_match('//u', $login) !== 1) {
            return null;
        }

        // Longer than any application password: refused before the lookup and the
        // per-item hashing, doing the work of a miss instead.
        if (strlen((string) preg_replace('/[^A-Za-z0-9]/', '', $password)) > User::APPLICATION_PASSWORD_MAX_LENGTH) {
            $this->checkWithoutUser($password);

            return null;
        }

        // No password key: the provider's account password check never runs.
        $user = $this->provider->retrieveByCredentials(['username' => $login]);

        if ($user === null) {
            $this->checkWithoutUser($password);

            return null;
        }

        // A refused user's password is still checked (same timing), but its use is never recorded.
        $refused = $user->isRefusedLogin();
        $item = $user->checkApplicationPassword($password, $refused ? null : $ip);

        if ($item === null || $refused) {
            return null;
        }

        return [$user, $item];
    }

    /**
     * Whether a plain HTTP request is refused: unless the setting is false
     * or the guard's app runs in the local environment, as WordPress allows
     * application passwords without HTTPS only locally.
     */
    private function requiresHttps(): bool
    {
        $config = ContainerConfig::repository();
        $setting = $config === null ? null : $config->get(self::REQUIRE_HTTPS_KEY);

        if ($setting !== null && ! filter_var($setting, FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $app = $this->app;

        return ! ($app !== null && method_exists($app, 'environment') && $app->environment('local') === true);
    }

    /**
     * The user and password from an "Authorization: Basic" header, or null
     * when the header is missing or malformed, or either part is empty.
     *
     * @return array{0: string, 1: string}|null
     */
    private function basicCredentials(Request $request): ?array
    {
        // Symfony also builds this header from PHP_AUTH_USER / PHP_AUTH_PW.
        $header = $request->headers->get('Authorization');

        if (! is_string($header) || preg_match('/^Basic +([A-Za-z0-9+\/=]+) *$/i', $header, $m) !== 1) {
            return null;
        }

        $decoded = base64_decode($m[1], true);

        if ($decoded === false || ! str_contains($decoded, ':')) {
            return null;
        }

        [$login, $password] = explode(':', $decoded, 2);

        if ($login === '' || $password === '') {
            return null;
        }

        return [$login, $password];
    }
}
