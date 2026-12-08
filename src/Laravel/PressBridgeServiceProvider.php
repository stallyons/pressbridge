<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\ServiceProvider;

class PressBridgeServiceProvider extends ServiceProvider
{
    private bool $usingCorcelConfig = false;

    public function register(): void
    {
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

    private function configPath(): string
    {
        return dirname(__DIR__, 2).'/config/pressbridge.php';
    }
}
