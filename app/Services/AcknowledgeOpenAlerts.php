<?php

namespace App\Services;

use App\Repositories\Core\AlertRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AcknowledgeOpenAlerts
{
    public function __construct(private readonly ApiV1Idempotency $idempotency, private readonly AlertRepository $alerts) {}

    public function execute(Request $request, string $siteKey, string $key): JsonResponse
    {
        return $this->idempotency->execute($request, $siteKey, 'alerts.acknowledge_open', strtolower($key), [], fn (): array => [
            'data' => ['acknowledged_count' => $this->alerts->acknowledgeOpen(strtolower($request->user()->api_uuid))],
            'status' => 200,
        ]);
    }
}
