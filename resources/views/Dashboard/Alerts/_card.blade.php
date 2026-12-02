@php
    $severity = $alert['severity'];
    $status = $alert['status_key'];
    $severityStyle = match ($severity) {
        'critical' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
        'warning' => 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
        default => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    };
    $statusLabel = ['open' => 'Abierta', 'acknowledged' => 'Confirmada', 'resolved' => 'Resuelta'][$status];
    $subject = match ($alert['subject_key']) {
        'ph' => 'pH del agua', 'orp' => 'Potencial ORP', 'water_level' => 'Nivel del agua',
        'water_temperature' => 'Temperatura del agua', 'air_temperature' => 'Temperatura del aire', 'air_humidity' => 'Humedad del aire',
        'fan' => 'Ventilador', 'water_pump' => 'Bomba de agua', 'led_lamp' => 'Lámpara LED',
        'flora_grow_pump' => 'Bomba Flora Grow', 'flora_bloom_pump' => 'Bomba Flora Bloom', 'flora_micro_pump' => 'Bomba Flora Micro',
        default => null,
    };
    [$title, $detail] = match ($alert['alert_key']) {
        'telemetry_stale' => ['Lectura sin actualizar', 'La última lectura válida superó el tiempo de actualización esperado.'],
        'sensor_out_of_range' => ['Lectura fuera de rango', 'La última lectura válida está fuera del rango del cultivo activo.'],
        'water_level_critical' => ['Nivel de agua crítico', 'La última lectura válida está por debajo del mínimo del cultivo activo.'],
        'actuator_offline' => ['Actuador fuera de línea', 'El sistema perdió la conexión con el actuador.'],
        'command_timeout' => ['Orden sin confirmación', 'La vigencia de la orden terminó antes de que el equipo confirmara el resultado.'],
        'dosing_failed' => ['Dosificación sin completar', 'La solicitud falló o venció. Revisa su estado antes de repetirla.'],
        'automation_failed' => ['Automatización fallida', 'La última ejecución terminó con un error.'],
        'edge_offline' => ['El equipo principal dejó de responder', 'El equipo dejó de enviar su estado al sistema.'],
        'arduino_offline' => ['Arduino sin conexión', 'El equipo principal perdió la comunicación con el controlador.'],
        default => [$alert['summary'], $alert['detail']],
    };
    $dates = ['last_occurred_at' => 'Última aparición', 'acknowledged_at' => 'Confirmada', 'resolved_at' => 'Resuelta'];
@endphp
<li class="flex min-w-0 flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:p-5">
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
        <span class="rounded-full px-2.5 py-1 {{ $severityStyle }}">{{ $severities[$severity] }}</span>
        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-800 dark:bg-slate-800 dark:text-slate-100">{{ $statusLabel }}</span>
    </div>
    <div class="flex-1 space-y-1">
        <h2 class="wrap-anywhere text-lg font-bold text-slate-900 dark:text-white">{{ $title }}</h2>
        @if ($subject)
            <p class="text-sm font-medium text-slate-700 dark:text-slate-200">{{ $subject }}</p>
        @endif
        <p class="wrap-anywhere text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $detail }}</p>
    </div>
    <dl class="flex flex-wrap gap-x-5 gap-y-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
        @foreach ($dates as $key => $label)
            @if ($alert[$key])
                <div>
                    <dt class="text-slate-600 dark:text-slate-300">{{ $label }}</dt>
                    <dd class="font-semibold"><time datetime="{{ $alert[$key] }}">{{ \Illuminate\Support\Carbon::parse($alert[$key])->utc()->format('d/m/Y H:i') }} UTC</time></dd>
                </div>
            @endif
        @endforeach
        <div>
            <dt class="text-slate-600 dark:text-slate-300">Ocurrencias</dt>
            <dd class="font-semibold">{{ $alert['occurrence_count'] }}</dd>
        </div>
    </dl>
    @if ($status === 'open' && $canAcknowledge)
        <form method="post" action="{{ route('alerts.acknowledge', ['uuid' => $alert['alert_uuid']] + $filters) }}">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
            <button type="submit" class="{{ $action }}"><i class="ri-check-line" aria-hidden="true"></i> Confirmar alerta</button>
        </form>
    @endif
</li>
