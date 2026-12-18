<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The ERP adapter is swapped for a fake in tests and for an HTTP client later.
        $this->app->bind(\App\Integration\ErpClient::class, \App\Integration\NullErpClient::class);
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
