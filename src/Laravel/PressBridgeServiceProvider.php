<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Stallyons\PressBridge\Laravel\Auth\ApplicationPasswordGuard;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;

class PressBridgeServiceProvider extends ServiceProvider
{
    private bool $usingCorcelConfig = false;

    public function register(): void
    {
        $this->registerAuthDrivers();

        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');
        $this->usingCorcelConfig = CorcelConfigFallback::apply($config);

        $user = $config->get('pressbridge', []);
        $config->set('pressbridge', ConfigDefaults::merge(
            require $this->configPath(),
            is_array($user) ? $user : []
        ));
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            $this->configPath() => $this->app->configPath('pressbridge.php'),
        ], 'pressbridge-config');

        if ($this->usingCorcelConfig && $this->app->bound('log')) {
            $this->app->make('log')->info(
                'PressBridge is using config/corcel.php. Run "php artisan vendor:publish --tag=pressbridge-config" to switch to config/pressbridge.php.'
            );
        }
    }

    /**
     * Adds the "pressbridge" user provider driver (and "corcel" with the
     * compat switch on) once the app's auth manager is resolved. Auth itself
     * is never resolved or bound here, so apps without it are unaffected.
     */
    private function registerAuthDrivers(): void
    {
        $this->callAfterResolving('auth', static function ($auth, $app): void {
            if (! is_object($auth) || ! method_exists($auth, 'provider')) {
                return;
            }

            $driver = static fn ($app, array $config): AuthUserProvider => new AuthUserProvider($config);
            $auth->provider('pressbridge', $driver);

            $config = $app instanceof Container && $app->bound('config') ? $app->make('config') : null;

            if ($config instanceof Repository && filter_var($config->get('pressbridge.compat.corcel_aliases'), FILTER_VALIDATE_BOOLEAN)) {
                $auth->provider('corcel', $driver);
            }

            if (method_exists($auth, 'extend') && method_exists($auth, 'createUserProvider')) {
                $auth->extend('pressbridge-app-password', static fn ($app, string $name, array $config): ApplicationPasswordGuard => self::applicationPasswordGuard($auth, $app, $config));
            }
        });
    }

    /**
     * The "pressbridge-app-password" guard, following the current request
     * (also under Octane, where the request is rebound).
     *
     * @param  array<string, mixed>  $config  The auth.guards entry.
     */
    private static function applicationPasswordGuard(object $auth, mixed $app, array $config): ApplicationPasswordGuard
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
        $guard = new ApplicationPasswordGuard($provider, $request instanceof Request ? $request : null);

        if ($app instanceof IlluminateContainer) {
            $app->refresh('request', $guard, 'setRequest');
        }

        return $guard;
    }

    private function configPath(): string
    {
        return dirname(__DIR__, 2).'/config/pressbridge.php';
    }
}
