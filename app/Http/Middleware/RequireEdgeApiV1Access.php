<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireEdgeApiV1Access
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $principal = $request->user();

        if (! $principal instanceof EdgePrincipal || ! $principal->tokenCan($scope)) {
            return ApiV1Response::problem(
                $request,
                403,
                'authorization.scope_denied',
                'Scope denied',
                'The authenticated principal cannot perform this operation.',
            );
        }

        if (! $principal->is_active || ! hash_equals($principal->site_key, (string) $request->route('site_key'))) {
            return ApiV1Response::problem(
                $request,
                404,
                'resource.not_found',
                'Resource not found',
                'The requested site was not found.',
            );
        }

        $request->attributes->set('hydrobox_edge_principal', $principal);

        return $next($request);
    }
}
