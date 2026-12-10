<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\ApplicationPasswordGuard;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Laravel\Console\DoctorCommand;
use Stallyons\PressBridge\Laravel\Console\FromCorcelCommand;
use Stallyons\PressBridge\Model\User;
use Throwable;

/**
 * Wires PressBridge into Laravel; auto-discovered, so apps never list it.
 * It merges config/pressbridge.php over the package defaults (or reads
 * config/corcel.php when that is the only file), adds the "pressbridge" auth
 * provider driver, the "pressbridge-app-password" guard and the "wordpress"
 * hash driver, registers the Corcel aliases when compat.corcel_aliases is
 * on, and, in the console, the pressbridge:doctor and
 * pressbridge:from-corcel commands and the pressbridge-config publish tag.
 */
class PressBridgeServiceProvider extends ServiceProvider
{
    public const CORCEL_INSTALLED_WARNING = 'PressBridge: Corcel is installed, so Corcel class aliases were not registered. Remove jgrossi/corcel or turn compat.corcel_aliases off.';

    private bool $usingCorcelConfig = false;

    private bool $corcelAliasesSkipped = false;

    /**
     * Registers the Corcel aliases and auth drivers, then merges the config
     * over the package defaults. With a cached config, the merge is skipped.
     */
    public function register(): void
    {
        // Before the cached-config return: the aliases are needed either way.
        $this->registerCorcelAliases();
        $this->registerAuthDrivers();
        $this->registerHashDriver();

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

    /**
     * In the console only: offers the config for publishing, adds the commands
     * and logs the Corcel warnings.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            $this->configPath() => $this->app->configPath('pressbridge.php'),
        ], 'pressbridge-config');

        if (class_exists(Command::class)) {
            $this->commands([DoctorCommand::class, FromCorcelCommand::class]);
        }

        // Console only, so web requests don't log it each time.
        if ($this->corcelAliasesSkipped && $this->app->bound('log')) {
            $this->app->make('log')->warning(self::CORCEL_INSTALLED_WARNING);
        }

        if ($this->usingCorcelConfig && $this->app->bound('log')) {
            $this->app->make('log')->info(
                'PressBridge is using config/corcel.php. Run "php artisan vendor:publish --tag=pressbridge-config" to switch to config/pressbridge.php.'
            );
        }
    }

    /**
     * Registers the Corcel class aliases when compat.corcel_aliases is on.
     * They are skipped when Corcel is installed, with a warning in boot()
     * (console only).
     */
    private function registerCorcelAliases(): void
    {
        if (! self::corcelCompatEnabled($this->app)) {
            return;
        }

        $this->corcelAliasesSkipped = ! CorcelAliases::register();
    }

    /**
     * @param  mixed  $app
     */
    private static function corcelCompatEnabled($app): bool
    {
        $config = $app instanceof Container && $app->bound('config') ? $app->make('config') : null;

        return $config instanceof Repository
            && filter_var($config->get('pressbridge.compat.corcel_aliases'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Adds the "pressbridge" user provider driver (and "corcel" with the
     * compat switch on, unless Corcel itself is installed) once the app's
     * auth manager is resolved. Auth itself is never resolved or bound here,
     * so apps without it are unaffected.
     */
    private function registerAuthDrivers(): void
    {
        $this->callAfterResolving('auth', static function ($auth, $app): void {
            if (! is_object($auth) || ! method_exists($auth, 'provider')) {
                return;
            }

            $driver = static fn ($app, array $config): AuthUserProvider => new AuthUserProvider($config);
            $auth->provider('pressbridge', $driver);

            if (self::corcelCompatEnabled($app) && ! CorcelAliases::corcelInstalled()) {
                $auth->provider('corcel', $driver);
            }

            if (method_exists($auth, 'extend') && method_exists($auth, 'createUserProvider')) {
                $auth->extend('pressbridge-app-password', static fn ($app, string $name, array $config): ApplicationPasswordGuard => ApplicationPasswordGuard::fromAuthManager($auth, $app, $config));
            }
        });
    }

    /**
     * Adds the "wordpress" driver to the app's hash manager once it is
     * resolved. The hash manager is never resolved or bound here, and the
     * app's default driver is left as it is.
     */
    private function registerHashDriver(): void
    {
        $this->callAfterResolving('hash', static function ($hash): void {
            if (! is_object($hash) || ! method_exists($hash, 'extend')) {
                return;
            }

            // Named, not self::: Laravel 13 binds the creator to the hash manager.
            $hash->extend('wordpress', static fn (): WordPressHasher => PressBridgeServiceProvider::wordpressHasher());
        });
    }

    /**
     * A hasher writing the format the user provider writes (see HashFormat),
     * chosen when the driver is first used. An invalid hash_format still
     * throws; if the users table can't be read, it writes phpass, which
     * every WordPress version reads, so check() never depends on the table.
     *
     * @internal Public only so the driver creator can call it once Laravel
     *           has bound that creator to the hash manager.
     */
    public static function wordpressHasher(): WordPressHasher
    {
        $user = new User;
        $format = HashFormat::known($user);

        if ($format === null) {
            try {
                $format = HashFormat::for($user);
            } catch (Throwable $e) {
                $format = WordPressHasher::FORMAT_PHPASS;
                self::warnPhpassFallback($e);
            }
        }

        return new WordPressHasher($format);
    }

    /**
     * Logs that the driver fell back to phpass. Only the exception class and
     * code are written: a database error message can name the host, the user
     * or the query.
     */
    private static function warnPhpassFallback(Throwable $e): void
    {
        try {
            if (Log::getFacadeRoot() === null) {
                return;
            }

            Log::warning(sprintf(
                'PressBridge: the wordpress hash driver could not read the users table (%s, code %s), so it writes phpass hashes for the rest of this process.',
                get_class($e),
                (string) $e->getCode()
            ));
        } catch (Throwable $logFailure) {
            // No usable logger: the driver works without the line.
        }
    }

    private function configPath(): string
    {
        return dirname(__DIR__, 2).'/config/pressbridge.php';
    }
}
