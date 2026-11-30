@php
    $title = $rule ? 'Editar regla inteligente' : 'Nueva regla inteligente';
    $field = 'mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-900';
@endphp
<x-app-layout :title="$title . ' | HydroBox'">
    <section class="definition-page definition-smart mx-auto max-w-3xl px-4 py-6">
        <x-definition-heading kind="smart" :title="$title"
            description="Elige el sensor, el umbral y las acciones de la regla."
            return-route="scada.smart-rules" />
        @include('Dashboard.ScadaView._definition-feedback')
        <form method="post" action="{{ $rule ? route('scada.smart-rules.update', $rule['rule_uuid']) : route('scada.smart-rules.store') }}" class="definition-card space-y-5">
            @csrf
            @if ($rule)
                @method('PATCH')
                <input type="hidden" name="version" value="{{ old('version', $rule['version']) }}">
            @else
                <input type="hidden" name="rule_uuid" value="{{ old('rule_uuid', $formUuid) }}">
            @endif
            <label class="block">Nombre<input name="name" class="{{ $field }}" required maxlength="100" value="{{ old('name', $rule['name'] ?? '') }}"></label>
            <fieldset class="rounded-xl border border-slate-300 p-4 dark:border-slate-700">
                <legend class="px-2 font-semibold">Condición</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label>Sensor
                        <select name="sensor_key" class="{{ $field }}" required>
                            @foreach ($sensors as $sensor)
                                <option value="{{ $sensor['sensor_key'] }}" @selected(old('sensor_key', $rule['sensor_key'] ?? '') === $sensor['sensor_key'])>{{ $sensor['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Comparación
                        <select name="direction" class="{{ $field }}">
                            <option value="above" @selected(old('direction', $rule['direction'] ?? '') === 'above')>Mayor o igual a</option>
                            <option value="below" @selected(old('direction', $rule['direction'] ?? '') === 'below')>Menor o igual a</option>
                        </select>
                    </label>
                    <label>Umbral<input type="number" step="0.0001" required name="threshold" class="{{ $field }}" value="{{ old('threshold', $rule['threshold'] ?? '') }}"></label>
                    <label>Histéresis<input type="number" min="0" step="0.0001" required name="hysteresis" class="{{ $field }}" value="{{ old('hysteresis', $rule['hysteresis'] ?? '0') }}"></label>
                </div>
            </fieldset>
            <fieldset class="rounded-xl border border-slate-300 p-4 dark:border-slate-700">
                <legend class="px-2 font-semibold">Acción</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label>Actuador
                        <select name="actuator_key" class="{{ $field }}" required>
                            @foreach ($actuators as $actuator)
                                <option value="{{ $actuator['actuator_key'] }}" @selected(old('actuator_key', $rule['actuator_key'] ?? '') === $actuator['actuator_key'])>{{ $actuator['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach (['active_state' => 'Al cumplirse', 'inactive_state' => 'Al retornar'] as $name => $label)
                        @php($state = (int) old($name, $rule[$name] ?? ($name === 'active_state' ? 1 : 0)))
                        <label>{{ $label }}
                            <select name="{{ $name }}" class="{{ $field }}">
                                <option value="1" @selected($state === 1)>Encender</option>
                                <option value="0" @selected($state === 0)>Apagar</option>
                            </select>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="rounded-xl border border-slate-300 p-4 dark:border-slate-700">
                <legend class="px-2 font-semibold">Tiempos y prioridad</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ([
                        'debounce_seconds' => ['Confirmación (s)', 0, 3600, 0],
                        'cooldown_seconds' => ['Espera entre acciones (s)', 0, 86400, 120],
                        'freshness_seconds' => ['Antigüedad máxima de lectura (s)', 1, 3600, 60],
                        'priority' => ['Prioridad', 0, 100, 50],
                    ] as $name => [$label, $min, $max, $default])
                        <label>{{ $label }}<input type="number" required name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" class="{{ $field }}" value="{{ old($name, $rule[$name] ?? $default) }}"></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex items-center gap-4">
                <button class="definition-action definition-primary">Guardar</button>
                <a class="definition-action" href="{{ route('scada.smart-rules') }}">Cancelar</a>
            </div>
        </form>
    </section>
</x-app-layout>
