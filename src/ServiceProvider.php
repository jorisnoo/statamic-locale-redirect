<?php

namespace Noo\LocaleRedirect;

use Illuminate\Routing\Router;
use Statamic\Providers\AddonServiceProvider;
use Statamic\StaticCaching\Middleware\Cache;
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
            // Laravel calls this immediately and again after Statamic 5 builds the group.
            $this->app->booted(function () {
                $router = $this->app->make(Router::class);
                $group = array_values(array_diff(
                    $router->getMiddlewareGroups()['statamic.web'] ?? [],
                    [LocaleRedirectMiddleware::class, ExcludeMigrationMiss::class],
                ));

                // Redirect before cache reads, but inspect misses before cache writes.
                $cache = array_search(Cache::class, $group, true);
                if ($cache === false) {
                    $group[] = LocaleRedirectMiddleware::class;
                } else {
                    array_splice($group, $cache, 1, [
                        LocaleRedirectMiddleware::class,
                        Cache::class,
                        ExcludeMigrationMiss::class,
                    ]);
                }

                $router->middlewareGroup('statamic.web', $group);
            });

            $this->app->extend(UrlExcluder::class, fn (UrlExcluder $excluder) => new RootUrlExcluder($excluder));
        }
    }
}
