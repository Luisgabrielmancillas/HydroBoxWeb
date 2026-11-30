<x-app-layout title="Automatizaciones | HydroBox">
    <section class="definition-page definition-calendar mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <x-definition-heading kind="calendar" title="Automatizaciones"
            description="Programa las tareas del cultivo y consulta cuándo se ejecuta cada una."
            create-route="scada.automations.create" create-label="Nueva automatización" />
        @include('Dashboard.ScadaView._definition-feedback')
        <div data-scada-definition-list>
            @if ($rules)
                <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Calendarios del cultivo">
                    @foreach ($rules as $rule)
                        @php
                            $action = $rule['action'];
                            $schedule = $rule['schedule'];
                            $once = $schedule['schedule_type'] === 'once';
                            $daily = $schedule['schedule_type'] === 'daily';
                            $zone = $schedule['timezone_name'] ?? 'UTC';
                            $days = [1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
                            $actionLabel = match ($action['action_key']) {
                                'set_state' => $action['target_state'] ? 'Encender' : 'Apagar',
                                'run_for' => 'Activar durante '.$action['duration_seconds'].' s',
                                'nutrient_dose' => 'Dosificar '.$action['amount_ml'].' ml',
                            };
                        @endphp
                        <li class="definition-card flex flex-col">
                            <div class="flex items-start gap-3">
                                <span class="definition-card-icon" aria-hidden="true"><i class="ri-calendar-event-line"></i></span>
                                <div class="min-w-0 flex-1">
                                    <h2 class="break-words text-lg font-bold">{{ $rule['name'] }}</h2>
                                    <p class="definition-muted mt-1 text-sm">{{ $actuators[$action['actuator_key']] ?? $action['actuator_key'] }}</p>
                                </div>
                                @include('Dashboard.ScadaView._definition-badge', ['activeLabel' => 'Activa'])
                            </div>
                            <div class="definition-inset mt-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="definition-accent font-bold">{{ $once ? \Carbon\CarbonImmutable::parse($schedule['once_at'])->utc()->format('d/m/Y H:i') : substr($schedule['time_of_day'], 0, 5) }}</span>
                                    <span class="definition-muted text-sm">{{ $once ? 'Una vez · UTC' : ($daily ? 'Cada día' : 'Días seleccionados') }}</span>
                                </div>
                                @unless ($once)
                                    <div class="mt-2 grid grid-cols-7 gap-1" aria-label="Días programados">
                                        @foreach ($days as $day => $label)
                                            @php($scheduled = $daily || in_array($day, $schedule['iso_weekdays'] ?? [], true))
                                            <span class="definition-day" @if($scheduled) data-selected @endif
                                                aria-label="{{ $label }} {{ $scheduled ? 'programado' : 'sin programación' }}">{{ $label }}</span>
                                        @endforeach
                                    </div>
                                    <p class="definition-muted mt-2 break-words text-xs">{{ $zone }}</p>
                                @endunless
                            </div>
                            <dl class="mt-4 flex-1 space-y-2 text-sm">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <dt class="definition-muted"><i class="ri-flashlight-line" aria-hidden="true"></i> Acción</dt>
                                    <dd class="font-semibold">{{ $actionLabel }}</dd>
                                </div>
                                @if ($rule['is_enabled'])
                                    <div class="flex flex-wrap items-baseline gap-x-2">
                                        <dt class="definition-muted"><i class="ri-time-line" aria-hidden="true"></i> Próxima ejecución</dt>
                                        <dd class="font-semibold">{{ $rule['next_run_at'] ? \Carbon\CarbonImmutable::parse($rule['next_run_at'])->setTimezone($zone)->format('d/m/Y H:i T') : 'Sin próxima ejecución calculada' }}</dd>
                                    </div>
                                @endif
                            </dl>
                            @can('manage-automation-definitions')
                                <div class="definition-card-footer flex flex-wrap items-start gap-2">
                                    <a class="definition-action" href="{{ route('scada.automations.edit', $rule['rule_uuid']) }}"><i class="ri-edit-line" aria-hidden="true"></i> Editar</a>
                                    <form method="post" action="{{ route('scada.automations.state', $rule['rule_uuid']) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="version" value="{{ $rule['version'] }}">
                                        <input type="hidden" name="is_enabled" value="{{ $rule['is_enabled'] ? 0 : 1 }}">
                                        <button class="definition-action"><i class="{{ $rule['is_enabled'] ? 'ri-pause-line' : 'ri-play-line' }}" aria-hidden="true"></i> {{ $rule['is_enabled'] ? 'Pausar' : 'Activar' }}</button>
                                    </form>
                                    @include('Dashboard.ScadaView._definition-delete', ['destroyRoute' => 'scada.automations.destroy'])
                                </div>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="definition-card">
                    <span class="definition-card-icon" aria-hidden="true"><i class="ri-calendar-line"></i></span>
                    <p class="mt-3 font-semibold">No hay automatizaciones en esta página.</p>
                </div>
            @endif
            @include('Dashboard.ScadaView._definition-pagination', ['index' => 'scada.automations.index'])
        </div>
    </section>
</x-app-layout>
