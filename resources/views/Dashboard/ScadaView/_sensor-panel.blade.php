@php
    $values = $scadaSnapshot['measurements'] ?? [];
    $ranges = $scadaSnapshot['ranges'] ?? [];
    $sensors = [
        'temp_ambiente' => ['Temp. aire', 'T. Amb', '°C', 1, 'ri-temp-hot-line'],
        'humedad' => ['Humedad', 'Humedad', '%', 1, 'ri-water-percent-line'],
        'temp_agua' => ['Temp. agua', 'T. Agua', '°C', 1, 'ri-temp-cold-line'],
        'ph' => ['pH', 'pH', '', 2, 'ri-test-tube-line'],
        'orp' => ['ORP', 'ORP', 'mV', 1, 'ri-bubble-chart-line'],
        'ultrasonico' => ['Nivel agua', 'N. Agua', 'cm', 1, 'ri-radar-line'],
    ];
    $outside = 0;
    $available = 0;
    $evaluated = 0;
    $items = [];
    foreach ($sensors as $key => [$label, $short, $unit, $decimals, $icon]) {
        $value = $values[$key] ?? null;
        $range = $ranges[$key] ?? null;
        $state = 'unknown';
        $status = $value === null ? 'Sin datos' : 'Sin rango';
        if ($value !== null) {
            $available++;
            if ($range !== null) {
                $evaluated++;
                if ($value < $range['min']) { $state = 'low'; $status = 'Bajo'; $outside++; }
                elseif ($value > $range['max']) { $state = 'high'; $status = 'Alto'; $outside++; }
                elseif ($value <= $range['min'] + 0.1 * ($range['max'] - $range['min']) || $value >= $range['max'] - 0.1 * ($range['max'] - $range['min'])) { $state = 'limit'; $status = 'Límite'; }
                else { $state = 'normal'; $status = 'Normal'; }
            }
        }
        $formatted = $value === null ? '—' : number_format((float) $value, $decimals, '.', '');
        $reading = $short.': '.$formatted.($unit === '' ? '' : ' '.$unit);
        $items[$key] = compact('label', 'unit', 'icon', 'state', 'status', 'formatted', 'reading', 'range');
    }
    $captured = $scadaSnapshot['latest']->fecha ?? null;
    $capturedText = $captured ? \Illuminate\Support\Carbon::parse($captured)->format('d/m H:i:s') : 'Sin datos';
    $alertText = match (true) {
        $available === 0 => 'Sin lecturas',
        $evaluated === 0 => 'Sin rangos configurados',
        default => $outside.' fuera de rango',
    };
    $alertLevel = $outside > 0 ? 'warning' : ($evaluated > 0 ? 'normal' : 'unknown');
@endphp
<aside class="scada-live-panel" aria-label="Variables en vivo" data-scada-snapshot data-crop="{{ $scadaSnapshot['selected_crop']->nombre ?? 'Sin selección' }}" data-captured="{{ $capturedText }}" data-alert-text="{{ $alertText }}" data-alert-level="{{ $alertLevel }}">
    <h2><i class="ri-pulse-line" aria-hidden="true"></i>Variables en vivo</h2>
    <div class="scada-live-list">
        @foreach($items as $key => $item)
            <article class="scada-live-item" data-reading="{{ $key }}" data-reading-text="{{ $item['reading'] }}" data-reading-state="{{ $item['state'] }}">
                <i class="{{ $item['icon'] }} scada-metric-icon" aria-hidden="true"></i>
                <div><h3>{{ $item['label'] }}</h3><strong>{{ $item['formatted'] }} <small>{{ $item['unit'] }}</small></strong></div>
                <span class="scada-reading-badge">{{ $item['status'] }}</span>
                @if($item['range'])<p class="scada-range">Rango: {{ $item['range']['min'] }}–{{ $item['range']['max'] }} {{ $item['unit'] }}</p>@endif
            </article>
        @endforeach
    </div>
    <p class="scada-updated"><i class="ri-time-line" aria-hidden="true"></i>Lectura: {{ $capturedText }}</p>
</aside>
