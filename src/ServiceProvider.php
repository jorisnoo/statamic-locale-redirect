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
            // Laravel calls this immediately and again after Statamic 5 finishes
            // building the group. Keep the redirect inside the cache middleware
            // so it can exclude a 404 before Statamic stores the response.
            $this->app->booted(function () {
                $router = $this->app->make(Router::class);
                $group = $router->getMiddlewareGroups()['statamic.web'] ?? [];

                $router->middlewareGroup('statamic.web', [
                    ...array_diff($group, [LocaleRedirectMiddleware::class]),
                    LocaleRedirectMiddleware::class,
                ]);
            });

            $this->app->extend(UrlExcluder::class, fn (UrlExcluder $excluder) => new RootUrlExcluder($excluder));
        }
    }
}
