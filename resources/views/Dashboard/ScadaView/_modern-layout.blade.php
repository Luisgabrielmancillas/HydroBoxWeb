@php
    $lampKey = array_key_exists('led_lamp', $actuatorStates) ? 'led_lamp' : 'light';
    $canControlActuators = $canControlActuators ?? false;
    $canViewCamera = $canViewCamera ?? false;
    $devices = [
        ['id' => 'lamp', 'key' => $lampKey, 'legacy' => 5, 'name' => 'Lámpara', 'asset' => 'lamp.svg'],
        ['id' => 'fan', 'key' => 'fan', 'legacy' => 6, 'name' => 'Ventilador', 'asset' => 'fan.svg'],
        ['id' => 'ba', 'key' => 'water_pump', 'legacy' => 4, 'name' => 'Bomba de agua', 'asset' => 'water-pump.svg'],
    ];
    $dosers = [
        ['id' => 'bd1', 'key' => 'flora_micro_pump', 'legacy' => 2, 'name' => 'BD1 · FloraMicro', 'asset' => 'peristaltic-fm.svg', 'nutrient' => 'flora_micro'],
        ['id' => 'bd2', 'key' => 'flora_bloom_pump', 'legacy' => 3, 'name' => 'BD2 · FloraBloom', 'asset' => 'peristaltic-fb.svg', 'nutrient' => 'flora_bloom'],
        ['id' => 'bd3', 'key' => 'flora_grow_pump', 'legacy' => 1, 'name' => 'BD3 · FloraGrow', 'asset' => 'peristaltic-fg.svg', 'nutrient' => 'flora_grow'],
    ];
@endphp
<div class="hb-scada" id="scadaWorkspace">
    <div class="scada-title"><div><p>HYDROBOX · SUPERVISIÓN Y CONTROL</p><h1>SCADA hidropónico</h1></div><span>{{ $canControlActuators ? 'Administrador' : 'Solo lectura' }}</span></div>
    <p id="dosingRequestStatus" role="status" aria-live="polite" class="hidden scada-feedback"></p>
    <div class="scada-status-strip" aria-label="Estado del sistema">
        <div><i class="ri-leaf-line" aria-hidden="true"></i>Cultivo: <b data-scada-crop>{{ $selectedCrop->nombre ?? 'Sin selección' }}</b></div>
        <div><i class="ri-cpu-line" aria-hidden="true"></i><b id="scadaEquipmentStatus">Equipo: sin confirmar</b></div>
        <div><i class="ri-refresh-line" aria-hidden="true"></i>Consulta automática · 10 s</div>
        <div><i class="ri-time-line" aria-hidden="true"></i>Última lectura: <b data-scada-time>Sin datos</b></div>
        <a href="#scada-sensors"><i class="ri-error-warning-line" aria-hidden="true"></i><b data-scada-alerts>Sin lecturas</b></a>
        @can('view-smart-rules')
            <a href="{{ route('scada.automations.index') }}"><i class="ri-calendar-schedule-line" aria-hidden="true"></i>Automatizaciones</a>
            <a href="{{ route('scada.smart-rules') }}"><i class="ri-list-check-2" aria-hidden="true"></i>Reglas inteligentes</a>
        @endcan
    </div>
    <div id="scadaControlFeedback" role="status" aria-live="polite" class="hidden scada-feedback"></div>
    <div class="scada-workspace-grid">
        <div id="scada-sensors" class="scada-live-column">
            @include('Dashboard.ScadaView._sensors-block', ['scadaSnapshot' => $scadaSnapshot])
        </div>
        <section class="scada-diagram-panel" aria-label="Diagrama SCADA hidropónico">
            <div class="scada-diagram-heading"><h2>SCADA</h2><span>Estado reportado por el equipo</span></div>
            <div class="scada-central-content">
                <div class="scada-diagram-viewport">
                    @include('Dashboard.ScadaView._diagram')
                </div>
                <div class="scada-camera-dock">
                    @include('Dashboard.ScadaView._camera-panel')
                </div>
            </div>
            <p class="scada-diagram-note">Selecciona un componente para consultar su estado o utilizar sus controles. La animación indica un encendido reportado por un equipo disponible; «Pendiente» es una orden aún sin confirmar.</p>
        </section>
    </div>
    <dialog id="scadaComponentDialog" class="scada-component-dialog" aria-labelledby="scadaComponentTitle">
        <div class="scada-component-heading"><h2 id="scadaComponentTitle">Componente</h2><button type="button" data-close-component aria-label="Cerrar controles del componente">✕</button></div>
        <p class="scada-control-caption">{{ $legacyControlEnabled ? 'Modo de control anterior' : 'Solicitudes de control registradas en el servidor' }}</p>
        <div class="scada-component-content">
            <div data-control-feedback role="status" aria-live="polite" aria-atomic="true" class="hidden scada-feedback"></div>
            @foreach(array_merge($devices, $dosers) as $device)
                <div hidden data-component-control="{{ $device['id'] }}Toggle" data-component-name="{{ $device['name'] }}">
                    @include('Dashboard.ScadaView._actuator-control', ['device' => $device])
                </div>
            @endforeach
        </div>
        <p class="scada-state-note">Deseado es la orden solicitada. Reportado es la última respuesta del equipo; una solicitud pendiente no confirma ejecución.</p>
    </dialog>
</div>
