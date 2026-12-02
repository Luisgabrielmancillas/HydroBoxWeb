<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiV1Response;
use App\Models\EdgePrincipal;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncContractException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PDOException;

/** Records device-attested authority metadata; never dispatches actuator control. */
final class ControlAuthorityController extends Controller
{
    public function __construct(private readonly ControlAuthorityRepository $authority) {}

    public function store(Request $request, string $site_key): JsonResponse
    {
        // Auth, active principal, scope and configured site/device are checked
        // by route middleware BEFORE decoding or looking up an old receipt.
        /** @var EdgePrincipal $principal */
        $principal = $request->attributes->get('hydrobox_edge_principal');
        $body = $request->getContent();
        if (strlen($body) > 4096) {
            return ApiV1Response::problem($request, 413, 'request.payload_too_large',
                'Payload too large', 'An authority change must not exceed 4096 bytes.');
        }
        try {
            if (! $request->isJson()) {
                throw new SyncContractException('sync.control_authority_invalid', 'A JSON authority change is required.');
            }
            $change = ControlAuthority::decodeChange($body);
            if (! hash_equals($site_key, $change['site_key']) || ! hash_equals($principal->device_key, $change['device_key'])) {
                return ApiV1Response::problem($request, 403, 'sync.identity_mismatch',
                    'Identity denied', 'The authority identity does not match the authorized site and device.');
            }
            $key = (string) $request->header('Idempotency-Key');
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $key) !== 1) {
                throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed',
                    'Idempotency-Key must be a canonical UUID.');
            }
            if (! hash_equals($change['change_uuid'], $key)) {
                throw new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict',
                    'Idempotency-Key must equal change_uuid.');
            }
            $receipt = $this->authority->register($change);

            return ApiV1Response::success($request, $receipt, $receipt['status'] === 'registered' ? 201 : 200);
        } catch (SyncContractException $exception) {
            $status = $exception->errorCode === 'sync.authority_conflict' ? 409 : 422;

            return ApiV1Response::problem($request, $status, $exception->errorCode,
                $status === 409 ? 'Authority conflict' : 'Validation failed', $exception->getMessage());
        } catch (PDOException) {
            return ApiV1Response::problem($request, 503, 'service.unavailable',
                'Service unavailable', 'The authority change could not be confirmed. Retry the original change later.');
        }
    }
}
