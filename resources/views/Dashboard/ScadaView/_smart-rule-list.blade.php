<ul class="grid grid-cols-1 gap-4 md:grid-cols-2" aria-label="Reglas configuradas">
    @foreach ($rules as $rule)
        @php
            $sensor = $sensors[$rule['sensor_key']] ?? [];
            $actuator = $actuators[$rule['actuator_key']] ?? $rule['actuator_key'];
            $threshold = rtrim(rtrim($rule['threshold'], '0'), '.');
        @endphp
        <li class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-700 dark:bg-slate-800">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h2 class="break-words text-lg font-semibold text-slate-900 dark:text-white">{{ $rule['name'] }}</h2>
                <span @class([
                    'rounded-full px-3 py-1 text-sm font-semibold',
                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200' => $rule['is_enabled'],
                    'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200' => ! $rule['is_enabled'],
                ])>{{ $rule['is_enabled'] ? 'Habilitada' : 'Pausada' }}</span>
            </div>
            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="font-semibold text-slate-600 dark:text-slate-300">Condición</dt>
                    <dd class="mt-1">{{ $sensor['name'] ?? $rule['sensor_key'] }} {{ $rule['direction'] === 'above' ? '≥' : '≤' }} {{ $threshold }} {{ $sensor['unit_symbol'] ?? '' }}</dd>
                </div>
                <div>
                    <dt class="font-semibold text-slate-600 dark:text-slate-300">Acción · {{ $actuator }}</dt>
                    <dd class="mt-1">Al activar {{ $rule['active_state'] === 1 ? 'encender' : 'apagar' }} · Al retornar {{ $rule['inactive_state'] === 1 ? 'encender' : 'apagar' }}</dd>
                </div>
            </dl>
            @can('manage-automation-definitions')
                @unless ($rule['is_enabled'])
                    <div class="mt-4 flex flex-wrap items-start gap-4 border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                        <a class="underline" href="{{ route('scada.smart-rules.edit', $rule['rule_uuid']) }}">Editar</a>
                        <details>
                            <summary class="cursor-pointer text-rose-700 dark:text-rose-300">Eliminar</summary>
                            <form class="mt-2" method="post" action="{{ route('scada.smart-rules.destroy', $rule['rule_uuid']) }}">
                                @csrf @method('DELETE')
                                <input type="hidden" name="version" value="{{ $rule['version'] }}">
                                <button class="font-semibold underline">Confirmar eliminación</button>
                            </form>
                        </details>
                    </div>
                @endunless
            @endcan
        </li>
    @endforeach
</ul>
@if ($rules === [])
    <p class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700 dark:bg-slate-800">No hay reglas en esta página.</p>
@endif
