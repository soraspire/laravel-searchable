<?php

namespace Soraspire\Searchable;

use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    /**
     * Register the shared binding.
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/searchable.php', 'searchable');
    }

    /**
     * Publish the package configuration.
     */
    public function boot()
    {
        $this->publishes([
            __DIR__ . '/../config/searchable.php' => config_path('searchable.php'),
        ], 'config');
    }
}
