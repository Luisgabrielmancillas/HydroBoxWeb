<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AssignApiV1RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = ApiV1Response::requestId($request);
        $response = $next($request);
        if (! $response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $requestId);
        }

        return $response;
    }
}
