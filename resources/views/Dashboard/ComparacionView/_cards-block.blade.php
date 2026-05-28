@php
    $fmt = function ($v) {
        if ($v === null || $v === '') return '—';

        $s = number_format((float) $v, 2, '.', '');
        return rtrim(rtrim($s, '0'), '.');
    };

    $judge = function ($val, $min, $max) {
        if ($val === null || $val === '') {
            return [
                'state' => 'na',
                'label' => 'Sin datos',
                'msg' => 'No hay una medición reciente disponible para este parámetro.',
            ];
        }

        if ($min === null || $max === null || $min === '' || $max === '') {
            return [
                'state' => 'na',
                'label' => 'Sin rango',
                'msg' => 'No hay un rango óptimo configurado para comparar este valor.',
            ];
        }

        $val = (float) $val;
        $min = (float) $min;
        $max = (float) $max;

        if ($val < $min) {
            return [
                'state' => 'bad',
                'label' => 'Bajo',
                'msg' => 'El valor está por debajo del mínimo aceptado.',
            ];
        }

        if ($val > $max) {
            return [
                'state' => 'bad',
                'label' => 'Alto',
                'msg' => 'El valor está por encima del máximo aceptado.',
            ];
        }

        $span = max($max - $min, 0.00001);
        $tol = 0.10 * $span;

        if ($val <= $min + $tol) {
            return [
                'state' => 'warn',
                'label' => 'Cerca del mínimo',
                'msg' => 'El valor aún está dentro del rango, pero cerca del límite inferior.',
            ];
        }

        if ($val >= $max - $tol) {
            return [
                'state' => 'warn',
                'label' => 'Cerca del máximo',
                'msg' => 'El valor aún está dentro del rango, pero cerca del límite superior.',
            ];
        }

        return [
            'state' => 'ok',
            'label' => 'Óptimo',
            'msg' => 'El valor se encuentra dentro del rango recomendado.',
        ];
    };

    $stateStyles = function ($state) {
        return match ($state) {
            'bad' => [
                'card' => 'border-rose-200 bg-rose-50/80 shadow-rose-100 dark:border-rose-500/30 dark:bg-rose-500/10 dark:shadow-none',
                'iconBox' => 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
                'badge' => 'bg-rose-100 text-rose-700 ring-1 ring-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/30',
                'value' => 'text-rose-700 dark:text-rose-300',
                'bar' => 'bg-rose-500',
                'dot' => 'bg-rose-600 ring-4 ring-rose-100 dark:bg-rose-300 dark:ring-rose-500/20',
            ],
            'warn' => [
                'card' => 'border-amber-200 bg-amber-50/80 shadow-amber-100 dark:border-amber-500/30 dark:bg-amber-500/10 dark:shadow-none',
                'iconBox' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
                'badge' => 'bg-amber-100 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30',
                'value' => 'text-amber-700 dark:text-amber-300',
                'bar' => 'bg-amber-500',
                'dot' => 'bg-amber-600 ring-4 ring-amber-100 dark:bg-amber-300 dark:ring-amber-500/20',
            ],
            'ok' => [
                'card' => 'border-emerald-200 bg-white shadow-sm dark:border-emerald-500/25 dark:bg-slate-900',
                'iconBox' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
                'badge' => 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30',
                'value' => 'text-emerald-700 dark:text-emerald-300',
                'bar' => 'bg-emerald-500',
                'dot' => 'bg-emerald-600 ring-4 ring-emerald-100 dark:bg-emerald-300 dark:ring-emerald-500/20',
            ],
            default => [
                'card' => 'border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900',
                'iconBox' => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300',
                'badge' => 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
                'value' => 'text-slate-700 dark:text-slate-200',
                'bar' => 'bg-slate-400',
                'dot' => 'bg-slate-500 ring-4 ring-slate-100 dark:bg-slate-300 dark:ring-slate-700',
            ],
        };
    };

    $progress = function ($val, $min, $max) {
        if ($val === null || $val === '' || $min === null || $max === null || $min === '' || $max === '') {
            return 0;
        }

        $val = (float) $val;
        $min = (float) $min;
        $max = (float) $max;
        $span = max($max - $min, 0.00001);

        return max(0, min(100, (($val - $min) / $span) * 100));
    };

    $stateCounts = [
        'ok' => 0,
        'warn' => 0,
        'bad' => 0,
        'na' => 0,
    ];

    $evaluatedRanges = [];

    foreach (($ranges ?? []) as $key => $r) {
        $val = $measurements[$key] ?? null;
        $state = $judge($val, $r['min'] ?? null, $r['max'] ?? null);

        $stateCounts[$state['state']] = ($stateCounts[$state['state']] ?? 0) + 1;

        $evaluatedRanges[$key] = [
            'range' => $r,
            'value' => $val,
            'state' => $state,
            'styles' => $stateStyles($state['state']),
            'percentage' => $progress($val, $r['min'] ?? null, $r['max'] ?? null),
        ];
    }

    $total = count($evaluatedRanges);
    $overallState = 'ok';

    if ($total === 0) {
        $overallState = 'na';
    } elseif (($stateCounts['bad'] ?? 0) > 0) {
        $overallState = 'bad';
    } elseif (($stateCounts['warn'] ?? 0) > 0) {
        $overallState = 'warn';
    } elseif (($stateCounts['na'] ?? 0) > 0) {
        $overallState = 'na';
    }

    $overallCopy = match ($overallState) {
        'bad' => [
            'title' => 'Atención requerida',
            'text' => 'Hay parámetros fuera del rango recomendado. Revisa los sensores marcados en rojo.',
            'class' => 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300',
        ],
        'warn' => [
            'title' => 'Sistema cerca de límite',
            'text' => 'No hay valores críticos, pero algunos parámetros están cerca de su límite aceptado.',
            'class' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300',
        ],
        'ok' => [
            'title' => 'Condiciones estables',
            'text' => 'Las mediciones recientes se encuentran dentro de los rangos recomendados.',
            'class' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300',
        ],
        default => [
            'title' => 'Información incompleta',
            'text' => 'Faltan datos o rangos configurados para completar la comparación.',
            'class' => 'border-slate-200 bg-white text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300',
        ],
    };

    $when = null;

    if (!empty($latest)) {
        $when = $latest->fecha ?? $latest->created_at ?? null;
    }
@endphp

@if(empty($ranges))
    <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-8 text-center shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
            <i class="ri-seedling-line text-3xl"></i>
        </div>

        <h3 class="mt-4 text-xl font-black text-slate-900 dark:text-white">
            No hay rangos configurados
        </h3>

        <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-slate-500 dark:text-slate-400">
            Para comparar las mediciones necesitas configurar los rangos mínimos y máximos de la hortaliza seleccionada.
        </p>
    </div>
@else
    <div class="space-y-6">

        {{-- Resumen dinámico --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <article class="rounded-3xl border p-5 shadow-sm lg:col-span-5 {{ $overallCopy['class'] }}">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/70 text-xl shadow-sm dark:bg-slate-950/30">
                        @if($overallState === 'bad')
                            <i class="ri-error-warning-line"></i>
                        @elseif($overallState === 'warn')
                            <i class="ri-alert-line"></i>
                        @elseif($overallState === 'ok')
                            <i class="ri-checkbox-circle-line"></i>
                        @else
                            <i class="ri-information-line"></i>
                        @endif
                    </div>

                    <div>
                        <h3 class="text-lg font-black">
                            {{ $overallCopy['title'] }}
                        </h3>

                        <p class="mt-1 text-sm leading-6">
                            {{ $overallCopy['text'] }}
                        </p>

                        <p class="mt-3 text-xs font-semibold opacity-80">
                            @if($when)
                                Última lectura: <b>{{ $when }}</b>
                            @else
                                No hay registros recientes en <code>registro_mediciones</code>.
                            @endif
                        </p>
                    </div>
                </div>
            </article>

            <div class="grid grid-cols-2 gap-4 lg:col-span-7 xl:grid-cols-4">
                <article class="rounded-3xl border border-emerald-200 bg-white p-5 text-center shadow-sm dark:border-emerald-500/25 dark:bg-slate-900">
                    <p class="text-3xl font-black text-emerald-600 dark:text-emerald-300">
                        {{ $stateCounts['ok'] }}
                    </p>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        En rango
                    </p>
                </article>

                <article class="rounded-3xl border border-amber-200 bg-white p-5 text-center shadow-sm dark:border-amber-500/25 dark:bg-slate-900">
                    <p class="text-3xl font-black text-amber-600 dark:text-amber-300">
                        {{ $stateCounts['warn'] }}
                    </p>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        Cerca límite
                    </p>
                </article>

                <article class="rounded-3xl border border-rose-200 bg-white p-5 text-center shadow-sm dark:border-rose-500/25 dark:bg-slate-900">
                    <p class="text-3xl font-black text-rose-600 dark:text-rose-300">
                        {{ $stateCounts['bad'] }}
                    </p>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        Fuera rango
                    </p>
                </article>

                <article class="rounded-3xl border border-slate-200 bg-white p-5 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <p class="text-3xl font-black text-slate-700 dark:text-slate-200">
                        {{ $stateCounts['na'] }}
                    </p>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        Sin datos
                    </p>
                </article>
            </div>
        </div>

        {{-- Tarjetas comparativas --}}
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
            @foreach($evaluatedRanges as $key => $item)
                @php
                    $r = $item['range'];
                    $val = $item['value'];
                    $state = $item['state'];
                    $styles = $item['styles'];
                    $pct = $item['percentage'];

                    $icon = $r['icon'] ?? 'ri-pulse-line';
                    $unit = $r['unit'] ?? '';
                    $label = $r['label'] ?? ucfirst(str_replace('_', ' ', $key));
                    $min = $r['min'] ?? null;
                    $max = $r['max'] ?? null;
                @endphp

                <article class="group overflow-hidden rounded-3xl border p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md {{ $styles['card'] }}">
                    <header class="flex items-start justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="flex h-12 w-12 items-center justify-center rounded-2xl {{ $styles['iconBox'] }}">
                                <i class="{{ $icon }} text-2xl"></i>
                            </div>

                            <div>
                                <h4 class="font-black text-slate-900 dark:text-white">
                                    {{ $label }}
                                </h4>
                                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                    Comparación con rango óptimo
                                </p>
                            </div>
                        </div>

                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-black {{ $styles['badge'] }}">
                            {{ $state['label'] }}
                        </span>
                    </header>

                    <div class="mt-5 flex items-end justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                Valor actual
                            </p>

                            <p class="mt-1 text-4xl font-black tracking-tight {{ $styles['value'] }}">
                                @if($val !== null && $val !== '')
                                    {{ $fmt($val) }}<span class="text-lg">{{ $unit }}</span>
                                @else
                                    —<span class="text-lg">{{ $unit }}</span>
                                @endif
                            </p>
                        </div>

                        <div class="text-right">
                            <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                Rango
                            </p>

                            <p class="mt-1 text-sm font-black text-slate-700 dark:text-slate-200">
                                {{ $fmt($min) }}–{{ $fmt($max) }}{{ $unit }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-5">
                        <div class="relative h-3 rounded-full bg-slate-200 dark:bg-slate-800">
                            <div class="absolute left-0 top-0 h-3 rounded-full {{ $styles['bar'] }}"
                                 style="width: {{ $val !== null && $val !== '' ? max(6, $pct) : 0 }}%;">
                            </div>

                            @if($val !== null && $val !== '')
                                <span class="absolute top-1/2 h-4 w-4 -translate-y-1/2 rounded-full {{ $styles['dot'] }}"
                                      style="left: calc({{ $pct }}% - 0.5rem);">
                                </span>
                            @endif
                        </div>

                        <div class="mt-2 flex items-center justify-between text-[11px] font-bold text-slate-400">
                            <span>Mín. {{ $fmt($min) }}{{ $unit }}</span>
                            <span>Máx. {{ $fmt($max) }}{{ $unit }}</span>
                        </div>
                    </div>

                    <div class="mt-5 rounded-2xl border border-white/60 bg-white/55 p-4 text-sm font-semibold leading-6 text-slate-700 backdrop-blur dark:border-white/10 dark:bg-slate-950/25 dark:text-slate-300">
                        {{ $state['msg'] }}
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Leyenda --}}
        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h4 class="font-black text-slate-900 dark:text-white">
                        Criterio de evaluación
                    </h4>
                    <p class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">
                        Un valor se marca como cercano al límite cuando está dentro del 10% inferior o superior del rango óptimo.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Dentro de rango
                    </span>

                    <span class="inline-flex items-center gap-2 rounded-full bg-amber-50 px-3 py-2 text-xs font-bold text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30">
                        <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                        Cerca del límite
                    </span>

                    <span class="inline-flex items-center gap-2 rounded-full bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30">
                        <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                        Fuera de rango
                    </span>
                </div>
            </div>
        </div>
    </div>
@endif