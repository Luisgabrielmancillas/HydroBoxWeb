<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use App\Models\User;
use App\Services\Camera\CameraSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CameraSessionController extends Controller
{
    public function __construct(private readonly CameraSessionService $sessions) {}

    public function store(Request $request, string $site_key): JsonResponse
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        if (! Str::isUuid($idempotencyKey)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', [
                'Idempotency-Key' => ['Idempotency-Key must be a UUID.'],
            ]);
        }
        /** @var User $user */
        $user = $request->user();

        return ApiV1Response::success(
            $request,
            $this->sessions->create($user, $site_key, $idempotencyKey),
            201,
        )->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, string $site_key, string $session_uuid): Response
    {
        if (! Str::isUuid($session_uuid) || ! $this->sessions->close($request->user(), $site_key, $session_uuid)) {
            return ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested camera session was not found.');
        }

        return response()->noContent();
    }

    public function demand(Request $request): JsonResponse
    {
        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');

        return ApiV1Response::success($request, $this->sessions->demand($principal))
            ->header('Cache-Control', 'no-store');
    }
}
