<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Models\User;
use App\Repositories\Core\AlertRepository;
use App\Services\AcknowledgeOpenAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AlertController extends Controller
{
    public function __construct(private readonly AlertRepository $alerts) {}

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
            'status_key' => ['sometimes', 'string', 'in:open,acknowledged,resolved'],
            'severity' => ['sometimes', 'string', 'in:info,warning,critical'],
        ]);
        if ($validator->fails()) {
            throw new ApiV1Exception(
                422,
                'request.validation_failed',
                'Validation failed',
                'One or more query fields are invalid.',
                $validator->errors()->toArray(),
            );
        }
        $query = $validator->validated();
        $page = $this->alerts->page(
            (int) ($query['limit'] ?? 50),
            $query['cursor'] ?? null,
            $query['status_key'] ?? null,
            $query['severity'] ?? null,
        );

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function acknowledge(Request $request, string $site_key, string $alert_uuid): JsonResponse
    {
        if (! Str::isUuid($alert_uuid)) {
            return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested alert was not found.');
        }
        $key = (string) $request->header('Idempotency-Key');
        if (! Str::isUuid($key)) {
            return ApiV1Response::problem(
                $request,
                422,
                'request.validation_failed',
                'Validation failed',
                'Idempotency-Key must be a UUID.',
                ['Idempotency-Key' => ['Idempotency-Key must be a UUID.']],
            );
        }
        $principal = $request->user();
        if (! $principal instanceof User || ! Str::isUuid($principal->api_uuid)) {
            return ApiV1Response::problem($request, 403, 'authorization.scope_denied', 'Scope denied', 'The authenticated principal has no portable API identity.');
        }

        $result = $this->alerts->acknowledge(
            strtolower($alert_uuid),
            strtolower($principal->api_uuid),
            strtolower($key),
        );

        return ApiV1Response::success($request, $result['alert'], 201);
    }

    public function acknowledgeOpen(Request $request, string $site_key, AcknowledgeOpenAlerts $action): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (! Str::isUuid($key)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.');
        }
        $principal = $request->user();
        if (! $principal instanceof User || ! Str::isUuid($principal->api_uuid)) {
            return ApiV1Response::problem($request, 403, 'authorization.scope_denied', 'Scope denied', 'The authenticated principal has no portable API identity.');
        }

        return $action->execute($request, $site_key, $key);
    }
}
