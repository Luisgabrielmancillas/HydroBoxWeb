<?php

namespace App\Http\Controllers;

use App\Contracts\ScadaControlGateway;
use App\Contracts\ScadaDataSource;
use App\Models\User;
use App\Repositories\Core\ControlRepository;
use App\Services\ApiV1Idempotency;
use App\Services\Camera\CameraRelayOrigin;
use App\Services\Camera\CameraSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ScadaController extends Controller
{
    public function __construct(
        private readonly ScadaDataSource $dataSource,
        private readonly ScadaControlGateway $control,
        private readonly CameraSessionService $cameraSessions,
    ) {}

    public function index(): View
    {
        $snapshot = $this->dataSource->snapshot();
        $controlMode = $this->control->mode();

        return view('Dashboard.ScadaView.scada', [
            'selectedCrop' => $snapshot['selected_crop'],
            'scadaSnapshot' => $snapshot,
            'actuatorStates' => $snapshot['actuators'],
            'controlMode' => $controlMode,
            'legacyControlEnabled' => $controlMode === 'legacy',
            'canControlActuators' => auth()->check()
                && auth()->user()->role === 'admin',
            'canRequestDose' => auth()->check() && auth()->user()->role === 'admin'
                && ($controlMode === 'legacy' || auth()->user()->can('view-smart-rules')),
            'canViewCamera' => auth()->user() instanceof User
                && $this->canUseCamera(auth()->user()),
            'cameraRelayOrigin' => CameraRelayOrigin::configured(),
        ]);
    }

    public function toggleActuator(Request $request): JsonResponse
    {
        if ($this->control->mode() === 'core') {
            $data = $request->validate([
                'command_uuid' => ['required', 'uuid'],
                'actuator_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
                'on' => ['required', 'boolean'],
            ]);
        } else {
            $data = $request->validate([
                'id_actuador' => ['required', 'integer', 'between:1,6'],
                'on' => ['required', 'boolean'],
            ]);
        }

        return response()->json($this->control->setState($data), $this->acceptedStatus());
    }

    /** Ajax: devuelve estados actuales por actuator_key para refrescar la vista. */
    public function actuatorStates(): JsonResponse
    {
        return response()->json($this->dataSource->actuatorStates());
    }

    public function createCameraSession(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User || ! $this->canUseCamera($user)) {
            abort(403);
        }
        $key = (string) $request->header('Idempotency-Key');
        if (! Str::isUuid($key)) {
            return response()->json(['message' => 'Idempotency-Key must be a UUID.'], 422);
        }
        $data = $this->cameraSessions->create(
            $user,
            (string) config('hydrobox.core_site_key'),
            $key,
        );

        return response()->json(['data' => $data], 201)->header('Cache-Control', 'no-store');
    }

    public function closeCameraSession(
        Request $request,
        string $session_uuid,
    ): Response {
        $user = $request->user();
        if (! $user instanceof User || ! $this->canUseCamera($user)) {
            abort(403);
        }
        if (! Str::isUuid($session_uuid)
            || ! $this->cameraSessions->close(
                $user,
                (string) config('hydrobox.core_site_key'),
                $session_uuid,
            )) {
            abort(404);
        }

        return response()->noContent();
    }

    /**
     * Bloque parcial con los sensores (último registro).
     * Se usa para refrescar cada 10 segundos vía fetch().
     */
    public function block(): View
    {
        $snapshot = $this->dataSource->snapshot();

        return view('Dashboard.ScadaView._sensors-block', [
            'scadaSnapshot' => $snapshot,
        ]);
    }

    public function dosingRequest(string $uuid, ControlRepository $repository): JsonResponse
    {
        abort_unless($this->control->mode() === 'core', 404);
        $dose = $repository->findDosingRequest($uuid);
        abort_if($dose === null, 404);

        return response()->json(['dosing_request' => $dose])->header('Cache-Control', 'private, no-store');
    }

    public function manualDoseStart(Request $request, ApiV1Idempotency $idempotency): JsonResponse
    {
        if ($this->control->mode() === 'core') {
            abort_unless($request->user()->can('view-smart-rules'), 403);
            $data = $request->validate([
                'request_uuid' => ['required', 'uuid'],
                'nutrient_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
                'ml' => ['required', 'numeric', 'gt:0', 'max:10', 'decimal:0,3'],
            ]);
            $data['ml'] = (float) $data['ml'];
            $response = $idempotency->execute($request, config('hydrobox.core_site_key'), 'scada.dosing.create',
                $data['request_uuid'], $data, fn () => ['data' => $this->control->requestDose($data), 'status' => 202]);

            return response()->json($response->getData(true)['data'], 202)->header('Cache-Control', 'private, no-store');
        }

        $data = $request->validate([
            'id_actuador' => ['required', 'integer', 'in:1,2,3'],
            'ml' => ['required', 'integer', 'between:1,2000'],
        ]);

        return response()->json($this->control->requestDose($data));
    }

    public function manualDoseStop(Request $request): JsonResponse
    {
        if ($this->control->mode() === 'core') {
            return response()->json($this->control->stopDose([]), 409);
        }

        $data = $request->validate([
            'id_actuador' => ['required', 'integer', 'in:1,2,3'],
        ]);

        return response()->json($this->control->stopDose($data));
    }

    private function acceptedStatus(): int
    {
        return $this->control->mode() === 'core' ? 202 : 200;
    }

    private function canUseCamera(User $user): bool
    {
        if (! (bool) config('hydrobox.camera.enabled', false)
            || ! in_array($user->role, ['admin', 'usuario'], true)) {
            return false;
        }
        $siteKey = (string) config('hydrobox.core_site_key');

        return $siteKey !== '' && DB::table('api_site_memberships')
            ->where('user_id', $user->getKey())
            ->where('site_key', $siteKey)
            ->where('is_active', true)
            ->exists();
    }
}
