<?php

namespace App\Http\Controllers;

use App\Contracts\CropManagementDataSource;
use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\SmartRuleRepository;
use App\Services\ApiV1Idempotency;
use App\Support\ApiV1\SmartRuleInput;
use App\Support\Scada\DefinitionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class SmartRuleViewController extends Controller
{
    private const INDEX = 'scada.smart-rules';

    public function __construct(
        private readonly SmartRuleRepository $rules,
        private readonly CatalogRepository $catalogs,
        private readonly CropManagementDataSource $crops,
    ) {}

    public function index(Request $request): Response
    {
        $cursor = $request->query('cursor');
        abort_if($cursor !== null && (! is_string($cursor) || $cursor === '' || strlen($cursor) > 512), 422);

        try {
            $page = $this->rules->page(config('hydrobox.core_site_key'), 20, $cursor);
        } catch (ApiV1Exception $error) {
            abort($error->status, 'El enlace de paginación ya no es válido.');
        }

        return response()->view('Dashboard.ScadaView.smart-rules', [
            'rules' => $page['items'],
            'nextCursor' => $page['next_cursor'],
            'isFirstPage' => $cursor === null,
            'selectedCrop' => $this->crops->selectedCrop(),
            'sensors' => $page['items'] ? array_column($this->catalogs->sensors(), null, 'sensor_key') : [],
            'actuators' => $page['items'] ? array_column($this->catalogs->actuators(), 'name', 'actuator_key') : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function form(?string $uuid = null): Response
    {
        $rule = $uuid === null ? null : $this->rules->find($uuid);
        abort_if($uuid !== null && $rule === null, 404);
        abort_if($rule['is_enabled'] ?? false, 409, 'La definición está activa.');

        return response()->view('Dashboard.ScadaView.smart-rule-form', [
            'rule' => $rule, 'formUuid' => $uuid ?? (string) Str::uuid(),
            'selectedCrop' => $this->crops->selectedCrop(),
            'sensors' => array_filter($this->catalogs->sensors(), fn (array $item) => $item['is_active']),
            'actuators' => array_filter($this->catalogs->actuators(), fn (array $item) => $item['is_active'] && in_array($item['actuator_type'], ['fan', 'light', 'water_pump'], true)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ApiV1Idempotency $idempotency): RedirectResponse
    {
        $uuid = strtolower($request->validate(['rule_uuid' => ['required', 'uuid:4']])['rule_uuid']);
        $payload = $this->definition($request) + ['rule_uuid' => $uuid];

        return DefinitionForm::save(self::INDEX, 'Regla guardada como pausada.', fn () => $idempotency->execute($request, config('hydrobox.core_site_key'), 'smart-rules.create', $uuid, $payload,
            fn () => ['data' => $this->rules->create($payload), 'status' => 201]));
    }

    public function update(Request $request, string $uuid): RedirectResponse
    {
        return $this->saveMutation($uuid, DefinitionForm::version($request), $this->definition($request), 'Regla actualizada.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        return $this->saveMutation($uuid, DefinitionForm::version($request), null, 'Regla eliminada.');
    }

    private function saveMutation(string $uuid, int $version, ?array $definition, string $message): RedirectResponse
    {
        return DefinitionForm::save(self::INDEX, $message, function () use ($uuid, $version, $definition): void {
            abort_if($this->rules->mutate($uuid, $version, $definition) === null, 404);
        });
    }

    private function definition(Request $request): array
    {
        $rules = SmartRuleInput::rules();
        $data = $request->only(array_keys($rules));
        foreach (['debounce_seconds', 'cooldown_seconds', 'freshness_seconds', 'priority', 'active_state', 'inactive_state'] as $field) {
            if (is_string($data[$field] ?? null) && preg_match('/^\d{1,5}$/D', $data[$field])) {
                $data[$field] = (int) $data[$field];
            }
        }
        $definition = Validator::make($data, $rules)->validate();

        return SmartRuleInput::normalize($definition);
    }
}
