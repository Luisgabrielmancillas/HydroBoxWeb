<?php

use App\Http\Middleware\AssignApiV1RequestId;
use Illuminate\Http\Request;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Response;

function observabilityTestLogger(): AbstractLogger
{
    return new class extends AbstractLogger
    {
        public array $records = [];

        public function log($level, string|\Stringable $message, array $context = []): void
        {
            $this->records[] = [
                'level' => $level,
                'message' => (string) $message,
                'context' => $context,
            ];
        }
    };
}

function observabilityRoute(array $parameters = []): object
{
    return new class($parameters)
    {
        public function __construct(private readonly array $parameters) {}

        public function uri(): string
        {
            return 'api/v1/sites/{site_key}/commands/{command_uuid}';
        }

        public function parameter(string $name): mixed
        {
            return $this->parameters[$name] ?? null;
        }
    };
}

it('logs a bounded API request context with the response request id', function () {
    $commandUuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $logger = observabilityTestLogger();
    $request = Request::create(
        "/api/v1/sites/university-lab/commands/{$commandUuid}",
        'GET',
        server: ['HTTP_AUTHORIZATION' => 'Bearer must-not-appear'],
    );
    $request->setRouteResolver(fn () => observabilityRoute([
        'site_key' => 'university-lab',
        'command_uuid' => $commandUuid,
    ]));

    $response = (new AssignApiV1RequestId($logger))->handle(
        $request,
        fn (): Response => new Response('', 200),
    );

    expect($logger->records)->toHaveCount(1)
        ->and($logger->records[0]['message'])->toBe('api.v1.request.completed')
        ->and($logger->records[0]['context']['request_id'])
        ->toBe($response->headers->get('X-Request-Id'))
        ->and($logger->records[0]['context']['route'])
        ->toBe('api/v1/sites/{site_key}/commands/{command_uuid}')
        ->and($logger->records[0]['context']['site_key'])->toBe('university-lab')
        ->and($logger->records[0]['context']['command_uuid'])->toBe($commandUuid)
        ->and(json_encode($logger->records, JSON_THROW_ON_ERROR))
        ->not->toContain('must-not-appear');
});

it('logs only exception type when an API request fails', function () {
    $logger = observabilityTestLogger();
    $request = Request::create('/api/v1/auth/token', 'POST', [
        'password' => 'request-secret',
    ]);
    $request->setRouteResolver(fn () => observabilityRoute());

    expect(fn () => (new AssignApiV1RequestId($logger))->handle(
        $request,
        fn (): Response => throw new \RuntimeException('exception-secret'),
    ))->toThrow(\RuntimeException::class, 'exception-secret');

    expect($logger->records)->toHaveCount(1)
        ->and($logger->records[0]['message'])->toBe('api.v1.request.failed')
        ->and($logger->records[0]['context']['exception_type'])->toBe(\RuntimeException::class)
        ->and(json_encode($logger->records, JSON_THROW_ON_ERROR))
        ->not->toContain('request-secret')
        ->not->toContain('exception-secret');
});
