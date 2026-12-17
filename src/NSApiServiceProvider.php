<?php

namespace RensPhilipsen\NSApi;

use Illuminate\Support\ServiceProvider;

class NSApiServiceProvider extends ServiceProvider
{

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/nsapi.php', 'nsapi');

        $this->app->singleton(NSApi::class, function ($app) {
            $api = new NSApi();
            $ttl = (int) $app['config']->get('nsapi.cache_ttl', 0);

            if ($ttl > 0) {
                $api->setCache($app['cache']->store($app['config']->get('nsapi.cache_store')), $ttl);
            }

            return $api;
        });

        $this->app->alias(NSApi::class, 'ns-api');
    }

    public function boot(): void
    {
        if (!$this->app->runningInConsole()) {
            return;
        }

        $destinationPath = function_exists('\\config_path')
            ? \config_path('nsapi.php')
            : $this->app->configPath('nsapi.php');

        $this->publishes([
            __DIR__ . '/../config/nsapi.php' => $destinationPath,
        ], 'config');
    }

}
