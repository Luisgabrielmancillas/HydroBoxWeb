<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiV1Response;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AssignApiV1RequestId
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = ApiV1Response::requestId($request);
        $startedAt = hrtime(true);
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->logger->error('api.v1.request.failed', [
                ...$this->context($request, $requestId, $startedAt),
                'outcome' => 'failed',
                'exception_type' => $exception::class,
            ]);

            throw $exception;
        }
        if (! $response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $requestId);
        }
        $this->logger->info('api.v1.request.completed', [
            ...$this->context($request, $requestId, $startedAt),
            'outcome' => 'completed',
            'status' => $response->getStatusCode(),
        ]);

        return $response;
    }

    private function context(Request $request, string $requestId, int $startedAt): array
    {
        $route = $request->route();
        $context = [
            'request_id' => $requestId,
            'component' => 'api_v1',
            'operation' => $request->method(),
            'route' => is_object($route) && method_exists($route, 'uri')
                ? $route->uri()
                : 'unresolved',
            'duration_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 3),
        ];
        if (! is_object($route) || ! method_exists($route, 'parameter')) {
            return $context;
        }

        foreach (['command_uuid', 'cycle_uuid', 'request_uuid', 'rule_uuid'] as $name) {
            $value = $route->parameter($name);
            if (is_string($value) && Str::isUuid($value)) {
                $context[$name] = $value;
            }
        }
        $siteKey = $route->parameter('site_key');
        if (is_string($siteKey) && preg_match('/^[a-z][a-z0-9_-]{2,63}$/', $siteKey) === 1) {
            $context['site_key'] = $siteKey;
        }

        return $context;
    }
}
