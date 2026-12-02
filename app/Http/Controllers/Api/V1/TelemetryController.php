<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IngestTelemetryRequest;
use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use App\Repositories\Core\TelemetryRepository;
use App\Services\ApiV1Idempotency;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TelemetryController extends Controller
{
    public function __construct(
        private readonly TelemetryRepository $telemetry,
        private readonly ApiV1Idempotency $idempotency,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        if ($request->query() !== []) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'This summary does not accept query fields.');
        }

        return ApiV1Response::success($request, $this->telemetry->summary());
    }

    public function index(Request $request): JsonResponse
    {
        $utc = ['string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/', 'date'];
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
            'captured_from' => ['sometimes', ...$utc],
            'captured_before' => ['sometimes', ...$utc],
        ]);
        if ($validator->fails()) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'One or more query fields are invalid.', $validator->errors()->toArray());
        }

        $validated = $validator->validated();
        if (isset($validated['captured_from'], $validated['captured_before'])
            && CarbonImmutable::parse($validated['captured_from'])->gte(CarbonImmutable::parse($validated['captured_before']))) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'captured_from must be earlier than captured_before.', [
                'captured_from' => ['captured_from must be earlier than captured_before.'],
            ]);
        }

        $page = $this->telemetry->page(
            (int) ($validated['limit'] ?? 50),
            $validated['cursor'] ?? null,
            $validated['captured_from'] ?? null,
            $validated['captured_before'] ?? null,
        );
        foreach ($page['items'] as &$measurement) {
            // Preserve an all-missing Core snapshot as {}, not PHP's empty [].
            // Only the public read projection changes; ingestion stays nonempty.
            $measurement['readings'] = (object) $measurement['readings'];
        }
        unset($measurement);

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function store(IngestTelemetryRequest $request, string $site_key): JsonResponse
    {
        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $payload = $request->validated();

        foreach ($payload['measurements'] as $index => $measurement) {
            if (! hash_equals($principal->device_key, $measurement['device_key'])) {
                return ApiV1Response::problem($request, 403, 'authorization.scope_denied', 'Device denied', 'A telemetry event targets another device.', [
                    "measurements.{$index}.device_key" => ['The device_key does not match this Edge principal.'],
                ]);
            }
        }

        $idempotencyKey = (string) $request->header('Idempotency-Key');
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencyKey)) {
            return ApiV1Response::problem($request, 422, 'request.validation_failed', 'Validation failed', 'Idempotency-Key must be a UUID.', [
                'Idempotency-Key' => ['Idempotency-Key must be a UUID.'],
            ]);
        }

        return $this->idempotency->execute(
            $request,
            $site_key,
            'telemetry.batches.create',
            $idempotencyKey,
            $payload,
            fn (): array => ['data' => $this->telemetry->ingest($payload['measurements']), 'status' => 202],
        );
    }
}
