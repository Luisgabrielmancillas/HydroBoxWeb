@php
    $title = $rule ? 'Editar automatización' : 'Nueva automatización';
    $action = $rule['action'] ?? [];
    $schedule = $rule['schedule'] ?? [];
    $field = 'mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-900';
    $onceAt = isset($schedule['once_at']) ? substr($schedule['once_at'], 0, 19) : '';
@endphp
<x-app-layout :title="$title . ' | HydroBox'">
    <section class="definition-page definition-calendar mx-auto max-w-3xl px-4 py-6">
        <x-definition-heading kind="calendar" :title="$title"
            description="Elige qué hará el equipo y cuándo se ejecutará."
            return-route="scada.automations.index" />
        @include('Dashboard.ScadaView._definition-feedback')
        <form data-scada-calendar-form method="post" action="{{ $rule ? route('scada.automations.update', $rule['rule_uuid']) : route('scada.automations.store') }}" class="definition-card space-y-5">
            @csrf
            @if ($rule)
                @method('PATCH')
                <input type="hidden" name="version" value="{{ old('version', $rule['version']) }}">
            @else
                <input type="hidden" name="rule_uuid" value="{{ old('rule_uuid', $formUuid) }}">
            @endif
            <label class="block">Nombre<input name="name" class="{{ $field }}" required maxlength="100" value="{{ old('name', $rule['name'] ?? '') }}"></label>
            <fieldset class="space-y-4 rounded-xl border border-slate-300 p-4 dark:border-slate-700">
                <legend class="px-2 font-semibold">Acción</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label>Actuador
                        <select name="action[actuator_key]" required class="{{ $field }}">
                            @foreach ($actuators as $actuator)
                                <option value="{{ $actuator['actuator_key'] }}" @selected(old('action.actuator_key', $action['actuator_key'] ?? '') === $actuator['actuator_key'])>{{ $actuator['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Tipo de acción
                        <select name="action[action_key]" data-action-kind class="{{ $field }}">
                            @foreach (['set_state' => 'Cambiar estado', 'run_for' => 'Activar por tiempo', 'nutrient_dose' => 'Dosificar'] as $key => $label)
                                <option value="{{ $key }}" @selected(old('action.action_key', $action['action_key'] ?? 'set_state') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label data-for-action="set_state">Estado deseado
                        <select name="action[target_state]" class="{{ $field }}">
                            <option value="0" @selected((int) old('action.target_state', $action['target_state'] ?? 1) === 0)>Apagar</option>
                            <option value="1" @selected((int) old('action.target_state', $action['target_state'] ?? 1) === 1)>Encender</option>
                        </select>
                    </label>
                    <label data-for-action="run_for">Duración (s)<input type="number" min="1" class="{{ $field }}" name="action[duration_seconds]" value="{{ old('action.duration_seconds', $action['duration_seconds'] ?? 60) }}"></label>
                    <label data-for-action="nutrient_dose">Nutriente
                        <select name="action[nutrient_key]" class="{{ $field }}">
                            <option value="">Seleccionar</option>
                            @foreach ($nutrients as $nutrient)
                                <option value="{{ $nutrient['nutrient_key'] }}" @selected(old('action.nutrient_key', $action['nutrient_key'] ?? '') === $nutrient['nutrient_key'])>{{ $nutrient['name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label data-for-action="nutrient_dose">Volumen (ml)<input type="number" min="0.001" max="9999999.999" step="0.001" class="{{ $field }}" name="action[amount_ml]" value="{{ old('action.amount_ml', $action['amount_ml'] ?? '') }}"></label>
                </div>
            </fieldset>
            <fieldset class="space-y-4 rounded-xl border border-slate-300 p-4 dark:border-slate-700">
                <legend class="px-2 font-semibold">Calendario</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label>Frecuencia
                        <select name="schedule[schedule_type]" data-schedule-kind class="{{ $field }}">
                            @foreach (['once' => 'Una vez', 'daily' => 'Cada día', 'weekdays' => 'Días de la semana'] as $key => $label)
                                <option value="{{ $key }}" @selected(old('schedule.schedule_type', $schedule['schedule_type'] ?? 'daily') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label data-for-schedule="once">Fecha y hora única (UTC)<input type="datetime-local" step="1" name="schedule[once_at]" class="{{ $field }}" value="{{ old('schedule.once_at', $onceAt) }}"></label>
                    <label data-for-schedule="daily weekdays">Hora recurrente<input type="time" step="1" name="schedule[time_of_day]" class="{{ $field }}" value="{{ old('schedule.time_of_day', $schedule['time_of_day'] ?? '08:00:00') }}"></label>
                    <label data-for-schedule="daily weekdays">Zona horaria recurrente<input name="schedule[timezone_name]" class="{{ $field }}" value="{{ old('schedule.timezone_name', $schedule['timezone_name'] ?? 'America/Mexico_City') }}" maxlength="64"></label>
                    <label>Tolerancia por retraso (s)<input type="number" name="schedule[misfire_grace_seconds]" class="{{ $field }}" required min="1" max="3600" value="{{ old('schedule.misfire_grace_seconds', $schedule['misfire_grace_seconds'] ?? 300) }}"></label>
                </div>
                <div data-for-schedule="weekdays" class="flex flex-wrap gap-3" role="group" aria-label="Días de la semana">
                    @foreach ([1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $day => $label)
                        <label><input type="checkbox" name="schedule[iso_weekdays][]" value="{{ $day }}" @checked(in_array($day, (array) old('schedule.iso_weekdays', $schedule['iso_weekdays'] ?? [])))> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="flex items-center gap-4">
                <button class="definition-action definition-primary">Guardar</button>
                <a class="definition-action" href="{{ route('scada.automations.index') }}">Cancelar</a>
            </div>
        </form>
    </section>
</x-app-layout>
