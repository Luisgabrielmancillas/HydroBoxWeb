<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireConfiguredCoreDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredDevice = config('hydrobox.core_device_key');
        if (! is_string($configuredDevice)
            || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $configuredDevice) !== 1) {
            return ApiV1Response::problem(
                $request,
                503,
                'service.unavailable',
                'Service unavailable',
                'The Core Edge device binding is not configured.',
            );
        }

        $principal = $request->attributes->get('hydrobox_edge_principal');
        if (! $principal instanceof EdgePrincipal
            || ! hash_equals($configuredDevice, $principal->device_key)) {
            return ApiV1Response::problem(
                $request,
                404,
                'resource.not_found',
                'Resource not found',
                'The requested device feed was not found.',
            );
        }

        return $next($request);
    }
}
