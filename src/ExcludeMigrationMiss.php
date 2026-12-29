<?php

namespace Noo\LocaleRedirect;

use Closure;
use Illuminate\Http\Request;

class ExcludeMigrationMiss
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        // Publishing invalidates the prefixed URL, but not this old link.
        if ($request->attributes->get(UnprefixedUrlRedirectMiddleware::class) && $response->getStatusCode() === 404) {
            RootUrlExcluder::excludeMigrationMiss($request);
        }

        return $response;
    }
}
