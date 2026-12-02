<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncContractException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use PDOException;

final class LocalCommandRegistrationController extends Controller
{
    public function __construct(private readonly LocalCommandRegistrationRepository $registrations) {}

    public function store(Request $request, string $site_key): JsonResponse
    {
        // Route middleware authenticates/binds the Edge principal before parsing
        // or looking up a duplicate. A human session never substitutes for it.
        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        if (strlen($request->getContent()) > 4096) {
            return ApiV1Response::problem($request, 413, 'request.payload_too_large',
                'Payload too large', 'A registration must not exceed 4096 bytes.');
        }
        try {
            if (! $request->isJson()) {
                throw new SyncContractException('sync.local_command_invalid', 'A JSON registration is required.');
            }
            $intent = json_decode($request->getContent(), true, 32, JSON_THROW_ON_ERROR);
            if (is_array($intent) && ($intent['schema'] ?? null) === AutomationRegistration::TIMED_SCHEMA) {
                AutomationRegistration::validateTimed($intent, $principal->device_key);
            } elseif (is_array($intent) && ($intent['schema'] ?? null) === AutomationRegistration::SCHEMA) {
                AutomationRegistration::validate($intent, $principal->device_key);
            } else {
                LocalCommandRegistration::validate($intent, $principal->device_key);
            }
            $key = (string) $request->header('Idempotency-Key');
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $key) !== 1) {
                throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed',
                    'Idempotency-Key must be a canonical UUID.');
            }
            if (! hash_equals($intent['command_uuid'], $key)) {
                throw new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict',
                    'Idempotency-Key must equal command_uuid.');
            }
            $receipt = $this->registrations->register($site_key, $principal->device_key, $intent);

            return ApiV1Response::success($request, $receipt, $receipt['status'] === 'registered' ? 201 : 200);
        } catch (JsonException) {
            return ApiV1Response::problem($request, 422, 'sync.local_command_invalid',
                'Validation failed', 'The registration is not valid JSON.');
        } catch (SyncContractException $exception) {
            $status = $exception->errorCode === 'sync.identity_mismatch' ? 403 : 422;

            return ApiV1Response::problem($request, $status, $exception->errorCode,
                $status === 403 ? 'Device denied' : 'Validation failed', $exception->getMessage());
        } catch (PDOException) {
            // Never expose SQL, actor bodies or credentials, and never return a
            // successful receipt for an uncommitted registration.
            return ApiV1Response::problem($request, 503, 'service.unavailable',
                'Service unavailable', 'The registration could not be confirmed. Retry the original intent later.');
        }
    }
}
