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
    <div class="scada-status-strip" aria-label="Estado del sistema">
        <div><i class="ri-leaf-line" aria-hidden="true"></i>Cultivo: <b data-scada-crop>{{ $selectedCrop->nombre ?? 'Sin selección' }}</b></div>
        <div><i class="ri-cpu-line" aria-hidden="true"></i><b id="scadaEquipmentStatus">Equipo: sin confirmar</b></div>
        <div><i class="ri-refresh-line" aria-hidden="true"></i>Consulta automática · 10 s</div>
        <div><i class="ri-time-line" aria-hidden="true"></i>Última lectura: <b data-scada-time>Sin datos</b></div>
        <a href="#scada-sensors"><i class="ri-error-warning-line" aria-hidden="true"></i><b data-scada-alerts>Sin lecturas</b></a>
    </div>
    <div id="scadaControlFeedback" role="status" aria-live="polite" class="hidden scada-feedback"></div>
    <div class="scada-workspace-grid">
        <div id="scada-sensors" class="scada-live-column">
            @include('Dashboard.ScadaView._sensors-block', ['scadaSnapshot' => $scadaSnapshot])
        </div>
        <section class="scada-diagram-panel" aria-label="Diagrama SCADA hidropónico">
            <div class="scada-diagram-heading"><h2>El cultivo y sus componentes</h2><span>Estado reportado por el equipo</span></div>
            <div class="scada-diagram-viewport">
                @include('Dashboard.ScadaView._diagram')
            </div>
            <p class="scada-diagram-note">Selecciona un actuador en el diagrama o en el panel lateral. Los colores indican su estado reportado.</p>
        </section>
        <aside class="scada-control-panel" aria-label="Actuadores y cámara">
            <h2>Actuadores <i class="ri-settings-3-line" aria-hidden="true"></i></h2>
            <p class="scada-control-caption">{{ $legacyControlEnabled ? 'Control legacy habilitado' : 'Control mediante intents Core' }}</p>
            <div class="scada-actuator-list">
                @foreach($devices as $device)
                    @include('Dashboard.ScadaView._actuator-control', ['device' => $device])
                @endforeach
                <button type="button" class="scada-camera-row" data-open-camera><img src="{{ asset('images/scada-modern/camera-real.png') }}" alt=""><span><b>Cámara del cultivo</b><small>Ver transmisión</small></span><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
            </div>
            <section class="scada-dosing-panel" aria-label="Dosificación">
                <h3>Dosificación <small>Peristálticas</small></h3>
                @foreach($dosers as $device)
                    @include('Dashboard.ScadaView._actuator-control', ['device' => $device])
                @endforeach
            </section>
            <p class="scada-state-note">Deseado es la orden solicitada. Reportado es la última respuesta del equipo; una solicitud pendiente no confirma ejecución.</p>
            @include('Dashboard.ScadaView._camera-panel')
        </aside>
    </div>
</div>
