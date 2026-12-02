<?php

namespace Noo\LocaleRedirect;

use Illuminate\Routing\Router;
use Statamic\Providers\AddonServiceProvider;
use Statamic\StaticCaching\UrlExcluder;

class ServiceProvider extends AddonServiceProvider
{
    public function bootAddon(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/locale-redirect.php', 'statamic.locale-redirect');

        $this->publishes([
            __DIR__ . '/../config/locale-redirect.php' => config_path('statamic/locale-redirect.php'),
        ], 'locale-redirect');

        if (config('statamic.routes.enabled')) {
            // Statamic 5 creates this group after addon boot; push also initializes it.
            $this->app->make(Router::class)->pushMiddlewareToGroup('statamic.web', LocaleRedirectMiddleware::class);
            $this->app->extend(UrlExcluder::class, fn (UrlExcluder $excluder) => new RootUrlExcluder($excluder));
        }
    }
}
