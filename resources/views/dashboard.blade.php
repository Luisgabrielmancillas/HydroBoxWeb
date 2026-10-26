<x-app-layout title="Resumen | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-cyan-600 dark:text-cyan-400">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Resumen del sistema
                </h2>
            </div>

            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 shadow-xs dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                Hortaliza seleccionada:
                @if(!empty($selectedCrop))
                    <b>{{ $selectedCrop->nombre }}</b>
                @else
                    <b>No hay</b>
                @endif
            </span>
        </div>
    </x-slot>

    <div class="min-h-screen bg-slate-50 px-4 py-6 dark:bg-slate-950 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">

            {{-- Hero / Estado general --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="relative grid gap-6 p-6 lg:grid-cols-[1.2fr_0.8fr] lg:p-8">
                    <div class="absolute inset-0 bg-gradient-to-br from-cyan-500/10 via-transparent to-emerald-500/10"></div>

                    <div class="relative">
                        <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-cyan-200 bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-700 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300">
                            <span class="h-2 w-2 animate-pulse rounded-full bg-cyan-500"></span>
                            Monitoreo activo
                        </div>

                        <h1 class="max-w-2xl text-3xl font-black tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                            Estado ambiental e hídrico del cultivo
                        </h1>

                        <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                            Visualiza las lecturas actuales de sensores, detecta valores fuera del rango óptimo
                            y revisa el comportamiento reciente de las mediciones del sistema hidropónico.
                        </p>
                    </div>

                    <div class="relative grid grid-cols-3 gap-3">
                        <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                            <p id="summaryNormal" class="text-2xl font-black text-emerald-600 dark:text-emerald-400">0</p>
                            <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Óptimos</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                            <p id="summaryAlerts" class="text-2xl font-black text-rose-600 dark:text-rose-400">0</p>
                            <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Alertas</p>
                        </div>

                        <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                            <p class="text-2xl font-black text-cyan-600 dark:text-cyan-400">10s</p>
                            <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Lectura</p>
                        </div>

                        <div class="col-span-3 rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-400">
                                        Última actualización
                                    </p>
                                    <p id="summaryUpdated" class="mt-1 text-sm font-bold text-slate-700 dark:text-slate-200">
                                        Esperando datos...
                                    </p>
                                </div>
                                <div class="flex h-10 w-10 items-center justify-center rounded-2xl bg-cyan-100 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300">
                                    ↻
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Sensores --}}
            <section>
                <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-lg font-black text-slate-900 dark:text-white">
                            Lecturas en tiempo real
                        </h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            Cada tarjeta compara el valor actual contra el rango óptimo de la hortaliza seleccionada.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {{-- Temperatura aire --}}
                    <article id="sensorCardTempAire" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-50 text-sm font-black text-rose-600 dark:bg-rose-500/10 dark:text-rose-300">
                                    TA
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">Temp. aire</h4>
                                    <p id="gaugeTempAireRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugeTempAireStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugeTempAireValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Ambiente</p>
                            </div>
                            <canvas id="gaugeTempAire" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>

                    {{-- Humedad aire --}}
                    <article id="sensorCardHumedad" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-sm font-black text-emerald-600 dark:bg-emerald-500/10 dark:text-emerald-300">
                                    HA
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">Humedad aire</h4>
                                    <p id="gaugeHumedadRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugeHumedadStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugeHumedadValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Ambiente</p>
                            </div>
                            <canvas id="gaugeHumedad" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>

                    {{-- Temperatura agua --}}
                    <article id="sensorCardTempAgua" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-50 text-sm font-black text-amber-600 dark:bg-amber-500/10 dark:text-amber-300">
                                    TG
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">Temp. agua</h4>
                                    <p id="gaugeTempAguaRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugeTempAguaStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugeTempAguaValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Solución</p>
                            </div>
                            <canvas id="gaugeTempAgua" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>

                    {{-- pH --}}
                    <article id="sensorCardPH" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-sm font-black text-indigo-600 dark:bg-indigo-500/10 dark:text-indigo-300">
                                    pH
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">pH agua</h4>
                                    <p id="gaugePHRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugePHStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugePHValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Acidez</p>
                            </div>
                            <canvas id="gaugePH" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>

                    {{-- Nivel agua --}}
                    <article id="sensorCardNivel" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-cyan-50 text-sm font-black text-cyan-600 dark:bg-cyan-500/10 dark:text-cyan-300">
                                    NA
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">Nivel agua</h4>
                                    <p id="gaugeNivelRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugeNivelStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugeNivelValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Depósito</p>
                            </div>
                            <canvas id="gaugeNivel" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>

                    {{-- ORP --}}
                    <article id="sensorCardORP" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-fuchsia-50 text-sm font-black text-fuchsia-600 dark:bg-fuchsia-500/10 dark:text-fuchsia-300">
                                    OR
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white">ORP</h4>
                                    <p id="gaugeORPRange" class="text-xs text-slate-500 dark:text-slate-400">Rango: --</p>
                                </div>
                            </div>
                            <span id="gaugeORPStatus" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                Sin lectura
                            </span>
                        </div>

                        <div class="mt-4 grid grid-cols-[1fr_150px] items-center gap-3">
                            <div>
                                <p id="gaugeORPValue" class="text-3xl font-black tracking-tight text-slate-900 dark:text-white">--</p>
                                <p class="mt-1 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Oxidación</p>
                            </div>
                            <canvas id="gaugeORP" class="mx-auto h-28 w-40"></canvas>
                        </div>
                    </article>
                </div>
            </section>

            {{-- Gráficas --}}
            <section class="grid grid-cols-1 gap-6 xl:grid-cols-12">
                <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900 xl:col-span-5">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-black text-slate-900 dark:text-white">
                                Promedio de mediciones
                            </h3>
                            <p class="text-sm text-slate-500 dark:text-slate-400">
                                Comparativa general por tipo de sensor.
                            </p>
                        </div>
                    </div>

                    <div class="relative h-[320px] w-full">
                        <canvas id="barChart" class="h-full w-full"></canvas>
                        <div id="barChartEmpty" class="hidden absolute inset-0 flex items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-6 text-center text-sm font-semibold text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-400">
                            No se encontraron registros para la hortaliza seleccionada.
                        </div>
                    </div>
                </article>

                <article class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900 xl:col-span-7">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-black text-slate-900 dark:text-white">
                                Mediciones recientes
                            </h3>
                            <p class="text-sm text-slate-500 dark:text-slate-400">
                                Evolución de las últimas lecturas registradas.
                            </p>
                        </div>
                    </div>

                    <div class="relative h-[320px] w-full">
                        <canvas id="lineChart" class="h-full w-full"></canvas>
                        <div id="lineChartEmpty" class="hidden absolute inset-0 flex items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 px-6 text-center text-sm font-semibold text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-400">
                            No se encontraron registros para la hortaliza seleccionada.
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </div>

    @push('chart-library')
        <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1"></script>
    @endpush

    @push('scripts')
    <script>
        const LATEST_URL = @json(route('dashboard.latest'));
        const CHART_URL = @json(route('dashboard.chart'));

        let barChartInstance = null;
        let lineChartInstance = null;
        let currentRanges = {};
        let chartDataCache = null;

        let currentSummary = {
            normal: 0,
            alerts: 0,
            empty: 0,
        };

        const DEFAULT_RANGES = {
            tempAire: { min: 10, max: 35 },
            humAire: { min: 40, max: 80 },
            tempAgua: { min: 15, max: 28 },
            ph: { min: 5.5, max: 7.0 },
            orp: { min: 200, max: 800 },
            nivelAgua: { min: 10, max: 80 },
        };

        const SENSOR_META = {
            tempAire: {
                gaugeId: 'gaugeTempAire',
                valueId: 'gaugeTempAireValue',
                statusId: 'gaugeTempAireStatus',
                rangeId: 'gaugeTempAireRange',
                unit: '°C',
                decimals: 1,
                visualBaseMax: 50,
            },
            humAire: {
                gaugeId: 'gaugeHumedad',
                valueId: 'gaugeHumedadValue',
                statusId: 'gaugeHumedadStatus',
                rangeId: 'gaugeHumedadRange',
                unit: '%',
                decimals: 1,
                visualBaseMax: 100,
            },
            tempAgua: {
                gaugeId: 'gaugeTempAgua',
                valueId: 'gaugeTempAguaValue',
                statusId: 'gaugeTempAguaStatus',
                rangeId: 'gaugeTempAguaRange',
                unit: '°C',
                decimals: 1,
                visualBaseMax: 50,
            },
            ph: {
                gaugeId: 'gaugePH',
                valueId: 'gaugePHValue',
                statusId: 'gaugePHStatus',
                rangeId: 'gaugePHRange',
                unit: '',
                decimals: 2,
                visualBaseMax: 14,
            },
            nivelAgua: {
                gaugeId: 'gaugeNivel',
                valueId: 'gaugeNivelValue',
                statusId: 'gaugeNivelStatus',
                rangeId: 'gaugeNivelRange',
                unit: 'cm',
                decimals: 1,
                visualBaseMax: 100,
            },
            orp: {
                gaugeId: 'gaugeORP',
                valueId: 'gaugeORPValue',
                statusId: 'gaugeORPStatus',
                rangeId: 'gaugeORPRange',
                unit: 'mV',
                decimals: 0,
                visualBaseMax: 900,
            },
        };

        function numeric(value) {
            const parsed = Number(value);
            return Number.isFinite(parsed) ? parsed : null;
        }

        function getRange(rangeKey) {
            return currentRanges?.[rangeKey] || DEFAULT_RANGES[rangeKey] || { min: 0, max: 100 };
        }

        function formatValue(value, meta) {
            if (value === null) return '--';

            const formatted = value.toFixed(meta.decimals);
            return meta.unit ? `${formatted} ${meta.unit}` : formatted;
        }

        function formatRange(range, unit = '') {
            if (!range) return 'Rango: --';

            const suffix = unit ? ` ${unit}` : '';
            return `Rango: ${range.min}${suffix} - ${range.max}${suffix}`;
        }

        function getSensorState(value, range) {
            if (value === null) {
                return {
                    key: 'empty',
                    label: 'Sin dato',
                    valueClass: 'text-slate-500 dark:text-slate-400',
                    badgeClass: 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
                    color: '#94a3b8',
                };
            }

            if (value < range.min) {
                return {
                    key: 'alerts',
                    label: 'Bajo',
                    valueClass: 'text-amber-600 dark:text-amber-400',
                    badgeClass: 'bg-amber-50 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30',
                    color: '#f59e0b',
                };
            }

            if (value > range.max) {
                return {
                    key: 'alerts',
                    label: 'Alto',
                    valueClass: 'text-rose-600 dark:text-rose-400',
                    badgeClass: 'bg-rose-50 text-rose-700 ring-1 ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30',
                    color: '#ef4444',
                };
            }

            return {
                key: 'normal',
                label: 'Óptimo',
                valueClass: 'text-emerald-600 dark:text-emerald-400',
                badgeClass: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
                color: '#10b981',
            };
        }

        function resetSummary() {
            currentSummary = {
                normal: 0,
                alerts: 0,
                empty: 0,
            };
        }

        function updateSummary() {
            const normalElement = document.getElementById('summaryNormal');
            const alertsElement = document.getElementById('summaryAlerts');
            const updatedElement = document.getElementById('summaryUpdated');

            if (normalElement) normalElement.textContent = currentSummary.normal;
            if (alertsElement) alertsElement.textContent = currentSummary.alerts;

            if (updatedElement) {
                const now = new Date();
                updatedElement.textContent = now.toLocaleTimeString('es-MX', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                });
            }
        }

        function updateSensor(rangeKey, rawValue) {
            const meta = SENSOR_META[rangeKey];
            if (!meta) return;

            const value = numeric(rawValue);
            const range = getRange(rangeKey);
            const state = getSensorState(value, range);

            currentSummary[state.key]++;

            const valueElement = document.getElementById(meta.valueId);
            const statusElement = document.getElementById(meta.statusId);
            const rangeElement = document.getElementById(meta.rangeId);

            if (valueElement) {
                valueElement.textContent = formatValue(value, meta);
                valueElement.className = `text-3xl font-black tracking-tight ${state.valueClass}`;
            }

            if (statusElement) {
                statusElement.textContent = state.label;
                statusElement.className = `rounded-full px-3 py-1 text-xs font-bold ${state.badgeClass}`;
            }

            if (rangeElement) {
                rangeElement.textContent = formatRange(range, meta.unit);
            }

            const safeValue = value ?? 0;
            const visualMax = Math.max(
                meta.visualBaseMax,
                range.max * 1.25,
                safeValue * 1.1,
                range.max + 5
            );

            createGauge(meta.gaugeId, safeValue, visualMax, state.color, value === null);
        }

        function createGauge(id, value, max, color, isEmpty = false) {
            const canvas = document.getElementById(id);
            if (!canvas) return;

            const dpr = window.devicePixelRatio || 1;
            const width = 180;
            const height = 128;

            canvas.width = width * dpr;
            canvas.height = height * dpr;
            canvas.style.width = `${width}px`;
            canvas.style.height = `${height}px`;

            const ctx = canvas.getContext('2d');
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const isDark = document.documentElement.classList.contains('dark');

            const centerX = width / 2;
            const centerY = 102;
            const radius = 68;

            const startAngle = Math.PI;
            const endAngle = 2 * Math.PI;
            const angleRange = endAngle - startAngle;

            const safeMax = Math.max(max, 1);
            const normalized = Math.max(0, Math.min(value / safeMax, 1));
            const fillAngle = startAngle + angleRange * normalized;

            ctx.lineCap = 'round';

            ctx.beginPath();
            ctx.arc(centerX, centerY, radius, startAngle, endAngle);
            ctx.strokeStyle = isDark ? '#1f2937' : '#e5e7eb';
            ctx.lineWidth = 14;
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(centerX, centerY, radius, startAngle, fillAngle);
            ctx.strokeStyle = isEmpty ? (isDark ? '#475569' : '#cbd5e1') : color;
            ctx.lineWidth = 14;
            ctx.stroke();

            const needleLength = radius - 12;
            const markerX = centerX + needleLength * Math.cos(fillAngle);
            const markerY = centerY + needleLength * Math.sin(fillAngle);

            ctx.beginPath();
            ctx.moveTo(centerX, centerY);
            ctx.lineTo(markerX, markerY);
            ctx.strokeStyle = isDark ? '#f8fafc' : '#0f172a';
            ctx.lineWidth = 3;
            ctx.stroke();

            ctx.beginPath();
            ctx.arc(centerX, centerY, 5, 0, Math.PI * 2);
            ctx.fillStyle = isDark ? '#f8fafc' : '#0f172a';
            ctx.fill();

            ctx.beginPath();
            ctx.arc(markerX, markerY, 4, 0, Math.PI * 2);
            ctx.fillStyle = isDark ? '#f8fafc' : '#0f172a';
            ctx.fill();
        }

        function initializeGauges() {
            Object.keys(SENSOR_META).forEach((key) => {
                const meta = SENSOR_META[key];
                createGauge(meta.gaugeId, 0, meta.visualBaseMax, '#94a3b8', true);
            });
        }

        async function fetchSensorData() {
            try {
                const response = await fetch(LATEST_URL);

                if (!response.ok) {
                    throw new Error('Error al obtener datos');
                }

                const data = await response.json();

                currentRanges = data.ranges && Object.keys(data.ranges).length > 0
                    ? data.ranges
                    : DEFAULT_RANGES;

                resetSummary();

                updateSensor('tempAire', data.tempAire);
                updateSensor('humAire', data.humAire);
                updateSensor('tempAgua', data.tempAgua);
                updateSensor('ph', data.ph);
                updateSensor('nivelAgua', data.nivelAgua);
                updateSensor('orp', data.orp);

                updateSummary();
            } catch (error) {
                console.error('Error fetching sensor data:', error);
            }
        }

        async function fetchChartData() {
            try {
                const response = await fetch(CHART_URL);

                if (!response.ok) {
                    throw new Error('Error al obtener datos de gráficas');
                }

                const data = await response.json();

                if (data.ranges && Object.keys(data.ranges).length > 0) {
                    currentRanges = data.ranges;
                }

                if (data.empty) {
                    showChartsEmptyState();
                    return;
                }

                const serialized = JSON.stringify(data);

                if (!chartDataCache || chartDataCache !== serialized) {
                    chartDataCache = serialized;
                    hideChartsEmptyState();
                    updateCharts(data);
                }
            } catch (error) {
                console.error('Error fetching chart data:', error);
                showChartsEmptyState();
            }
        }

        function showChartsEmptyState() {
            const barCanvas = document.getElementById('barChart');
            const lineCanvas = document.getElementById('lineChart');
            const barEmpty = document.getElementById('barChartEmpty');
            const lineEmpty = document.getElementById('lineChartEmpty');

            if (barChartInstance) {
                barChartInstance.destroy();
                barChartInstance = null;
            }

            if (lineChartInstance) {
                lineChartInstance.destroy();
                lineChartInstance = null;
            }

            if (barCanvas) barCanvas.classList.add('hidden');
            if (lineCanvas) lineCanvas.classList.add('hidden');
            if (barEmpty) barEmpty.classList.remove('hidden');
            if (lineEmpty) lineEmpty.classList.remove('hidden');
        }

        function hideChartsEmptyState() {
            const barCanvas = document.getElementById('barChart');
            const lineCanvas = document.getElementById('lineChart');
            const barEmpty = document.getElementById('barChartEmpty');
            const lineEmpty = document.getElementById('lineChartEmpty');

            if (barCanvas) barCanvas.classList.remove('hidden');
            if (lineCanvas) lineCanvas.classList.remove('hidden');
            if (barEmpty) barEmpty.classList.add('hidden');
            if (lineEmpty) lineEmpty.classList.add('hidden');
        }

        function chartNumber(value) {
            const parsed = Number(value);
            return Number.isFinite(parsed) ? parsed : 0;
        }

        function updateCharts(chartData) {
            const isDark = document.documentElement.classList.contains('dark');

            const textColor = isDark ? '#cbd5e1' : '#64748b';
            const gridColor = isDark ? '#1f2937' : '#e2e8f0';
            const tooltipBg = isDark ? '#020617' : '#0f172a';

            const averages = chartData.averages || {};
            const datasets = chartData.datasets || {};

            const barValues = [
                chartNumber(averages.ph),
                chartNumber(averages.orp),
                chartNumber(averages.tempAgua),
                chartNumber(averages.tempAire),
                chartNumber(averages.humAire),
                chartNumber(averages.nivelAgua),
            ];

            if (!barChartInstance) {
                barChartInstance = new Chart(document.getElementById('barChart'), {
                    type: 'bar',
                    data: {
                        labels: ['pH', 'ORP', 'Temp. agua', 'Temp. aire', 'Hum. aire', 'Nivel agua'],
                        datasets: [{
                            label: 'Valor promedio',
                            data: barValues,
                            backgroundColor: [
                                '#6366f1',
                                '#d946ef',
                                '#f59e0b',
                                '#ef4444',
                                '#10b981',
                                '#06b6d4',
                            ],
                            borderRadius: 14,
                            borderSkipped: false,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: {
                            duration: 450,
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    color: textColor,
                                    font: { size: 11, weight: '600' },
                                },
                                grid: {
                                    color: gridColor,
                                    drawBorder: false,
                                },
                            },
                            x: {
                                ticks: {
                                    color: textColor,
                                    font: { size: 11, weight: '700' },
                                },
                                grid: {
                                    display: false,
                                },
                            },
                        },
                        plugins: {
                            legend: {
                                display: false,
                            },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: '#ffffff',
                                bodyColor: '#ffffff',
                                padding: 12,
                                cornerRadius: 12,
                            },
                        },
                    },
                });
            } else {
                barChartInstance.data.datasets[0].data = barValues;
                barChartInstance.update('none');
            }

            const lineData = {
                labels: chartData.labels || [],
                datasets: [
                    {
                        label: 'pH',
                        data: datasets.ph || [],
                        borderColor: '#6366f1',
                        backgroundColor: '#6366f1',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                    {
                        label: 'ORP',
                        data: datasets.orp || [],
                        borderColor: '#d946ef',
                        backgroundColor: '#d946ef',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                    {
                        label: 'Temp. agua',
                        data: datasets.tempAgua || [],
                        borderColor: '#f59e0b',
                        backgroundColor: '#f59e0b',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                    {
                        label: 'Temp. aire',
                        data: datasets.tempAire || [],
                        borderColor: '#ef4444',
                        backgroundColor: '#ef4444',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                    {
                        label: 'Hum. aire',
                        data: datasets.humAire || [],
                        borderColor: '#10b981',
                        backgroundColor: '#10b981',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                    {
                        label: 'Nivel agua',
                        data: datasets.nivelAgua || [],
                        borderColor: '#06b6d4',
                        backgroundColor: '#06b6d4',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.35,
                        fill: false,
                    },
                ],
            };

            if (!lineChartInstance) {
                lineChartInstance = new Chart(document.getElementById('lineChart'), {
                    type: 'line',
                    data: lineData,
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        animation: {
                            duration: 450,
                        },
                        scales: {
                            y: {
                                beginAtZero: false,
                                ticks: {
                                    color: textColor,
                                    font: { size: 11, weight: '600' },
                                },
                                grid: {
                                    color: gridColor,
                                    drawBorder: false,
                                },
                            },
                            x: {
                                ticks: {
                                    color: textColor,
                                    maxRotation: 0,
                                    autoSkip: true,
                                    font: { size: 11, weight: '600' },
                                },
                                grid: {
                                    color: gridColor,
                                    drawBorder: false,
                                },
                            },
                        },
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: {
                                    color: textColor,
                                    usePointStyle: true,
                                    boxWidth: 8,
                                    boxHeight: 8,
                                    padding: 16,
                                    font: {
                                        size: 11,
                                        weight: '700',
                                    },
                                },
                            },
                            tooltip: {
                                backgroundColor: tooltipBg,
                                titleColor: '#ffffff',
                                bodyColor: '#ffffff',
                                padding: 12,
                                cornerRadius: 12,
                            },
                        },
                    },
                });
            } else {
                lineChartInstance.data.labels = lineData.labels;
                lineChartInstance.data.datasets.forEach((dataset, index) => {
                    dataset.data = lineData.datasets[index].data;
                });
                lineChartInstance.update('none');
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            initializeGauges();

            fetchSensorData();
            fetchChartData();

            setInterval(fetchSensorData, 10000);
            setInterval(fetchChartData, 30000);

            const observer = new MutationObserver(() => {
                initializeGauges();
                fetchSensorData();

                if (barChartInstance) {
                    barChartInstance.destroy();
                    barChartInstance = null;
                }

                if (lineChartInstance) {
                    lineChartInstance.destroy();
                    lineChartInstance = null;
                }

                chartDataCache = null;
                fetchChartData();
            });

            observer.observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class'],
            });
        });
    </script>
    @endpush
</x-app-layout>
