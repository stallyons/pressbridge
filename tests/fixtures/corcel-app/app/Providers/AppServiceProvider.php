<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'post' => 'Corcel\Model\Post',
            'Corcel\Model\Post' => \App\Models\Event::class,
        ]);
    }
}
