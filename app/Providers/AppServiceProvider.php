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
        // Standalone shop by default; the HTTP adapter is used only when an ERP is configured.
        $this->app->bind(\App\Integration\ErpClient::class, function () {
            return config('services.erp.enabled')
                ? \App\Integration\Http\HttpErpClient::fromConfig()
                : new \App\Integration\NullErpClient;
        });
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
