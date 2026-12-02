<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateCycleRequest;
use App\Http\Requests\Api\V1\PatchCycleRequest;
use App\Http\Requests\Api\V1\SelectCropRequest;
use App\Http\Responses\ApiV1Response;
use App\Repositories\Core\CycleRepository;
use App\Services\ApiV1Idempotency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class CycleController extends Controller
{
    public function __construct(
        private readonly CycleRepository $cycles,
        private readonly ApiV1Idempotency $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
            'active' => ['sometimes', 'in:true,false,1,0'],
        ]);
        if ($validator->fails()) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'One or more query fields are invalid.', $validator->errors()->toArray());
        }

        $validated = $validator->validated();
        $page = $this->cycles->page(
            (int) ($validated['limit'] ?? 50),
            $validated['cursor'] ?? null,
            array_key_exists('active', $validated) ? filter_var($validated['active'], FILTER_VALIDATE_BOOL) : null,
        );

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function store(CreateCycleRequest $request, string $site_key): JsonResponse
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', [
                'Idempotency-Key' => ['Idempotency-Key must be a UUID.'],
            ]);
        }

        $payload = $request->validated();

        return $this->idempotency->execute(
            $request,
            $site_key,
            'cycles.create',
            $idempotencyKey,
            $payload,
            fn (): array => ['data' => $this->cycles->create($payload), 'status' => 201],
        );
    }

    public function show(Request $request, string $site_key, string $cycle_uuid): JsonResponse
    {
        $cycle = $this->cycles->find($cycle_uuid);

        return $cycle === null
            ? ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested cycle was not found.')
            : ApiV1Response::success($request, $cycle);
    }

    public function select(SelectCropRequest $request, string $site_key): JsonResponse
    {
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', [
                'Idempotency-Key' => ['Idempotency-Key must be a UUID.'],
            ]);
        }

        $payload = $request->validated();

        return $this->idempotency->execute(
            $request,
            $site_key,
            'crops.select',
            $idempotencyKey,
            $payload,
            function () use ($payload): array {
                try {
                    // Reuse Web's locked transaction, including same-crop no-op.
                    // The outer idempotency record uses the SAME Core connection.
                    $cycle = $this->cycles->selectCrop($payload['crop_key'], 'api_v1');
                } catch (InvalidArgumentException) {
                    throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The crop_key is unknown or inactive.', [
                        'crop_key' => ['The selected crop_key is unavailable.'],
                    ]);
                }

                return ['data' => $cycle, 'status' => 200];
            },
        );
    }

    public function update(PatchCycleRequest $request, string $site_key, string $cycle_uuid): JsonResponse
    {
        $payload = $request->validated();
        if ($payload === []) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'At least one field is required.');
        }

        $cycle = $this->cycles->update($cycle_uuid, $payload);

        return $cycle === null
            ? ApiV1Response::problem($request, 404, 'resource.not_found', 'Resource not found', 'The requested cycle was not found.')
            : ApiV1Response::success($request, $cycle);
    }
}
