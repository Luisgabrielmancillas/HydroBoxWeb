<x-app-layout title="Reglas inteligentes | HydroBox">
    <section class="definition-page definition-smart mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <x-definition-heading kind="smart" title="Reglas inteligentes"
            description="Consulta qué lectura activa cada regla y qué hace el equipo al regresar al rango."
            create-route="scada.smart-rules.create" create-label="Nueva regla" />
        @include('Dashboard.ScadaView._definition-feedback')
        <div data-scada-definition-list>
            @if ($rules)
                <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Reglas configuradas">
                    @foreach ($rules as $rule)
                        @php
                            $sensor = $sensors[$rule['sensor_key']] ?? [];
                            $actuator = $actuators[$rule['actuator_key']] ?? $rule['actuator_key'];
                            $value = (string) $rule['threshold'];
                            $threshold = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
                        @endphp
                        <li class="definition-card flex flex-col">
                            <div class="flex items-start gap-3">
                                <span class="definition-card-icon" aria-hidden="true"><i class="ri-git-branch-line"></i></span>
                                <h2 class="min-w-0 flex-1 break-words text-lg font-bold">{{ $rule['name'] }}</h2>
                                @include('Dashboard.ScadaView._definition-badge', ['activeLabel' => 'Habilitada'])
                            </div>
                            <dl class="mt-4 flex-1">
                                <div class="definition-inset">
                                    <dt class="definition-muted text-sm"><i class="ri-pulse-line" aria-hidden="true"></i> Condición</dt>
                                    <dd class="mt-1 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                        <span class="font-semibold">{{ $sensor['name'] ?? $rule['sensor_key'] }}</span>
                                        <span class="definition-accent text-lg font-bold">{{ $rule['direction'] === 'above' ? '≥' : '≤' }} {{ $threshold }} {{ $sensor['unit_symbol'] ?? '' }}</span>
                                    </dd>
                                </div>
                                <div class="definition-inset mt-2">
                                    <dt class="definition-muted text-sm"><i class="definition-accent ri-arrow-down-line" aria-hidden="true"></i> Acción</dt>
                                    <dd class="mt-1 font-semibold">{{ $actuator }}</dd>
                                    <dd class="mt-2 grid grid-cols-2 gap-3 text-sm">
                                        <span><span class="definition-muted block">Al activar</span>{{ $rule['active_state'] === 1 ? 'Encender' : 'Apagar' }}</span>
                                        <span><span class="definition-muted block">Al retornar</span>{{ $rule['inactive_state'] === 1 ? 'Encender' : 'Apagar' }}</span>
                                    </dd>
                                </div>
                            </dl>
                            @can('manage-automation-definitions')
                                @unless ($rule['is_enabled'])
                                    <div class="definition-card-footer flex flex-wrap items-start gap-2">
                                        <a class="definition-action" href="{{ route('scada.smart-rules.edit', $rule['rule_uuid']) }}"><i class="ri-edit-line" aria-hidden="true"></i> Editar</a>
                                        @include('Dashboard.ScadaView._definition-delete', ['destroyRoute' => 'scada.smart-rules.destroy'])
                                    </div>
                                @endunless
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="definition-card">
                    <span class="definition-card-icon" aria-hidden="true"><i class="ri-flow-chart"></i></span>
                    <p class="mt-3 font-semibold">No hay reglas en esta página.</p>
                </div>
            @endif
            @include('Dashboard.ScadaView._definition-pagination', ['index' => 'scada.smart-rules'])
        </div>
    </section>
</x-app-layout>
