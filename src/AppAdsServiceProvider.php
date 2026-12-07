<?php

namespace Maya719\AppAds;

use Illuminate\Support\ServiceProvider;

class AppAdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/app-ads.php', 'app-ads');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/app-ads.php' => config_path('app-ads.php'),
            ], 'app-ads-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'app-ads-migrations');
        }
    }
}
