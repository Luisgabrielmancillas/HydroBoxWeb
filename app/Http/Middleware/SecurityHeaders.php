<?php

namespace App\Http\Middleware;

use App\Services\Camera\CameraRelayOrigin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $policy = "frame-ancestors 'none'; base-uri 'self'; form-action 'self'";
        if ($request->routeIs('scada.index')) {
            $sources = ["'self'"];
            if ($origin = CameraRelayOrigin::configured()) {
                $sources[] = $origin;
            }
            // Vite HMR only for explicitly local development, never production.
            $vite = app(\Illuminate\Foundation\Vite::class);
            if (app()->environment('local') && $vite->isRunningHot()) {
                $hot = file_get_contents($vite->hotFile(), false, null, 0, 2049);
                if ($dev = CameraRelayOrigin::fromUrl(trim($hot ?: ''), true)) {
                    $sources[] = $dev;
                    $sources[] = preg_replace('/\Ahttp/', 'ws', $dev);
                }
            }
            $policy .= '; connect-src '.implode(' ', array_unique($sources));
        }
        $response->headers->set(
            'Content-Security-Policy',
            $policy,
        );

        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains',
            );
        }

        return $response;
    }
}
