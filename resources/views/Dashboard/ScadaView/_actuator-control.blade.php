@php
    $state = $actuatorStates[$device['key']] ?? null;
    $reported = $state['reported_state'] ?? null;
    $reportedLabel = $reported === null ? 'Sin dato' : ((int) $reported === 1 ? 'Encendido' : 'Apagado');
    $availabilityLabels = ['online' => 'En línea', 'offline' => 'Fuera de línea', 'stale' => 'Desactualizado', 'unknown' => 'Desconocida', 'legacy' => 'Modo anterior'];
    $availability = $availabilityLabels[$state['availability_key'] ?? 'unknown'] ?? 'Desconocida';
    $canUseControl = isset($device['nutrient']) ? ($canRequestDose ?? false) : $canControlActuators;
@endphp
<article class="scada-device" data-actuator-summary="{{ $device['key'] }}">
    @if($device['id'] === 'lamp')
        <div id="lampControlGroup" data-actuator-id="{{ $device['legacy'] }}" data-actuator-key="{{ $device['key'] }}">
            <button id="lampToggle" type="button" class="scada-actuator-button" @disabled(!$canControlActuators || !$state) aria-label="Cambiar estado de {{ $device['name'] }}">
                <img id="lampImage" src="{{ asset('images/scada-modern/'.$device['asset']) }}" alt="">
                <div><b>{{ $device['name'] }}</b><span id="lampStatus" class="scada-device-status"><i id="lampDot"></i><span id="lampText">Lámpara: {{ $reportedLabel }}</span></span></div><i class="ri-arrow-right-s-line" aria-hidden="true"></i>
            </button>
        </div>
    @else
        <button id="{{ $device['id'] }}Toggle" type="button" class="scada-actuator-button" data-actuator-id="{{ $device['legacy'] }}" data-actuator-key="{{ $device['key'] }}" @if(isset($device['nutrient'])) data-nutrient-key="{{ $device['nutrient'] }}" @endif @disabled(!$canUseControl || !$state) aria-label="{{ isset($device['nutrient']) ? 'Dosificar con' : 'Cambiar estado de' }} {{ $device['name'] }}">
            <img id="{{ $device['id'] }}Image" src="{{ asset('images/scada-modern/'.$device['asset']) }}" alt="">
            <div><b>{{ $device['name'] }}</b><span id="{{ $device['id'] }}Status" class="scada-device-status"><i id="{{ $device['id'] }}Dot"></i><span id="{{ $device['id'] }}Text">{{ $reportedLabel }}</span></span></div><i class="ri-arrow-right-s-line" aria-hidden="true"></i>
        </button>
    @endif
    <dl class="scada-state-details">
        <div><dt>Deseado</dt><dd data-state-field="desired">{{ !$state ? 'Sin dato' : ((int) $state['desired_state'] === 1 ? 'Encendido' : 'Apagado') }}</dd></div>
        <div><dt>Reportado</dt><dd data-state-field="reported">{{ $reportedLabel }}</dd></div>
        <div><dt>Disponibilidad</dt><dd data-state-field="availability">{{ $availability }}</dd></div>
    </dl>
</article>
