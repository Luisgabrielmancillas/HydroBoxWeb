<x-app-layout title="Automatizaciones | HydroBox">
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Automatizaciones</h1>
            <nav class="flex flex-wrap gap-4" aria-label="Automatizaciones">
                <a class="underline" href="{{ route('scada.index') }}">Volver a SCADA</a>
                <a class="underline" href="{{ route('scada.smart-rules') }}">Reglas inteligentes</a>
                @can('manage-automation-definitions')
                    <a class="font-semibold underline" href="{{ route('scada.automations.create') }}">Nueva automatización</a>
                @endcan
            </nav>
        </div>
    </x-slot>
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @include('Dashboard.ScadaView._definition-feedback')
        <div data-scada-definition-list>
        <ul class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($rules as $rule)
                @php
                    $action = $rule['action'];
                    $schedule = $rule['schedule'];
                    $days = [1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
                @endphp
                <li class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="break-words text-lg font-semibold">{{ $rule['name'] }}</h2>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold dark:bg-slate-700">{{ $rule['is_enabled'] ? 'Activa' : 'Pausada' }}</span>
                    </div>
                    <p class="mt-3 text-sm">
                        {{ $actuators[$action['actuator_key']] ?? $action['actuator_key'] }} ·
                        @switch($action['action_key'])
                            @case('set_state') {{ $action['target_state'] ? 'Encender' : 'Apagar' }} @break
                            @case('run_for') {{ $action['duration_seconds'] }} s @break
                            @case('nutrient_dose') {{ $action['amount_ml'] }} ml @break
                        @endswitch
                    </p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                        @if ($schedule['schedule_type'] === 'once')
                            Una vez · {{ \Carbon\CarbonImmutable::parse($schedule['once_at'])->utc()->format('d/m/Y H:i') }} UTC
                        @else
                            {{ $schedule['schedule_type'] === 'daily' ? 'Cada día' : implode(', ', array_map(fn ($day) => $days[$day], $schedule['iso_weekdays'])) }}
                            · {{ substr($schedule['time_of_day'], 0, 5) }} · {{ $schedule['timezone_name'] }}
                        @endif
                    </p>
                    @if ($rule['is_enabled'])
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                            @if ($rule['next_run_at'])
                                Próxima ejecución · {{ \Carbon\CarbonImmutable::parse($rule['next_run_at'])->setTimezone($schedule['timezone_name'] ?? 'UTC')->format('d/m/Y H:i T') }}
                            @else
                                Sin próxima ejecución calculada
                            @endif
                        </p>
                    @endif
                    @can('manage-automation-definitions')
                        <div class="mt-4 flex flex-wrap items-start gap-4 border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                            <a class="underline" href="{{ route('scada.automations.edit', $rule['rule_uuid']) }}">Editar</a>
                            <form method="post" action="{{ route('scada.automations.state', $rule['rule_uuid']) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="version" value="{{ $rule['version'] }}">
                                <input type="hidden" name="is_enabled" value="{{ $rule['is_enabled'] ? 0 : 1 }}">
                                <button class="font-semibold underline">{{ $rule['is_enabled'] ? 'Pausar' : 'Activar' }}</button>
                            </form>
                            <details>
                                <summary class="cursor-pointer text-rose-700 dark:text-rose-300">Eliminar</summary>
                                <form class="mt-2" method="post" action="{{ route('scada.automations.destroy', $rule['rule_uuid']) }}">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="version" value="{{ $rule['version'] }}">
                                    <button class="font-semibold underline">Confirmar eliminación</button>
                                </form>
                            </details>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>
        @if ($rules === [])
            <p class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700 dark:bg-slate-800">No hay automatizaciones en esta página.</p>
        @endif
        @include('Dashboard.ScadaView._definition-pagination', ['index' => 'scada.automations.index'])
        </div>
    </div>
</x-app-layout>
