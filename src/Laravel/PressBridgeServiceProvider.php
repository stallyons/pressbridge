<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel;

use Illuminate\Support\ServiceProvider;

class PressBridgeServiceProvider extends ServiceProvider
{
    private bool $usingCorcelConfig = false;

    public function register(): void
    {
        $this->usingCorcelConfig = CorcelConfigFallback::apply($this->app->make('config'));

        $this->mergeConfigFrom($this->configPath(), 'pressbridge');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                $this->configPath() => $this->app->configPath('pressbridge.php'),
            ], 'pressbridge-config');
        }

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
