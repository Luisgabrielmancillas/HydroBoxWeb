<?php

namespace App\Services;

use App\Exceptions\ApiV1Exception;
use App\Http\Responses\ApiV1Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiV1Idempotency
{
    public function execute(
        Request $request,
        string $siteKey,
        string $operationKey,
        string $idempotencyKey,
        array $canonicalPayload,
        callable $operation,
    ): JsonResponse {
        $connection = DB::connection(config('hydrobox.core_connection'));
        $principal = $request->user();
        $principalType = $principal::class;
        $principalId = (string) $principal->getAuthIdentifier();
        $requestHash = hash(
            'sha256',
            json_encode($this->canonicalize($canonicalPayload), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        );

        return $connection->transaction(function () use (
            $connection,
            $request,
            $siteKey,
            $operationKey,
            $idempotencyKey,
            $requestHash,
            $principalType,
            $principalId,
            $operation,
        ): JsonResponse {
            $query = $connection->table('api_idempotency_records')
                ->where('principal_type', $principalType)
                ->where('principal_id', $principalId)
                ->where('site_key', $siteKey)
                ->where('operation_key', $operationKey)
                ->where('idempotency_key', $idempotencyKey);

            $existing = $query->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new ApiV1Exception(
                        409,
                        'request.idempotency_conflict',
                        'Idempotency conflict',
                        'The Idempotency-Key was already used with a different request.',
                    );
                }

                $body = json_decode($existing->response_body, true, flags: JSON_THROW_ON_ERROR);

                return response()->json(
                    $body,
                    (int) $existing->response_status,
                    ['X-Request-Id' => $body['meta']['request_id']],
                );
            }

            $result = $operation();
            $response = ApiV1Response::success(
                $request,
                $result['data'],
                $result['status'],
            );
            $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $now = now('UTC');

            $connection->table('api_idempotency_records')->insert([
                'principal_type' => $principalType,
                'principal_id' => $principalId,
                'site_key' => $siteKey,
                'operation_key' => $operationKey,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'response_status' => $response->getStatusCode(),
                'response_body' => json_encode($body, JSON_THROW_ON_ERROR),
                'expires_at' => $now->copy()->addDays(90),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $response;
        }, 3);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }
}
