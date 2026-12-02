<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use App\Repositories\Core\AutomationFeedRepository;
use App\Repositories\Core\SmartRuleFeedRepository;
use App\Repositories\Core\SyncCommandFeedRepository;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class SyncController extends Controller
{
    public function __construct(
        private readonly SyncIngestRepository $sync,
        private readonly SyncCommandFeedRepository $feed,
        private readonly SmartRuleFeedRepository $smartRules,
        private readonly AutomationFeedRepository $automations,
    ) {}

    public function smartRules(Request $request, string $site_key): Response
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if ($validator->fails()) {
            return ApiV1Response::problem(
                $request,
                422,
                'request.validation_failed',
                'Validation failed',
                'One or more query fields are invalid.',
                $validator->errors()->toArray(),
            );
        }

        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $query = $validator->validated();
        $page = $this->smartRules->page(
            $site_key,
            $principal->device_key,
            (int) ($query['limit'] ?? 50),
            $query['cursor'] ?? null,
        );
        $etag = '"'.$page['revision'].'"';
        if (! isset($query['cursor']) && hash_equals($etag, (string) $request->header('If-None-Match'))) {
            return response('', 304, [
                'ETag' => $etag,
                'X-Request-Id' => ApiV1Response::requestId($request),
            ]);
        }

        return ApiV1Response::success($request, $page['items'], 200, $page)
            ->withHeaders(['ETag' => $etag]);
    }

    public function automations(Request $request, string $site_key): Response
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if ($validator->fails()) {
            return ApiV1Response::problem(
                $request,
                422,
                'request.validation_failed',
                'Validation failed',
                'One or more query fields are invalid.',
                $validator->errors()->toArray(),
            );
        }

        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $query = $validator->validated();
        $page = $this->automations->page(
            $site_key,
            $principal->device_key,
            (int) ($query['limit'] ?? 50),
            $query['cursor'] ?? null,
        );
        $etag = '"'.$page['revision'].'"';
        if (! isset($query['cursor']) && hash_equals($etag, (string) $request->header('If-None-Match'))) {
            return response('', 304, [
                'ETag' => $etag,
                'X-Request-Id' => ApiV1Response::requestId($request),
            ]);
        }

        return ApiV1Response::success($request, $page['items'], 200, $page)
            ->withHeaders(['ETag' => $etag]);
    }

    public function commands(Request $request, string $site_key): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'cursor' => ['sometimes', 'string', 'max:512'],
            'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if ($validator->fails()) {
            return ApiV1Response::problem(
                $request,
                422,
                'request.validation_failed',
                'Validation failed',
                'One or more query fields are invalid.',
                $validator->errors()->toArray(),
            );
        }

        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $query = $validator->validated();
        $page = $this->feed->page(
            $site_key,
            $principal->device_key,
            (int) ($query['limit'] ?? 50),
            $query['cursor'] ?? null,
        );

        return ApiV1Response::success($request, $page['items'], 200, $page);
    }

    public function store(Request $request, string $site_key): JsonResponse
    {
        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $batch = $request->json()->all();
        try {
            if (($batch['payload_version'] ?? null) === 2) {
                \App\Support\SyncV2\SyncBatch::validateEnvelope($batch, $principal->device_key);
            } else {
                SyncBatch::validateEnvelope($batch, $principal->device_key);
            }
        } catch (SyncContractException $exception) {
            $status = $exception->errorCode === 'sync.identity_mismatch' ? 403 : 422;

            return ApiV1Response::problem(
                $request,
                $status,
                $exception->errorCode,
                $status === 403 ? 'Device denied' : 'Validation failed',
                $exception->getMessage(),
            );
        }

        $idempotencyKey = strtolower((string) $request->header('Idempotency-Key'));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $idempotencyKey) !== 1) {
            return ApiV1Response::problem(
                $request,
                422,
                'request.validation_failed',
                'Validation failed',
                'Idempotency-Key must be a canonical UUID.',
                ['Idempotency-Key' => ['Idempotency-Key must be a canonical UUID.']],
            );
        }
        if (! hash_equals($batch['batch_uuid'], $idempotencyKey)) {
            return ApiV1Response::problem(
                $request,
                409,
                'request.idempotency_conflict',
                'Idempotency conflict',
                'Idempotency-Key must equal batch_uuid for Sync.',
            );
        }

        $requestId = ApiV1Response::requestId($request);
        $receipts = array_map(function (array $receipt) use ($request, $requestId): array {
            $error = $receipt['error_code'] === null ? null : [
                'type' => 'https://hydrobox.invalid/problems/'.$receipt['error_code'],
                'title' => 'Sync event rejected',
                'status' => 422,
                'code' => $receipt['error_code'],
                'detail' => $receipt['error_detail'] ?? 'The event was rejected permanently.',
                'instance' => '/'.$request->path(),
                'request_id' => $requestId,
            ];

            return [
                'event_uuid' => $receipt['event_uuid'],
                'status' => $receipt['status'],
                'received_at' => $receipt['received_at'],
                'error' => $error,
            ];
        }, $this->sync->ingest($site_key, $principal->device_key, $batch));

        return ApiV1Response::success($request, $receipts, 202);
    }
}
