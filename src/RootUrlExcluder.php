<?php

namespace Noo\LocaleRedirect;

use Statamic\StaticCaching\UrlExcluder;

/**
 * Keeps the root out of the static cache, since its response depends on the
 * visitor's language. Statamic matches its own exclusions against the URL
 * relative to the current site, where "/" would also match every site's
 * homepage in a multisite with path prefixes.
 */
class RootUrlExcluder implements UrlExcluder
{
    public function __construct(
        private UrlExcluder $excluder,
    ) {}

    public function isExcluded(string $url): bool
    {
        return $this->path($url) === $this->path(url('/')) || $this->excluder->isExcluded($url);
    }

    private function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
