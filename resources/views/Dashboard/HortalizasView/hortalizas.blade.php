<x-app-layout title="Hortalizas | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-emerald-600 dark:text-emerald-400">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Gestión de hortalizas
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

    <div class="min-h-screen bg-slate-50 px-4 py-6 text-slate-800 transition-colors duration-200 dark:bg-slate-950 dark:text-slate-200 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">

            {{-- Hero --}}
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="relative p-6 lg:p-8">
                    <div class="absolute inset-0 bg-gradient-to-br from-emerald-500/10 via-transparent to-cyan-500/10"></div>

                    <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                        <div class="max-w-3xl">
                            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span>
                                Configuración activa del cultivo
                            </div>

                            <h1 class="text-3xl font-black tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                                Gestión de cultivos hidropónicos
                            </h1>

                            <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                                Consulta los rangos óptimos configurados para cada hortaliza y selecciona el cultivo activo
                                que será usado por las vistas de resumen, comparación e historial del sistema.
                            </p>
                        </div>

                        <div class="grid gap-3 sm:min-w-[360px] sm:grid-cols-2">
                            <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-slate-400">
                                    Cultivos
                                </p>
                                <p class="mt-1 text-3xl font-black text-slate-900 dark:text-white">
                                    {{ count($hortalizas) }}
                                </p>
                            </div>

                            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-xs dark:border-emerald-500/30 dark:bg-emerald-500/10">
                                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-600 dark:text-emerald-300">
                                    Activo
                                </p>
                                <p class="mt-1 truncate text-2xl font-black text-emerald-700 dark:text-emerald-300">
                                    {{ $selectedCrop->nombre ?? 'Ninguno' }}
                                </p>
                            </div>

                            @if(auth()->user()->role === 'admin')
                                <button id="openModal"
                                    class="sm:col-span-2 inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-5 py-3 text-sm font-black text-white shadow-lg shadow-emerald-600/20 transition hover:-translate-y-0.5 hover:bg-emerald-500 hover:shadow-xl hover:shadow-emerald-600/25">
                                    <span>Cambiar cultivo activo</span>
                                    <span class="text-lg">→</span>
                                </button>
                            @else
                                <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-white/80 p-4 text-sm font-semibold text-slate-500 shadow-xs dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-400">
                                    Solo los administradores pueden cambiar el cultivo activo.
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

            {{-- Lista de hortalizas --}}
            <section class="space-y-4">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h3 class="text-xl font-black text-slate-900 dark:text-white">
                            Hortalizas disponibles
                        </h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            Abre cada tarjeta para visualizar los rangos óptimos configurados por sensor.
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5">
                    @foreach($hortalizas as $hortaliza)
                        @php
                            $nombre = strtolower($hortaliza->nombre);
                            $iconPath = asset('images/' . ($icons[$nombre] ?? 'lechuga.png'));
                        @endphp

                        <article class="overflow-hidden rounded-3xl border bg-white shadow-xs transition duration-200 hover:-translate-y-0.5 hover:shadow-md dark:bg-slate-900
                            {{ $hortaliza->seleccion
                                ? 'border-emerald-300 ring-1 ring-emerald-200 dark:border-emerald-500/40 dark:ring-emerald-500/20'
                                : 'border-slate-200 dark:border-slate-800' }}">

                            <div class="flex items-center justify-between gap-4 p-5 sm:p-6">
                                <div class="flex min-w-0 items-center gap-4">
                                    <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl
                                        {{ $hortaliza->seleccion
                                            ? 'bg-emerald-100 dark:bg-emerald-500/15'
                                            : 'bg-slate-100 dark:bg-slate-800' }}">
                                        <img src="{{ $iconPath }}"
                                             alt="{{ $hortaliza->nombre }}"
                                             class="h-9 w-9 object-contain">
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="truncate text-xl font-black text-slate-900 dark:text-white">
                                                {{ ucfirst($hortaliza->nombre) }}
                                            </h4>

                                            @if($hortaliza->seleccion)
                                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-xs font-black text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                                    Seleccionada
                                                </span>
                                            @endif
                                        </div>

                                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                            {{ $hortaliza->config_sensores->count() }} rangos de sensores configurados
                                        </p>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    onclick="toggleRangos(@js($hortaliza->value))"
                                    id="icono-{{ $hortaliza->value }}"
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-500 transition duration-300 hover:border-emerald-300 hover:text-emerald-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:hover:border-emerald-500/50 dark:hover:text-emerald-300"
                                    aria-label="Mostrar rangos de {{ $hortaliza->nombre }}">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                         fill="none"
                                         viewBox="0 0 24 24"
                                         stroke-width="2"
                                         stroke="currentColor"
                                         class="h-6 w-6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                            </div>

                            <div id="rangos-{{ $hortaliza->value }}" class="hidden border-t border-slate-200 bg-slate-50/70 p-5 dark:border-slate-800 dark:bg-slate-950/40 sm:p-6">
                                <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                                    <div>
                                        <h5 class="text-base font-black text-slate-900 dark:text-white">
                                            Rangos óptimos de {{ ucfirst($hortaliza->nombre) }}
                                        </h5>
                                        <p class="text-sm text-slate-500 dark:text-slate-400">
                                            Valores mínimos y máximos aceptados por cada sensor.
                                        </p>
                                    </div>
                                </div>

                                @if($hortaliza->config_sensores->isEmpty())
                                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-5 text-sm font-semibold text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                                        No hay configuraciones registradas para esta hortaliza.
                                    </div>
                                @else
                                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                        @foreach($hortaliza->config_sensores as $config)
                                            @php
                                                $nombreSensor = strtolower(trim($config->sensore->nombre));

                                                $unidad = $config->unit_symbol ?? '';
                                                if (!$unidad && str_contains($nombreSensor, 'temperatura')) $unidad = '°C';
                                                elseif (str_contains($nombreSensor, 'ph')) $unidad = 'pH';
                                                elseif (str_contains($nombreSensor, 'orp')) $unidad = 'mV';
                                                elseif (str_contains($nombreSensor, 'conductividad')) $unidad = 'µS/cm';
                                                elseif (str_contains($nombreSensor, 'nivel de agua')
                                                        || str_contains($nombreSensor, 'ultrasónico')
                                                        || str_contains($nombreSensor, 'ultrasonico')) $unidad = 'cm';
                                                elseif (str_contains($nombreSensor, 'humedad')) $unidad = '%';
                                                elseif (str_contains($nombreSensor, 'luminosidad')) $unidad = 'lux';
                                            @endphp

                                            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                                                <div class="flex items-start justify-between gap-3">
                                                    <div>
                                                        <p class="text-sm font-black text-slate-900 dark:text-white">
                                                            {{ $config->sensore->nombre }}
                                                        </p>
                                                        <p class="mt-1 text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">
                                                            Sensor configurado
                                                        </p>
                                                    </div>

                                                    @if($unidad)
                                                        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-black text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">
                                                            {{ $unidad }}
                                                        </span>
                                                    @endif
                                                </div>

                                                <div class="mt-4 grid grid-cols-2 gap-3">
                                                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-950">
                                                        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">
                                                            Mínimo
                                                        </p>
                                                        <p class="mt-1 text-lg font-black text-slate-900 dark:text-white">
                                                            {{ $config->valor_min_acept }} {{ $unidad }}
                                                        </p>
                                                    </div>

                                                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-950">
                                                        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">
                                                            Máximo
                                                        </p>
                                                        <p class="mt-1 text-lg font-black text-slate-900 dark:text-white">
                                                            {{ $config->valor_max_acept }} {{ $unidad }}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        </div>
    </div>

    @if(auth()->user()->role === 'admin')
        {{-- Modal cambio de cultivo --}}
        <div id="modal"
             class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-xs">

            <div class="w-full max-w-xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-200 p-5 dark:border-slate-800 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.25em] text-emerald-600 dark:text-emerald-400">
                                Cultivo activo
                            </p>
                            <h4 class="mt-1 text-2xl font-black text-slate-900 dark:text-white">
                                Selecciona una hortaliza
                            </h4>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                Cambiar de cultivo cerrará el ciclo activo e iniciará uno nuevo. Elegir el cultivo actual no crea otro ciclo.
                            </p>
                        </div>

                        <button id="closeModal"
                                type="button"
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 dark:hover:border-rose-500/50 dark:hover:text-rose-300">
                            ✕
                        </button>
                    </div>
                </div>

                <form method="POST" action="{{ route('hortalizas.cambiar') }}" class="max-h-[70vh] overflow-y-auto p-5 sm:p-6">
                    @csrf

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach($hortalizas as $hortaliza)
                            @php
                                $nombre = strtolower($hortaliza->nombre);
                                $iconPath = asset('images/' . ($icons[$nombre] ?? 'lechuga.png'));
                            @endphp

                            <button name="crop"
                                    value="{{ $hortaliza->value }}"
                                    class="group flex items-center gap-3 rounded-2xl border p-4 text-left transition duration-200 hover:-translate-y-0.5 hover:shadow-md
                                    {{ $hortaliza->seleccion
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20'
                                        : 'border-slate-200 bg-white text-slate-800 hover:border-emerald-300 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-200 dark:hover:border-emerald-500/50' }}">

                                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl
                                    {{ $hortaliza->seleccion
                                        ? 'bg-emerald-100 dark:bg-emerald-500/15'
                                        : 'bg-slate-100 dark:bg-slate-800' }}">
                                    <img src="{{ $iconPath }}"
                                         alt="{{ $hortaliza->nombre }}"
                                         class="h-8 w-8 object-contain">
                                </div>

                                <div class="min-w-0">
                                    <p class="font-black">
                                        {{ ucfirst($hortaliza->nombre) }}
                                    </p>

                                    <p class="mt-0.5 text-xs font-semibold opacity-70">
                                        {{ $hortaliza->seleccion ? 'Actualmente seleccionada' : 'Seleccionar cultivo' }}
                                    </p>
                                </div>
                            </button>
                        @endforeach
                    </div>
                </form>
            </div>
        </div>

        <script>
            const modal = document.getElementById('modal');
            const openModal = document.getElementById('openModal');
            const closeModal = document.getElementById('closeModal');

            openModal?.addEventListener('click', () => {
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
            });

            closeModal?.addEventListener('click', () => {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden');
            });

            window.addEventListener('click', e => {
                if (e.target === modal) {
                    modal.classList.add('hidden');
                    document.body.classList.remove('overflow-hidden');
                }
            });

            window.addEventListener('keydown', e => {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    modal.classList.add('hidden');
                    document.body.classList.remove('overflow-hidden');
                }
            });
        </script>
    @endif

    <script>
        function toggleRangos(id) {
            const div = document.getElementById(`rangos-${id}`);
            const icono = document.getElementById(`icono-${id}`);

            if (!div || !icono) return;

            div.classList.toggle('hidden');
            icono.classList.toggle('rotate-180');
        }
    </script>

    <script>
        let currentSelected = @js($selectedCrop->value ?? null);

        setInterval(async () => {
            try {
                const response = await fetch(@js(route('hortalizas.current')));
                const data = await response.json();

                const newSelected = data?.value ?? null;

                if (newSelected !== currentSelected) {
                    location.reload();
                }
            } catch (error) {
                console.error("Error consultando selección:", error);
            }
        }, 2000);
    </script>
</x-app-layout>
