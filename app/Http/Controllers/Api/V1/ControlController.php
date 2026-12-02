<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateCommandRequest;
use App\Http\Requests\Api\V1\CreateDosingRequest;
use App\Http\Responses\ApiV1Response;
use App\Repositories\Core\ControlRepository;
use App\Services\ApiV1Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ControlController extends Controller
{
    public function __construct(
        private readonly ControlRepository $control,
        private readonly ApiV1Idempotency $idempotency,
    ) {}

    public function commands(Request $request): JsonResponse
    {
        $query = $this->pageQuery($request);
        $page = $this->control->commandPage($query['limit'], $query['cursor']);

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function storeCommand(CreateCommandRequest $request, string $site_key): JsonResponse
    {
        return $this->idempotent(
            $request,
            $site_key,
            'commands.create',
            fn (): array => ['data' => $this->control->createCommand($request->validated()), 'status' => 202],
        );
    }

    public function showCommand(Request $request, string $site_key, string $command_uuid): JsonResponse
    {
        $command = $this->control->findCommand($command_uuid);

        return $command === null
            ? ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested command was not found.')
            : ApiV1Response::success($request, $command);
    }

    public function storeDosing(CreateDosingRequest $request, string $site_key): JsonResponse
    {
        return $this->idempotent(
            $request,
            $site_key,
            'dosing.create',
            fn (): array => ['data' => $this->control->createDosingRequest($request->validated()), 'status' => 202],
        );
    }

    public function showDosing(Request $request, string $site_key, string $request_uuid): JsonResponse
    {
        $dosing = $this->control->findDosingRequest($request_uuid);

        return $dosing === null
            ? ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested dosing request was not found.')
            : ApiV1Response::success($request, $dosing);
    }

    public function nutrientApplications(Request $request): JsonResponse
    {
        $query = $this->pageQuery($request);
        $page = $this->control->nutrientApplicationPage($query['limit'], $query['cursor']);

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    private function idempotent(Request $request, string $siteKey, string $operation, callable $callback): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $key)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', [
                'Idempotency-Key' => ['Idempotency-Key must be a UUID.'],
            ]);
        }

        return $this->idempotency->execute($request, $siteKey, $operation, $key, $request->validated(), $callback);
    }

    private function pageQuery(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if ($validator->fails()) {
            throw new \App\Exceptions\ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'One or more query fields are invalid.', $validator->errors()->toArray());
        }
        $validated = $validator->validated();

        return ['cursor' => $validated['cursor'] ?? null, 'limit' => (int) ($validated['limit'] ?? 50)];
    }
}
