<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireConfiguredCoreSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredSite = config('hydrobox.core_site_key');
        if (! is_string($configuredSite) || $configuredSite === '') {
            return ApiV1Response::problem(
                $request,
                503,
                'service.unavailable',
                'Service unavailable',
                'The Core site binding is not configured.',
            );
        }

        if (! hash_equals($configuredSite, (string) $request->route('site_key'))) {
            return ApiV1Response::problem(
                $request,
                404,
                'resource.not_found',
                'Resource not found',
                'The requested site was not found.',
            );
        }

        return $next($request);
    }
}
