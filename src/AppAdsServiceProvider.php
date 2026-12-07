<?php

namespace Maya719\AppAds;

use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Maya719\AppAds\Http\Controllers\AppAdsTxtController;
use Maya719\AppAds\Http\Controllers\FileController;
use Maya719\AppAds\Http\Controllers\RevisionController;
use Maya719\AppAds\Http\Controllers\ValidateController;
use Maya719\AppAds\Http\Middleware\AuthenticateToken;
use Maya719\AppAds\Validation\ProviderRules;

class AppAdsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/app-ads.php', 'app-ads');

        $this->app->singleton(ProviderRules::class, fn ($app) => new ProviderRules(
            (array) $app['config']->get('app-ads.providers', [])
        ));

        $this->app->singleton(AppAdsManager::class, fn ($app) => new AppAdsManager(
            $app['cache']->store($app['config']->get('app-ads.cache.store')),
            (string) $app['config']->get('app-ads.cache.key', 'app-ads.txt'),
        ));
    }

    public function boot(): void
    {
        $this->registerRoutes();

        // The file is stored exactly as sent: don't let the app's global
        // TrimStrings middleware strip its leading/trailing whitespace.
        $prefix = trim((string) $this->app['config']->get('app-ads.api.prefix', 'api/app-ads'), '/');
        TrimStrings::skipWhen(fn (Request $request) => $request->is($prefix, $prefix.'/*'));

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/app-ads.php' => config_path('app-ads.php'),
            ], 'app-ads-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'app-ads-migrations');

            $this->commands([
                Console\ImportCommand::class,
                Console\ExportCommand::class,
                Console\CheckCommand::class,
                Console\PruneRevisionsCommand::class,
            ]);
        }
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $config = $this->app['config'];
        $router = $this->app['router'];

        if ($config->get('app-ads.route.enabled', true)) {
            // No middleware group: no session, no cookies, no CSRF.
            $router->get(ltrim((string) $config->get('app-ads.route.path', 'app-ads.txt'), '/'), AppAdsTxtController::class)
                ->name('app-ads.txt');
        }

        if ($config->get('app-ads.api.enabled', true)) {
            $router->group([
                'prefix' => trim((string) $config->get('app-ads.api.prefix', 'api/app-ads'), '/'),
                'middleware' => array_merge((array) $config->get('app-ads.api.middleware', ['api']), [AuthenticateToken::class]),
                'as' => 'app-ads.',
            ], function ($router) {
                $router->get('file', [FileController::class, 'show'])->name('file.show');
                $router->put('file', [FileController::class, 'update'])->name('file.update');
                $router->post('validate', ValidateController::class)->name('validate');
                $router->get('revisions', [RevisionController::class, 'index'])->name('revisions.index');
                $router->get('revisions/{id}', [RevisionController::class, 'show'])->whereNumber('id')->name('revisions.show');
                $router->post('revisions/{id}/restore', [RevisionController::class, 'restore'])->whereNumber('id')->name('revisions.restore');
            });
        }
    }
}
