<?php

namespace App\Http\Controllers;

use App\Contracts\ScadaControlGateway;
use App\Contracts\ScadaDataSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScadaController extends Controller
{
    public function __construct(
        private readonly ScadaDataSource $dataSource,
        private readonly ScadaControlGateway $control,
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

    public function manualDoseStart(Request $request): JsonResponse
    {
        if ($this->control->mode() === 'core') {
            $data = $request->validate([
                'request_uuid' => ['required', 'uuid'],
                'nutrient_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,49}$/'],
                'ml' => ['required', 'numeric', 'gt:0', 'max:10'],
            ]);
        } else {
            $data = $request->validate([
                'id_actuador' => ['required', 'integer', 'in:1,2,3'],
                'ml' => ['required', 'integer', 'between:1,2000'],
            ]);
        }

        return response()->json($this->control->requestDose($data), $this->acceptedStatus());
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
}
