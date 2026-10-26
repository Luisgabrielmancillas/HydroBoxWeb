<x-app-layout title="Historial | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-sky-600 dark:text-sky-400">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Historial de mediciones
                </h2>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    id="hb-open-export-modal"
                    class="inline-flex items-center justify-center gap-2 rounded-2xl bg-rose-600 px-4 py-2.5 text-sm font-black text-white shadow-lg shadow-rose-600/20 transition hover:-translate-y-0.5 hover:bg-rose-500 hover:shadow-xl hover:shadow-rose-600/25"
                >
                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none"
                         viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"
                              d="M9 12h6m-7 4h8M5 8h14M6 4h12a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z"/>
                    </svg>
                    Exportar PDF
                </button>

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
        </div>
    </x-slot>

    <div class="min-h-screen bg-slate-50 px-4 py-6 text-slate-800 dark:bg-slate-950 dark:text-slate-200 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">

            {{-- Hero --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="relative p-6 lg:p-8">
                    <div class="absolute inset-0 bg-gradient-to-br from-sky-500/10 via-transparent to-emerald-500/10"></div>

                    <div class="relative grid gap-6 lg:grid-cols-[1.25fr_0.75fr] lg:items-center">
                        <div>
                            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-sky-500"></span>
                                Análisis histórico activo
                            </div>

                            <h1 class="text-3xl font-black tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                                Consulta histórica de sensores
                            </h1>

                            <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                                Revisa el comportamiento de las mediciones registradas por el sistema hidropónico,
                                filtra por sensor y periodo, consulta la tabla histórica y genera reportes PDF para
                                análisis o respaldo.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            {{-- <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                    Vista
                                </p>
                                <p class="mt-1 text-2xl font-black text-sky-600 dark:text-sky-300">
                                    Historial
                                </p>
                            </div>

                            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-xs dark:border-emerald-500/30 dark:bg-emerald-500/10">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-300">
                                    Cultivo
                                </p>
                                <p class="mt-1 truncate text-2xl font-black text-emerald-700 dark:text-emerald-300">
                                    {{ $selectedCrop->nombre ?? 'Ninguno' }}
                                </p>
                            </div> --}}

                            <div class="col-span-2 rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <div class="flex items-center justify-between gap-4">
                                    <div>
                                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                            Actualización
                                        </p>
                                        <p class="mt-1 text-sm font-bold text-slate-700 dark:text-slate-200">
                                            Gráficas y tabla se refrescan automáticamente cada 10 segundos.
                                        </p>
                                    </div>

                                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                                        ↻
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Gráficas --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 p-5 dark:border-slate-800 sm:p-6">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-sky-600 dark:text-sky-400">
                                Gráficas
                            </p>
                            <h3 class="mt-1 text-xl font-black text-slate-900 dark:text-white">
                                Tendencia de mediciones
                            </h3>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Selecciona un sensor y un rango de tiempo para visualizar el comportamiento histórico.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                    Sensor
                                </span>
                                <select id="sensorSelect"
                                        class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs transition focus:border-sky-400 focus:ring-sky-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                    <option value="all" {{ $initialSensor==='all'?'selected':'' }}>Todos los sensores</option>
                                    <option value="humedad">Humedad</option>
                                    <option value="temp_ambiente">Temperatura ambiente</option>
                                    <option value="ph">pH</option>
                                    <option value="orp">ORP</option>
                                    <option value="temp_agua">Temperatura del agua</option>
                                    <option value="ultrasonico">Ultrasónico</option>
                                </select>
                            </label>

                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                    Rango de gráficas
                                </span>
                                <select id="rangeSelect"
                                        class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs transition focus:border-sky-400 focus:ring-sky-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                    <option value="all">Todos</option>
                                    <option value="week" {{ $initialRange==='week'?'selected':'' }}>Última semana</option>
                                    <option value="month">Último mes</option>
                                    <option value="semester">Último semestre</option>
                                    <option value="year">Último año</option>
                                </select>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <div id="chartsHost" class="grid grid-cols-1 gap-5">
                        @include('Dashboard.HistoryView.partials.graphs.placeholder')
                    </div>
                </div>
            </section>

            {{-- Registros --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 p-5 dark:border-slate-800 sm:p-6">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-slate-400">
                                Tabla histórica
                            </p>
                            <h3 class="mt-1 text-xl font-black text-slate-900 dark:text-white">
                                Registros de mediciones
                            </h3>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Consulta los valores registrados por fecha y filtra el periodo de la tabla.
                            </p>
                        </div>

                        <label class="block sm:min-w-[260px]">
                            <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                Rango de tabla
                            </span>
                            <select id="tableRangeSelect"
                                    class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs transition focus:border-sky-400 focus:ring-sky-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                <option value="week" {{ $tableRange==='week'?'selected':'' }}>Última semana</option>
                                <option value="month" {{ $tableRange==='month'?'selected':'' }}>Último mes</option>
                                <option value="semester" {{ $tableRange==='semester'?'selected':'' }}>Último semestre</option>
                                <option value="year" {{ $tableRange==='year'?'selected':'' }}>Último año</option>
                                <option value="all" {{ $tableRange==='all'?'selected':'' }}>Todos</option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <div class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                                <thead class="bg-slate-50 dark:bg-slate-950/60">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">N°</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Humedad</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Temp. amb.</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">pH</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">ORP</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Temp. agua</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Ultrasónico</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-black uppercase tracking-[0.14em] text-slate-500 dark:text-slate-400">Fecha</th>
                                    </tr>
                                </thead>

                                <tbody id="tableBody" class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900">
                                    @include('Dashboard.HistoryView.partials.tables.tbody', ['items' => $items])
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div id="tablePagination" class="mt-5">
                        @include('Dashboard.HistoryView.partials.tables.pagination', ['items' => $items])
                    </div>
                </div>
            </section>
        </div>
    </div>

    {{-- Modal Exportar PDF --}}
    <div id="hb-export-modal" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-slate-950/70 backdrop-blur-xs"></div>

        <div class="relative flex h-full w-full items-center justify-center p-4">
            <div class="w-full max-w-2xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 p-5 dark:border-slate-800 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-rose-600 dark:text-rose-400">
                                Reporte PDF
                            </p>
                            <h3 class="mt-1 text-2xl font-black text-slate-900 dark:text-white">
                                Exportar historial
                            </h3>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Selecciona los filtros que se usarán para generar el documento.
                            </p>
                        </div>

                        <button type="button"
                                id="hb-export-cancel"
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:hover:border-rose-500/50 dark:hover:text-rose-300">
                            ✕
                        </button>
                    </div>
                </div>

                <form id="hb-export-form"
                      method="POST"
                      action="{{ route('history.exportPdf') }}"
                      target="_blank"
                      class="max-h-[72vh] overflow-y-auto p-5 sm:p-6">
                    @csrf

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                Hortaliza
                            </span>
                            <select name="crop"
                                    id="hb-export-crop"
                                    class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-rose-400 focus:ring-rose-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                    required>
                                <option value="">Selecciona una opción</option>
                                <option value="all">Todas</option>
                                @foreach($allCrops as $crop)
                                    <option value="{{ $crop->value }}">
                                        {{ $crop->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                Sensor para gráficas
                            </span>
                            <select name="sensor"
                                    id="hb-export-sensor"
                                    class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-rose-400 focus:ring-rose-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                    required>
                                <option value="">Selecciona una opción</option>
                                <option value="all">Todos los sensores</option>
                                <option value="humedad">Humedad</option>
                                <option value="temp_agua">Temperatura del agua</option>
                                <option value="temp_ambiente">Temperatura del aire</option>
                                <option value="ph">pH</option>
                                <option value="orp">ORP</option>
                                <option value="ultrasonico">Ultrasónico</option>
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                Rango para gráficas
                            </span>
                            <select name="range"
                                    id="hb-export-range"
                                    class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-rose-400 focus:ring-rose-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                    required>
                                <option value="">Selecciona una opción</option>
                                <option value="week">Última semana</option>
                                <option value="month">Último mes</option>
                                <option value="semester">Último semestre</option>
                                <option value="year">Último año</option>
                                <option value="all" data-only-all-sensors="1">Todos</option>
                            </select>
                        </label>

                        <label class="block">
                            <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                                Rango para tabla
                            </span>
                            <select name="tableRange"
                                    id="hb-export-table-range"
                                    class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-rose-400 focus:ring-rose-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                    required>
                                <option value="">Selecciona una opción</option>
                                <option value="week">Última semana</option>
                                <option value="month">Último mes</option>
                                <option value="semester">Último semestre</option>
                                <option value="year">Último año</option>
                                <option value="all">Todos</option>
                            </select>
                        </label>
                    </div>

                    <p id="hb-export-error" class="mt-4 hidden rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"></p>

                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button"
                                id="hb-export-close-secondary"
                                class="inline-flex items-center justify-center rounded-2xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-black text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200 dark:hover:bg-slate-800">
                            Cancelar
                        </button>

                        <button type="submit"
                                id="hb-export-submit"
                                class="inline-flex items-center justify-center rounded-2xl bg-rose-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-rose-600/20 transition hover:bg-rose-500 disabled:cursor-not-allowed disabled:opacity-60">
                            Descargar PDF
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Chart.js --}}
    @push('chart-library')
        <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1"></script>
    @endpush

    @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            const openBtn      = document.getElementById('hb-open-export-modal');
            const modal        = document.getElementById('hb-export-modal');
            const cancelBtn    = document.getElementById('hb-export-cancel');
            const cancelBtnTwo = document.getElementById('hb-export-close-secondary');
            const form         = document.getElementById('hb-export-form');
            const cropSelect   = document.getElementById('hb-export-crop');
            const sensorSelect = document.getElementById('hb-export-sensor');
            const rangeSelect  = document.getElementById('hb-export-range');
            const tableRange   = document.getElementById('hb-export-table-range');
            const errorLabel   = document.getElementById('hb-export-error');

            function resetExportForm() {
                [cropSelect, sensorSelect, rangeSelect, tableRange].forEach(function(sel){
                    if (!sel) return;

                    const placeholder = sel.querySelector('option[value=""]');
                    if (placeholder) {
                        placeholder.disabled = false;
                        placeholder.selected = true;
                    }

                    sel.value = '';
                    sel.classList.remove('border-red-500', 'border-rose-500');
                });

                if (errorLabel) {
                    errorLabel.classList.add('hidden');
                    errorLabel.textContent = '';
                }
            }

            function toggleModal(show) {
                if (!modal) return;

                if (show) {
                    resetExportForm();
                    modal.classList.remove('hidden');
                    document.body.classList.add('overflow-hidden');
                } else {
                    modal.classList.add('hidden');
                    document.body.classList.remove('overflow-hidden');
                }
            }

            openBtn?.addEventListener('click', () => toggleModal(true));
            cancelBtn?.addEventListener('click', () => toggleModal(false));
            cancelBtnTwo?.addEventListener('click', () => toggleModal(false));

            modal?.addEventListener('click', function (e) {
                if (e.target === modal) {
                    toggleModal(false);
                }
            });

            window.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    toggleModal(false);
                }
            });

            function validateRangeRule() {
                if (!sensorSelect || !rangeSelect || !errorLabel) return true;

                const sensor = sensorSelect.value;
                const range  = rangeSelect.value;

                const allOption = rangeSelect.querySelector('option[value="all"]');

                if (allOption) {
                    if (sensor === 'all') {
                        allOption.disabled = false;
                    } else {
                        allOption.disabled = true;

                        if (range === 'all') {
                            rangeSelect.value = '';
                        }
                    }
                }

                if (sensor !== 'all' && range === 'all') {
                    errorLabel.textContent = 'El rango "Todos" solo está permitido cuando el sensor es "Todos los sensores".';
                    errorLabel.classList.remove('hidden');
                    return false;
                }

                errorLabel.classList.add('hidden');
                errorLabel.textContent = '';
                return true;
            }

            sensorSelect?.addEventListener('change', validateRangeRule);
            rangeSelect?.addEventListener('change', validateRangeRule);

            function lockPlaceholderOnChange(selectEl) {
                if (!selectEl) return;

                selectEl.addEventListener('change', function () {
                    const placeholder = selectEl.querySelector('option[value=""]');

                    if (placeholder && selectEl.value !== '') {
                        placeholder.disabled = true;
                    }

                    selectEl.classList.remove('border-red-500', 'border-rose-500');
                });
            }

            lockPlaceholderOnChange(cropSelect);
            lockPlaceholderOnChange(sensorSelect);
            lockPlaceholderOnChange(rangeSelect);
            lockPlaceholderOnChange(tableRange);

            form?.addEventListener('submit', function (e) {
                let ok = true;

                [cropSelect, sensorSelect, rangeSelect, tableRange].forEach(function (sel) {
                    if (sel && !sel.value) {
                        ok = false;
                        sel.classList.add('border-rose-500');
                    } else if (sel) {
                        sel.classList.remove('border-red-500', 'border-rose-500');
                    }
                });

                if (!validateRangeRule()) {
                    ok = false;
                }

                if (!ok) {
                    e.preventDefault();

                    if (errorLabel && errorLabel.classList.contains('hidden')) {
                        errorLabel.textContent = 'Completa todos los filtros para generar el PDF.';
                        errorLabel.classList.remove('hidden');
                    }

                    return;
                }

                toggleModal(false);
            });
        });
        </script>
    @endpush

    {{-- JS tabla --}}
    <script>
    (() => {
        const tableRangeSelect = document.getElementById('tableRangeSelect');
        const tbody = document.getElementById('tableBody');
        const pagWrap = document.getElementById('tablePagination');
        const urlTable = "{{ route('history.table') }}";

        let lastTableUrl = null;

        async function refreshTable(url = null) {
            if (!tableRangeSelect || !tbody || !pagWrap) return;

            const params = new URLSearchParams({ tableRange: tableRangeSelect.value });
            const target = url || `${urlTable}?${params.toString()}`;

            lastTableUrl = target;

            try {
                const res = await fetch(target, {
                    headers: {'X-Requested-With':'XMLHttpRequest'}
                });

                if (!res.ok) return;

                const json = await res.json();

                tbody.innerHTML = json.tbody;
                pagWrap.innerHTML = json.pagination;
            } catch (error) {
                console.error('Error actualizando tabla historial:', error);
            }
        }

        tableRangeSelect?.addEventListener('change', () => refreshTable());

        pagWrap?.addEventListener('click', (e) => {
            const a = e.target.closest('a[href]');
            if (!a) return;

            e.preventDefault();
            refreshTable(a.href);
        });

        const TABLE_REFRESH_MS = 10000;

        setInterval(() => {
            refreshTable(lastTableUrl);
        }, TABLE_REFRESH_MS);
    })();
    </script>

    {{-- JS gráficas --}}
    @include('Dashboard.HistoryView.partials.graphs.scripts', [
        'initialSensor' => $initialSensor,
        'initialRange'  => $initialRange,
    ])
</x-app-layout>
