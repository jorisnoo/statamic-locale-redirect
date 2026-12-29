<?php

namespace Noo\LocaleRedirect;

use Illuminate\Http\Request;
use Statamic\StaticCaching\UrlExcluder;

/**
 * Keeps the language-dependent root and unprefixed migration misses out of
 * the static cache. Statamic matches its own exclusions against the URL
 * relative to the current site, where "/" would also match every site's
 * homepage in a multisite with path prefixes.
 */
class RootUrlExcluder implements UrlExcluder
{
    public function __construct(
        private UrlExcluder $excluder,
    ) {}

    public static function excludeMigrationMiss(Request $request): void
    {
        // The origin was checked before lookup. Statamic may normalize the
        // port and query string before checking exclusions on the way out.
        $request->attributes->set(self::class, self::path($request->url()));
    }

    public function isExcluded(string $url): bool
    {
        $path = self::path($url);

        return $path === self::path(url('/'))
            || $path === request()->attributes->get(self::class)
            || $this->excluder->isExcluded($url);
    }

    private static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
