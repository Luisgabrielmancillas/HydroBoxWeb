<?php

namespace App\Http\Controllers;

use App\Contracts\CropManagementDataSource;
use App\Exceptions\ApiV1Exception;
use App\Http\Requests\Api\V1\CreateAutomationRequest;
use App\Repositories\Core\AutomationRepository;
use App\Repositories\Core\CatalogRepository;
use App\Services\ApiV1Idempotency;
use App\Support\Scada\DefinitionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class AutomationViewController extends Controller
{
    private const INDEX = 'scada.automations.index';

    public function __construct(
        private readonly AutomationRepository $rules,
        private readonly CatalogRepository $catalogs,
        private readonly CropManagementDataSource $crops,
    ) {}

    public function index(Request $request): Response
    {
        $cursor = $request->query('cursor');
        abort_if($cursor !== null && (! is_string($cursor) || $cursor === '' || strlen($cursor) > 512), 422);
        try {
            $page = $this->rules->page(20, $cursor);
        } catch (ApiV1Exception $error) {
            abort($error->status, 'El enlace de paginación ya no es válido.');
        }

        return response()->view('Dashboard.ScadaView.automations', [
            'rules' => $page['items'], 'nextCursor' => $page['next_cursor'],
            'isFirstPage' => $cursor === null,
            'selectedCrop' => $this->crops->selectedCrop(),
            'actuators' => $page['items'] ? array_column($this->catalogs->actuators(), 'name', 'actuator_key') : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function form(?string $uuid = null): Response
    {
        $rule = $uuid === null ? null : $this->rules->find($uuid);
        abort_if($uuid !== null && $rule === null, 404);

        return response()->view('Dashboard.ScadaView.automation-form', [
            'rule' => $rule, 'formUuid' => $uuid ?? (string) Str::uuid(),
            'selectedCrop' => $this->crops->selectedCrop(),
            'actuators' => array_filter($this->catalogs->actuators(), fn (array $item) => $item['is_active']),
            'nutrients' => array_filter($this->catalogs->nutrients(), fn (array $item) => $item['is_active']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ApiV1Idempotency $idempotency): RedirectResponse
    {
        $payload = $this->definition($request, true);

        return DefinitionForm::save(self::INDEX, 'Automatización guardada como pausada.', fn () => $idempotency->execute($request, config('hydrobox.core_site_key'), 'automations.create',
            $payload['rule_uuid'], $payload,
            fn () => ['data' => $this->rules->create($payload), 'status' => 201]));
    }

    public function update(Request $request, string $uuid): RedirectResponse
    {
        return $this->saveUpdate($uuid, DefinitionForm::version($request), $this->definition($request, false), 'Automatización actualizada.');
    }

    public function state(Request $request, string $uuid): RedirectResponse
    {
        $enabled = (bool) $request->validate(['is_enabled' => ['required', 'boolean']])['is_enabled'];

        return $this->saveUpdate($uuid, DefinitionForm::version($request), ['is_enabled' => $enabled],
            $enabled ? 'Automatización activada.' : 'Automatización pausada.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        $version = DefinitionForm::version($request);

        return DefinitionForm::save(self::INDEX, 'Automatización eliminada.', function () use ($uuid, $version): void {
            abort_unless($this->rules->delete($uuid, $version), 404);
        });
    }

    private function saveUpdate(string $uuid, int $version, array $patch, string $message): RedirectResponse
    {
        return DefinitionForm::save(self::INDEX, $message, function () use ($uuid, $version, $patch): void {
            abort_if($this->rules->update($uuid, $version, $patch) === null, 404);
        });
    }

    private function definition(Request $request, bool $create): array
    {
        $actionKey = $request->input('action.action_key');
        $scheduleType = $request->input('schedule.schedule_type');
        $actionFields = match ($actionKey) {
            'set_state' => ['target_state'],
            'run_for' => ['duration_seconds'],
            'nutrient_dose' => ['nutrient_key', 'amount_ml'],
            default => [],
        };
        $scheduleFields = match ($scheduleType) {
            'daily' => ['time_of_day', 'timezone_name'],
            'weekdays' => ['time_of_day', 'timezone_name', 'iso_weekdays'],
            'once' => ['once_at'],
            default => [],
        };
        $action = array_intersect_key((array) $request->input('action'), array_flip(['actuator_key', 'action_key', ...$actionFields]));
        $schedule = array_intersect_key((array) $request->input('schedule'), array_flip(['schedule_type', 'misfire_grace_seconds', ...$scheduleFields]));
        if ($scheduleType === 'once' && is_string($schedule['once_at'] ?? null)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/D', $schedule['once_at'])) {
            $schedule['once_at'] .= strlen($schedule['once_at']) === 16 ? ':00Z' : 'Z';
        }
        if (is_string($schedule['time_of_day'] ?? null) && preg_match('/^\d{2}:\d{2}$/D', $schedule['time_of_day'])) {
            $schedule['time_of_day'] .= ':00';
        }
        $payload = ['name' => $request->input('name'), 'action' => $action, 'schedule' => $schedule];
        if ($create) {
            $payload['rule_uuid'] = $request->input('rule_uuid');
        }
        $rules = (new CreateAutomationRequest)->rules();
        if (! $create) {
            unset($rules['rule_uuid']);
        }
        $definition = Validator::make($payload, $rules)->validate();
        foreach (['target_state', 'duration_seconds'] as $field) {
            if (isset($definition['action'][$field])) {
                $definition['action'][$field] = (int) $definition['action'][$field];
            }
        }
        $definition['schedule']['misfire_grace_seconds'] = (int) $definition['schedule']['misfire_grace_seconds'];
        if (isset($definition['schedule']['iso_weekdays'])) {
            $definition['schedule']['iso_weekdays'] = array_map('intval', $definition['schedule']['iso_weekdays']);
            sort($definition['schedule']['iso_weekdays']);
        }

        return $definition;
    }
}
