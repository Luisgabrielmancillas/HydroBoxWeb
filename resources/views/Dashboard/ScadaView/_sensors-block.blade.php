@php
    $measurements = $scadaSnapshot['measurements'] ?? null;
    $rangesScada = $scadaSnapshot['ranges'] ?? [];

    // Misma lógica que en Comparación: bad / warn / ok
    $judgeScada = function ($val, $min, $max) {
        if ($val === null) return 'na';
        if ($min === null || $max === null) return 'na';

        if ($val < $min || $val > $max) {
            return 'bad';
        }

        $span = max($max - $min, 0.00001);
        $tol  = 0.10 * $span;

        if ($val <= $min + $tol || $val >= $max - $tol) {
            return 'warn';
        }

        return 'ok';
    };

    // Devuelve el estado de un sensor concreto
    $sensorValue = fn (string $key) => is_array($measurements)
        && array_key_exists($key, $measurements)
            ? $measurements[$key]
            : null;

    $sensorState = function (string $key) use ($sensorValue, $rangesScada, $judgeScada) {
        $value = $sensorValue($key);
        if ($value === null) {
            return 'na';
        }
        $range = $rangesScada[$key] ?? null;

        if (!$range) {
            return 'na';
        }

        return $judgeScada(
            (float) $value,
            $range['min'],
            $range['max'],
        );
    };

    // Clases Tailwind según el estado
    $pillClass = function (string $state) {
        return match ($state) {
            'bad'  => 'bg-rose-100 border-rose-400 text-rose-800',
            'warn' => 'bg-amber-100 border-amber-400 text-amber-800',
            'ok'   => 'bg-emerald-100 border-emerald-500 text-emerald-900',
            default=> 'bg-gray-50 border-gray-300 text-slate-900',
        };
    };
@endphp

{{-- SENSOR TEMP AMBIENTE --}}
<div id="tempSensor" class="absolute top-[78px] left-[47%] z-20 flex items-center">
    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('temp_ambiente')) }}">
        @if($sensorValue('temp_ambiente') !== null)
            T. Amb: {{ number_format((float) $sensorValue('temp_ambiente'), 1, '.', '') }}°C
        @else
            T. Amb: —°C
        @endif
    </span>
    <img src="{{ asset('images/temperatura.png') }}" alt="Sensor de Temperatura" class="ml-2 h-24 w-auto">
</div>

{{-- SENSOR HUMEDAD AMBIENTE --}}
<div id="humSensor" class="absolute top-[78px] left-[70%] z-20 flex items-center">
    <img src="{{ asset('images/humedad.png') }}" alt="Sensor de Humedad" class="h-24 w-auto">
    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('humedad')) }}">
        @if($sensorValue('humedad') !== null)
            Humedad: {{ number_format((float) $sensorValue('humedad'), 1, '.', '') }}%
        @else
            Humedad: —%
        @endif
    </span>
</div>

{{-- T. AGUA, ORP, pH --}}
<div class="absolute top-[79%] left-[32%] z-20 flex flex-col space-y-2 items-start">
    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('temp_agua')) }}">
        @if($sensorValue('temp_agua') !== null)
            T. Agua: {{ number_format((float) $sensorValue('temp_agua'), 1, '.', '') }}°C
        @else
            T. Agua: —°C
        @endif
    </span>

    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('orp')) }}">
        @if($sensorValue('orp') !== null)
            ORP: {{ number_format((float) $sensorValue('orp'), 0, '.', '') }} mV
        @else
            ORP: — mV
        @endif
    </span>

    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('ph')) }}">
        @if($sensorValue('ph') !== null)
            pH: {{ number_format((float) $sensorValue('ph'), 2, '.', '') }}
        @else
            pH: —
        @endif
    </span>
</div>

{{-- NIVEL DE AGUA --}}
<div class="absolute top-[75%] left-[58%] z-20">
    <span class="text-sm px-3 py-1 rounded-full border-2 shadow-md whitespace-nowrap
                 {{ $pillClass($sensorState('ultrasonico')) }}">
        @if($sensorValue('ultrasonico') !== null)
            N. Agua: {{ number_format((float) $sensorValue('ultrasonico'), 0, '.', '') }}cm
        @else
            N. Agua: —cm
        @endif
    </span>
</div>
