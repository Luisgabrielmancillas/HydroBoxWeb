<x-app-layout title="Scada | HydroBox">
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-cyan-600 dark:text-cyan-400">
                    HydroBox
                </p>
                <h2 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    Interfaz SCADA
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

    {{-- Móvil --}}
    <div class="block md:hidden min-h-screen bg-slate-50 px-4 py-8 dark:bg-slate-950">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 text-center shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-cyan-100 text-3xl dark:bg-cyan-500/15">
                🖥️
            </div>

            <h3 class="text-xl font-black text-slate-900 dark:text-white">
                Interfaz SCADA disponible en escritorio
            </h3>

            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                Esta vista requiere una pantalla amplia para conservar la posición de sensores, actuadores,
                cámara y elementos del sistema hidropónico.
            </p>
        </div>
    </div>

    {{-- Desktop --}}
    <div class="hidden min-h-screen overflow-x-hidden bg-white py-6 dark:bg-slate-950 md:block">

        {{-- Card superior con ancho igual al resto de vistas --}}
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="relative p-6 lg:p-8">
                    <div class="absolute inset-0 bg-gradient-to-br from-cyan-500/10 via-transparent to-emerald-500/10"></div>

                    <div class="relative grid gap-6 lg:grid-cols-[1.2fr_0.8fr] lg:items-center">
                        <div>
                            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-cyan-200 bg-cyan-50 px-3 py-1 text-xs font-semibold text-cyan-700 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-cyan-500"></span>
                                Monitoreo activo
                            </div>

                            <h1 class="max-w-2xl text-3xl font-black tracking-tight text-slate-950 dark:text-white sm:text-4xl">
                                Supervisión y control SCADA
                            </h1>

                            <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600 dark:text-slate-300 sm:text-base">
                                Visualiza sensores en tiempo real, estado de actuadores, cámara del cultivo y controles de dosificación del sistema.
                            </p>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-2xl font-black text-cyan-600 dark:text-cyan-300">6</p>
                                <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Sensores</p>
                            </div>

                            <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-2xl font-black text-emerald-600 dark:text-emerald-300">{{ count($actuatorStates) }}</p>
                                <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Actuadores</p>
                            </div>

                            <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-center shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-2xl font-black {{ $canControlActuators ? 'text-emerald-600 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
                                    {{ $canControlActuators ? 'Admin' : 'Vista' }}
                                </p>
                                <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Control</p>
                            </div>

                            <div class="col-span-3 rounded-2xl border border-slate-200 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-slate-700 dark:bg-slate-900/80">
                                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-slate-400">
                                    Estado de la interfaz
                                </p>
                                <p class="mt-1 text-sm font-bold text-slate-700 dark:text-slate-200">
                                    Lectura de sensores cada 10s · Actuadores cada 5s ·
                                    {{ $legacyControlEnabled ? 'Control legacy habilitado' : 'Control mediante intents Core' }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mt-5 rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-600 dark:text-cyan-400">
                            Estado {{ $legacyControlEnabled ? 'legacy' : 'Core' }}
                        </p>
                        <h3 class="text-lg font-black text-slate-900 dark:text-white">Actuadores</h3>
                    </div>
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">
                        Deseado no equivale a reportado. Disponibilidad desconocida no se interpreta como encendido o apagado.
                    </p>
                </div>

                <div id="scadaControlFeedback"
                     role="status"
                     aria-live="polite"
                     class="mb-4 hidden rounded-2xl border border-cyan-200 bg-cyan-50 px-4 py-3 text-sm font-bold text-cyan-800 dark:border-cyan-800 dark:bg-cyan-950/40 dark:text-cyan-200">
                </div>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse($actuatorStates as $actuatorKey => $state)
                        @php
                            $desiredLabel = (int) $state['desired_state'] === 1 ? 'Encendido' : 'Apagado';
                            $reportedLabel = $state['reported_state'] === null
                                ? 'Sin dato'
                                : ((int) $state['reported_state'] === 1 ? 'Encendido' : 'Apagado');
                            $availabilityLabels = [
                                'online' => 'En línea',
                                'offline' => 'Fuera de línea',
                                'stale' => 'Desactualizado',
                                'unknown' => 'Desconocida',
                                'legacy' => 'Legacy',
                            ];
                            $availabilityLabel = $availabilityLabels[$state['availability_key']] ?? $state['availability_key'];
                        @endphp
                        <article data-actuator-summary="{{ $actuatorKey }}"
                                 class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-950/50">
                            <p class="text-sm font-black text-slate-900 dark:text-white">{{ $state['name'] }}</p>
                            <p class="mt-1 font-mono text-[11px] text-slate-400">{{ $actuatorKey }}</p>
                            <dl class="mt-3 grid grid-cols-3 gap-2 text-xs">
                                <div><dt class="font-bold text-slate-400">Deseado</dt><dd data-state-field="desired" class="mt-1 font-black text-slate-700 dark:text-slate-200">{{ $desiredLabel }}</dd></div>
                                <div><dt class="font-bold text-slate-400">Reportado</dt><dd data-state-field="reported" class="mt-1 font-black text-slate-700 dark:text-slate-200">{{ $reportedLabel }}</dd></div>
                                <div><dt class="font-bold text-slate-400">Disponibilidad</dt><dd data-state-field="availability" class="mt-1 font-black text-slate-700 dark:text-slate-200">{{ $availabilityLabel }}</dd></div>
                            </dl>
                        </article>
                    @empty
                        <p class="col-span-full rounded-2xl border border-dashed border-slate-300 px-4 py-6 text-center text-sm font-semibold text-slate-500 dark:border-slate-700 dark:text-slate-400">
                            No hay actuadores habilitados en el catálogo Core.
                        </p>
                    @endforelse
                </div>
            </section>
        </div>

        {{-- Escenario SCADA libre, sin card, sin fondo extra y sin scroll horizontal --}}
        <div class="scada-stage">
            <div class="bg-container">

                {{-- Efecto de luz --}}
                <img id="lighting"
                     src="{{ asset('images/Iluminacion1.png') }}"
                     alt="Efecto de luz"
                     class="absolute lighting-image hidden transition-opacity duration-500">

                {{-- LÁMPARA --}}
                <div id="lampControlGroup"
                     data-actuator-id="5"
                     data-actuator-key="light"
                     class="absolute lamp-container left-[63%] -translate-x-1/2 z-20 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">

                    <button id="lampToggle"
                            class="border-none bg-transparent p-0 transition duration-300 hover:scale-105 focus:outline-hidden">
                        <img id="lampImage"
                             src="{{ asset('images/lampara.png') }}"
                             alt="Lámpara"
                             class="w-96 h-auto drop-shadow-xl">
                    </button>

                    <span id="lampStatus"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="lampDot" class="scada-dot bg-gray-500"></div>
                        <span id="lampText">Lámpara: Off</span>
                    </span>
                </div>

                {{-- VENTILADOR --}}
                <div id="fanToggle"
                     data-actuator-id="6"
                     data-actuator-key="fan"
                     class="absolute top-[55px] left-[37%] z-30 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">
                    <img id="fanImage"
                         src="{{ asset('images/fan_off.png') }}"
                         alt="Ventilador"
                         class="w-24 h-auto drop-shadow-lg transition duration-300 hover:scale-105">

                    <span id="fanStatus"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="fanDot" class="scada-dot bg-gray-500"></div>
                        <span id="fanText">FAN: Off</span>
                    </span>
                </div>

                {{-- CÁMARA --}}
                <div id="cameraToggle" class="absolute top-[200px] left-[80%] z-30 flex flex-col items-center">
                    <div class="scada-camera-shell">
                        <div class="scada-camera-header">
                            <span>Cámara del cultivo</span>
                            <span id="cameraLiveBadge" class="scada-camera-live hidden">LIVE</span>
                        </div>

                        <div id="cameraFrame" class="camera-frame">
                            <video
                                id="cameraStream"
                                aria-label="Cámara HydroBox"
                                autoplay
                                muted
                                playsinline
                                hidden
                            ></video>
                            <div id="cameraEmptyState" class="camera-empty-state">
                                <span id="cameraEmptyText">{{ $canViewCamera ? 'Cámara lista para conectar' : 'Cámara no disponible' }}</span>
                                @if ($canViewCamera)
                                    <button id="cameraConnect" type="button" class="camera-connect-button">Conectar</button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <span id="cameraStatus"
                          class="scada-status mt-2 bg-gray-50 border-gray-300 text-slate-800">
                        <div id="cameraDot" class="scada-dot bg-gray-500"></div>
                        <span id="cameraText">Cámara: Off</span>
                    </span>
                </div>

                {{-- SENSORES --}}
                <div id="scada-sensors">
                    @include('Dashboard.ScadaView._sensors-block', ['scadaSnapshot' => $scadaSnapshot])
                </div>

                {{-- BD1 --}}
                <div id="bd1Toggle"
                     data-actuator-id="2"
                     data-actuator-key="flora_micro_pump"
                     data-nutrient-key="flora_micro"
                     class="absolute top-[45%] left-[20.7%] z-30 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">
                    <img id="bd1Image"
                         src="{{ asset('images/bomba_dosificadora.png') }}"
                         alt="Bomba dosificadora 1"
                         class="w-10 h-auto drop-shadow-lg transition duration-300 hover:scale-110">

                    <span id="bd1Status"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="bd1Dot" class="scada-dot bg-gray-500"></div>
                        <span id="bd1Text">BD1: Off</span>
                    </span>
                </div>

                {{-- BD2 --}}
                <div id="bd2Toggle"
                     data-actuator-id="3"
                     data-actuator-key="flora_bloom_pump"
                     data-nutrient-key="flora_bloom"
                     class="absolute top-[37%] left-[25.8%] z-30 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">
                    <img id="bd2Image"
                         src="{{ asset('images/bomba_dosificadora.png') }}"
                         alt="Bomba dosificadora 2"
                         class="w-10 h-auto drop-shadow-lg transition duration-300 hover:scale-110">

                    <span id="bd2Status"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="bd2Dot" class="scada-dot bg-gray-500"></div>
                        <span id="bd2Text">BD2: Off</span>
                    </span>
                </div>

                {{-- BD3 --}}
                <div id="bd3Toggle"
                     data-actuator-id="1"
                     data-actuator-key="flora_grow_pump"
                     data-nutrient-key="flora_grow"
                     class="absolute top-[30%] left-[31.6%] z-30 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">
                    <img id="bd3Image"
                         src="{{ asset('images/bomba_dosificadora.png') }}"
                         alt="Bomba dosificadora 3"
                         class="w-10 h-auto drop-shadow-lg transition duration-300 hover:scale-110">

                    <span id="bd3Status"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="bd3Dot" class="scada-dot bg-gray-500"></div>
                        <span id="bd3Text">BD3: Off</span>
                    </span>
                </div>

                {{-- BOMBA DE AGUA --}}
                <div id="baToggle"
                     data-actuator-id="4"
                     data-actuator-key="water_pump"
                     class="absolute top-[83.5%] left-[47.8%] z-30 flex flex-col items-center
                            {{ $canControlActuators ? 'cursor-pointer' : 'cursor-default pointer-events-none' }}">
                    <img id="baImage"
                         src="{{ asset('images/bomba_agua.png') }}"
                         alt="Bomba de agua"
                         class="w-20 h-auto drop-shadow-lg transition duration-300 hover:scale-105">

                    <span id="baStatus"
                          class="scada-status bg-gray-50 border-gray-300 text-slate-800">
                        <div id="baDot" class="scada-dot bg-gray-500"></div>
                        <span id="baText">BA: Off</span>
                    </span>
                </div>

                {{-- TERMINOLOGÍA --}}
                <div class="absolute bottom-8 right-16 z-20">
                    <img id="terminologiaImage"
                         src="{{ asset('images/terminologia.jpeg') }}"
                         alt="Terminología"
                         class="w-96 h-auto border border-black shadow-xs">
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL DOSIFICACIÓN --}}
    <div id="doseModalOverlay"
         class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-4 backdrop-blur-xs">
        <div class="w-full max-w-xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">

            <div class="border-b border-slate-200 p-6 dark:border-slate-800">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-cyan-600 dark:text-cyan-400">
                            Dosificación
                        </p>
                        <h3 class="mt-1 text-2xl font-black text-slate-900 dark:text-white">
                            Dosificar — <span id="doseDeviceName">Peristáltica</span>
                        </h3>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Selecciona dosificación automática o manual para la bomba peristáltica.
                        </p>
                    </div>

                    <button type="button"
                            class="dose-cancel-btn flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300">
                        ✕
                    </button>
                </div>
            </div>

            <div class="p-6">
                <div class="mb-5 grid grid-cols-2 rounded-2xl bg-slate-100 p-1 dark:bg-slate-800">
                    <button id="doseTabAuto"
                            type="button"
                            class="rounded-xl px-4 py-2 text-sm font-black transition">
                        Automática
                    </button>

                    <button id="doseTabManual"
                            type="button"
                            class="rounded-xl px-4 py-2 text-sm font-black transition">
                        Manual
                    </button>
                </div>

                <div id="doseAutoSection" class="space-y-4">
                    <div class="rounded-2xl border border-cyan-200 bg-cyan-50 p-4 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-cyan-700 dark:text-cyan-300">
                            Programa automático
                        </p>
                        <p id="doseAutoInfo" class="mt-2 text-sm font-semibold leading-6 text-slate-700 dark:text-slate-200">
                            Próxima dosis programada para lunes a las 10:00 a.m.
                        </p>
                    </div>

                    <div class="flex justify-end pt-2">
                        <button type="button"
                                class="dose-cancel-btn rounded-2xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-black text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">
                            Cancelar
                        </button>
                    </div>
                </div>

                <div id="doseManualSection" class="hidden space-y-4">
                    <label class="block">
                        <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                            Mililitros
                        </span>

                        <input
                            id="doseMlInput"
                            type="number"
                            min="0"
                            max="10"
                            class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-cyan-400 focus:ring-cyan-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                    </label>

                    <p id="doseMlError"
                       class="hidden rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                    </p>

                    <p class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-semibold leading-5 text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-400">
                        Mientras se dosifica, esta ventana permanecerá bloqueada hasta terminar.
                    </p>

                    <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                        <button type="button"
                                class="dose-cancel-btn rounded-2xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-black text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">
                            Cancelar
                        </button>

                        <button id="doseManualStart"
                                type="button"
                                class="rounded-2xl bg-cyan-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-cyan-600/20 transition hover:bg-cyan-500 disabled:cursor-not-allowed disabled:opacity-60">
                            Dosificar ahora
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            const toggleUrl          = @json(route('scada.toggle'));
            const actuatorStates     = @json($actuatorStates ?? []);
            const statesUrl          = @json(route('scada.states'));
            const scadaBlockUrl      = @json(route('scada.block'));
            const manualDoseStartUrl = @json(route('scada.dose.manual.start'));
            const manualDoseStopUrl  = @json(route('scada.dose.manual.stop'));
            const csrfTokenMeta      = document.querySelector('meta[name="csrf-token"]');
            const csrfToken          = csrfTokenMeta ? csrfTokenMeta.getAttribute('content') : '';
            const canControlActuators = @json($canControlActuators ?? false);
            const controlMode        = @json($controlMode ?? 'core');
            const controlFeedback    = document.getElementById('scadaControlFeedback');

            const lampToggle       = document.getElementById('lampToggle');
            const lampControlGroup = document.getElementById('lampControlGroup');
            const lampStatus       = document.getElementById('lampStatus');
            const lampDot          = document.getElementById('lampDot');
            const lampText         = document.getElementById('lampText');
            const lightingImage    = document.getElementById('lighting');
            let   isLampOn         = false;
            const lampActuatorId   = lampControlGroup ? lampControlGroup.dataset.actuatorId : null;
            const lampActuatorKey  = lampControlGroup ? lampControlGroup.dataset.actuatorKey : null;

            const bd1Toggle = document.getElementById('bd1Toggle');
            const bd1Image  = document.getElementById('bd1Image');
            const bd1Dot    = document.getElementById('bd1Dot');
            const bd1Text   = document.getElementById('bd1Text');
            let   isBD1On   = { value: false };

            const bd2Toggle = document.getElementById('bd2Toggle');
            const bd2Image  = document.getElementById('bd2Image');
            const bd2Dot    = document.getElementById('bd2Dot');
            const bd2Text   = document.getElementById('bd2Text');
            let   isBD2On   = { value: false };

            const bd3Toggle = document.getElementById('bd3Toggle');
            const bd3Image  = document.getElementById('bd3Image');
            const bd3Dot    = document.getElementById('bd3Dot');
            const bd3Text   = document.getElementById('bd3Text');
            let   isBD3On   = { value: false };

            const baToggle = document.getElementById('baToggle');
            const baImage  = document.getElementById('baImage');
            const baDot    = document.getElementById('baDot');
            const baText   = document.getElementById('baText');
            let   isBAOn   = { value: false };

            const fanToggle = document.getElementById('fanToggle');
            const fanImage  = document.getElementById('fanImage');
            const fanDot    = document.getElementById('fanDot');
            const fanText   = document.getElementById('fanText');
            let   isFanOn   = { value: false };

            const statusClassesOff = ['bg-gray-50', 'border-gray-300'];
            const dotClassesOff    = ['bg-gray-500'];
            const statusClassesOn  = ['bg-green-100', 'border-green-300'];
            const dotClassesOn     = ['bg-green-700'];

            const cameraStream = document.getElementById('cameraStream');
            const cameraFrame  = document.getElementById('cameraFrame');
            const cameraStatus = document.getElementById('cameraStatus');
            const cameraDot    = document.getElementById('cameraDot');
            const cameraText   = document.getElementById('cameraText');
            const cameraLiveBadge = document.getElementById('cameraLiveBadge');
            const cameraEmptyState = document.getElementById('cameraEmptyState');
            const cameraEmptyText = document.getElementById('cameraEmptyText');
            const cameraConnect = document.getElementById('cameraConnect');
            let   cameraIsOn   = false;
            let   cameraPeer   = null;
            let   cameraSessionUuid = null;
            let   cameraWhepResourceUrl = null;
            let   cameraPlaybackToken = null;
            let   cameraGeneration = 0;
            let   cameraExpiryTimer = null;
            const cameraRelayOrigin = @json($cameraRelayOrigin);

            async function closeCameraApi(sessionUuid) {
                if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(sessionUuid || '')) return;
                await fetch(`/scada/camera-sessions/${encodeURIComponent(sessionUuid)}`, {
                    method: 'DELETE', redirect: 'error', cache: 'no-store',
                    headers: { 'X-CSRF-TOKEN': csrfTokenMeta?.content || '' }, keepalive: true,
                }).catch(() => {});
            }

            function setCameraState(isOn) {
                cameraIsOn = isOn;

                if (!cameraStatus || !cameraDot || !cameraText) return;

                if (isOn) {
                    cameraText.textContent = 'Cámara: On';
                    cameraStatus.classList.remove(...statusClassesOff);
                    cameraStatus.classList.add(...statusClassesOn);
                    cameraDot.classList.remove(...dotClassesOff);
                    cameraDot.classList.add(...dotClassesOn);

                    if (cameraFrame) {
                        cameraFrame.classList.add('camera-online', 'cursor-pointer');
                    }
                    cameraLiveBadge?.classList.remove('hidden');
                } else {
                    cameraText.textContent = 'Cámara: Off';
                    cameraStatus.classList.remove(...statusClassesOn);
                    cameraStatus.classList.add(...statusClassesOff);
                    cameraDot.classList.remove(...dotClassesOn);
                    cameraDot.classList.add(...dotClassesOff);

                    if (cameraFrame) {
                        cameraFrame.classList.remove('camera-online', 'cursor-pointer');
                    }
                    cameraLiveBadge?.classList.add('hidden');
                }
            }

            setCameraState(false);

            async function waitForIceGathering(peer) {
                if (peer.iceGatheringState === 'complete') return;
                await new Promise((resolve) => {
                    const done = () => {
                        window.clearTimeout(timeout);
                        peer.removeEventListener('icegatheringstatechange', changed);
                        resolve();
                    };
                    const timeout = window.setTimeout(done, 5000);
                    const changed = () => {
                        if (peer.iceGatheringState !== 'complete') return;
                        done();
                    };
                    peer.addEventListener('icegatheringstatechange', changed);
                });
            }

            async function closeCameraSession() {
                cameraGeneration++;
                window.clearTimeout(cameraExpiryTimer);
                cameraExpiryTimer = null;
                const sessionUuid = cameraSessionUuid;
                const whepResourceUrl = cameraWhepResourceUrl;
                const playbackToken = cameraPlaybackToken;
                cameraSessionUuid = null;
                cameraWhepResourceUrl = null;
                cameraPlaybackToken = null;
                cameraPeer?.close();
                cameraPeer = null;
                if (cameraStream) {
                    cameraStream.srcObject = null;
                    cameraStream.onplaying = null;
                    cameraStream.hidden = true;
                }
                setCameraState(false);
                if (whepResourceUrl && playbackToken) {
                    await window.HydroBoxCameraMedia.mediaFetch(whepResourceUrl, playbackToken, cameraRelayOrigin, {
                        method: 'DELETE',
                        keepalive: true,
                    }).catch(() => {});
                }
                if (sessionUuid) {
                    await closeCameraApi(sessionUuid);
                }
            }

            async function connectCamera() {
                if (!cameraConnect || !cameraStream || cameraPeer) return;
                cameraConnect.disabled = true;
                const generation = ++cameraGeneration;
                cameraEmptyText.textContent = 'Autorizando sesión…';
                try {
                    const boundary = window.HydroBoxCameraMedia;
                    if (!boundary || !cameraRelayOrigin) throw new Error('camera_boundary_unavailable');
                    const sessionResponse = await fetch('/scada/camera-sessions', {
                        method: 'POST',
                        redirect: 'error', cache: 'no-store',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfTokenMeta?.content || '',
                            'Idempotency-Key': crypto.randomUUID(),
                        },
                    });
                    if (sessionResponse.status !== 201) throw new Error('camera_session_rejected');
                    const session = (await sessionResponse.json()).data;
                    if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(session?.session_uuid || '')) throw new Error('camera_session_invalid');
                    if (generation !== cameraGeneration) {
                        await closeCameraApi(session.session_uuid);
                        return;
                    }
                    cameraSessionUuid = session.session_uuid;
                    const playbackUrl = boundary.mediaUrl(session.playback_url, cameraRelayOrigin);
                    const expiresAt = Date.parse(session.expires_at);
                    if (session.transport !== 'webrtc-whep' || session.status !== 'requested'
                        || !Number.isFinite(expiresAt) || expiresAt <= Date.now()) throw new Error('camera_session_invalid');
                    cameraPlaybackToken = session.access_token;
                    cameraExpiryTimer = window.setTimeout(() => {
                        void closeCameraSession();
                        cameraEmptyState.hidden = false;
                        cameraEmptyText.textContent = 'Sesión de cámara expirada';
                        cameraConnect.disabled = false;
                    }, Math.min(expiresAt - Date.now(), 2147483647));
                    const peer = new RTCPeerConnection();
                    cameraPeer = peer;
                    peer.addTransceiver('video', { direction: 'recvonly' });
                    peer.addEventListener('track', (event) => {
                        if (generation !== cameraGeneration) return;
                        cameraStream.srcObject = event.streams[0] || new MediaStream([event.track]);
                        cameraStream.hidden = false;
                    });
                    cameraStream.onplaying = () => {
                        if (generation !== cameraGeneration || !cameraStream.srcObject) return;
                        cameraEmptyState.hidden = true;
                        setCameraState(true);
                    };
                    peer.addEventListener('connectionstatechange', () => {
                        if (generation !== cameraGeneration) return;
                        if (['failed', 'closed', 'disconnected'].includes(peer.connectionState)) {
                            void closeCameraSession();
                            cameraEmptyState.hidden = false;
                            cameraEmptyText.textContent = 'Cámara desconectada';
                            cameraConnect.disabled = false;
                        }
                    });
                    await peer.setLocalDescription(await peer.createOffer());
                    await waitForIceGathering(peer);
                    if (generation !== cameraGeneration) return;
                    const whep = await boundary.mediaFetch(playbackUrl, session.access_token, cameraRelayOrigin, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/sdp',
                        },
                        body: peer.localDescription.sdp,
                        cache: 'no-store',
                    });
                    if (whep.status !== 201) throw new Error('camera_media_rejected');
                    const resourceLocation = whep.headers.get('Location');
                    const resource = boundary.mediaUrl(resourceLocation, cameraRelayOrigin, playbackUrl);
                    if (generation !== cameraGeneration) {
                        await boundary.mediaFetch(resource, session.access_token, cameraRelayOrigin,
                            { method: 'DELETE', keepalive: true }).catch(() => {});
                        return;
                    }
                    cameraWhepResourceUrl = resource;
                    const sdp = await boundary.readSdp(whep);
                    if (generation !== cameraGeneration) return;
                    await peer.setRemoteDescription({ type: 'answer', sdp });
                    if (generation !== cameraGeneration) return;
                    cameraEmptyText.textContent = 'Conectando vídeo…';
                } catch (_) {
                    if (generation !== cameraGeneration) return;
                    await closeCameraSession();
                    cameraEmptyState.hidden = false;
                    cameraEmptyText.textContent = 'No fue posible conectar la cámara';
                    cameraConnect.disabled = false;
                }
            }

            cameraConnect?.addEventListener('click', connectCamera);
            window.addEventListener('pagehide', () => { void closeCameraSession(); });

            function paintActuator(toggleEl, imageEl, dotEl, textEl, label, reportedState, imageSrcOn = null, imageSrcOff = null, applyShake = true) {
                if (!toggleEl) return;

                const statusSpan = toggleEl.querySelector('span');
                const isKnown = reportedState === 0 || reportedState === 1 || typeof reportedState === 'boolean';
                const isOn = reportedState === 1 || reportedState === true;

                if (textEl) {
                    textEl.textContent = `${label}: ${isKnown ? (isOn ? 'On' : 'Off') : 'Sin dato'}`;
                }

                if (applyShake && imageEl) {
                    if (isOn) imageEl.classList.add('animate-shake');
                    else      imageEl.classList.remove('animate-shake');
                }

                if (imageEl && imageSrcOn && imageSrcOff) {
                    imageEl.src = isOn ? imageSrcOn : imageSrcOff;
                }

                if (statusSpan && dotEl) {
                    if (isKnown && isOn) {
                        statusSpan.classList.remove(...statusClassesOff);
                        statusSpan.classList.add(...statusClassesOn);
                        dotEl.classList.remove(...dotClassesOff);
                        dotEl.classList.add(...dotClassesOn);
                    } else {
                        statusSpan.classList.remove(...statusClassesOn);
                        statusSpan.classList.add(...statusClassesOff);
                        dotEl.classList.remove(...dotClassesOn);
                        dotEl.classList.add(...dotClassesOff);
                    }
                }
            }

            function createUuid() {
                if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                    return window.crypto.randomUUID();
                }

                const bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);
                bytes[6] = (bytes[6] & 0x0f) | 0x40;
                bytes[8] = (bytes[8] & 0x3f) | 0x80;
                const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0'));

                return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10).join('')}`;
            }

            function showControlFeedback(message, isError = false) {
                if (!controlFeedback) return;

                controlFeedback.textContent = message;
                controlFeedback.classList.remove(
                    'hidden',
                    'border-cyan-200', 'bg-cyan-50', 'text-cyan-800',
                    'dark:border-cyan-800', 'dark:bg-cyan-950/40', 'dark:text-cyan-200',
                    'border-rose-200', 'bg-rose-50', 'text-rose-800',
                    'dark:border-rose-800', 'dark:bg-rose-950/40', 'dark:text-rose-200'
                );
                controlFeedback.classList.add(...(isError
                    ? ['border-rose-200', 'bg-rose-50', 'text-rose-800', 'dark:border-rose-800', 'dark:bg-rose-950/40', 'dark:text-rose-200']
                    : ['border-cyan-200', 'bg-cyan-50', 'text-cyan-800', 'dark:border-cyan-800', 'dark:bg-cyan-950/40', 'dark:text-cyan-200']
                ));
            }

            async function sendActuatorToggleToServer(actuatorId, actuatorKey, isOn) {
                if (!canControlActuators) return false;
                if (!toggleUrl || !actuatorKey) return false;

                try {
                    const payload = controlMode === 'core'
                        ? {
                            command_uuid: createUuid(),
                            actuator_key: actuatorKey,
                            on: !!isOn,
                        }
                        : {
                            id_actuador: parseInt(actuatorId, 10),
                            on: !!isOn,
                        };
                    const response = await fetch(toggleUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify(payload),
                    });
                    const result = await response.json().catch(() => ({}));
                    if (!response.ok || !result.ok) {
                        showControlFeedback(result.message || 'No fue posible registrar el comando.', true);
                        await refreshActuatorStates();
                        return false;
                    }

                    showControlFeedback(
                        result.message || (controlMode === 'core'
                            ? 'Comando registrado como pendiente; todavía no existe ACK físico.'
                            : 'Comando enviado mediante el control legacy.'),
                    );
                    await refreshActuatorStates();
                    return true;
                } catch (e) {
                    console.error('Error enviando toggle actuador:', e);
                    showControlFeedback('No fue posible registrar el comando.', true);
                    await refreshActuatorStates();
                    return false;
                }
            }

            function setupActuatorToggle(
                toggleEl,
                imageEl,
                dotEl,
                textEl,
                label,
                isActuatorOnRef,
                imageSrcOn = null,
                imageSrcOff = null,
                applyShake = true
            ) {
                if (!toggleEl) return;

                const actuatorId = toggleEl.dataset.actuatorId;
                const actuatorKey = toggleEl.dataset.actuatorKey;

                const initial = actuatorKey && actuatorKey in actuatorStates
                    ? actuatorStates[actuatorKey].reported_state
                    : null;
                const initialDesired = actuatorKey && actuatorKey in actuatorStates
                    ? actuatorStates[actuatorKey].desired_state
                    : null;

                isActuatorOnRef.value = (controlMode === 'core' ? initialDesired : initial) === 1;
                paintActuator(toggleEl, imageEl, dotEl, textEl, label, initial, imageSrcOn, imageSrcOff, applyShake);

                if (!canControlActuators) {
                    return;
                }

                toggleEl.addEventListener('click', function() {
                    isActuatorOnRef.value = !isActuatorOnRef.value;
                    const isOn = isActuatorOnRef.value;

                    if (controlMode === 'legacy') {
                        paintActuator(toggleEl, imageEl, dotEl, textEl, label, isOn, imageSrcOn, imageSrcOff, applyShake);
                    }

                    if (actuatorKey) {
                        sendActuatorToggleToServer(actuatorId, actuatorKey, isOn);
                    }
                });
            }

            const doseOverlay       = document.getElementById('doseModalOverlay');
            const doseDeviceNameEl  = document.getElementById('doseDeviceName');
            const doseTabAuto       = document.getElementById('doseTabAuto');
            const doseTabManual     = document.getElementById('doseTabManual');
            const doseAutoSection   = document.getElementById('doseAutoSection');
            const doseManualSection = document.getElementById('doseManualSection');
            const doseAutoInfo      = document.getElementById('doseAutoInfo');
            const doseMlInput       = document.getElementById('doseMlInput');
            const doseMlError       = document.getElementById('doseMlError');
            const doseManualStart   = document.getElementById('doseManualStart');
            const doseAutoStart     = document.getElementById('doseAutoStart');
            const doseCancelButtons = document.querySelectorAll('.dose-cancel-btn');

            let currentDoseActuatorId = null;
            let currentDoseNutrientKey = null;
            let doseBusy = false;
            let doseTimer = null;
            let doseErrorTimeout = null;

            function computeNextMondayText() {
                const now = new Date();
                const day = now.getDay();
                const targetHour = 10;
                const targetMinute = 0;

                let target = new Date(now);
                let labelToday = false;

                if (day === 1) {
                    const beforeTarget =
                        now.getHours() < targetHour ||
                        (now.getHours() === targetHour && now.getMinutes() < targetMinute);
                    if (beforeTarget) {
                        labelToday = true;
                    }
                }

                if (!labelToday) {
                    let diff = (1 - day + 7) % 7;
                    if (diff === 0) {
                        diff = 7;
                    }
                    target.setDate(now.getDate() + diff);
                }

                const dateStr = target.toLocaleDateString('es-MX', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                });

                if (labelToday) {
                    return 'Próxima dosis programada para hoy a las 10:00 a.m.';
                }

                return `Próxima dosis programada para ${dateStr} a las 10:00 a.m.`;
            }

            function selectDoseTab(mode) {
                const isAuto = (mode === 'auto');
                if (!doseTabAuto || !doseTabManual || !doseAutoSection || !doseManualSection) return;

                doseTabAuto.classList.toggle('bg-slate-700', isAuto);
                doseTabAuto.classList.toggle('text-slate-50', isAuto);
                doseTabAuto.classList.toggle('text-slate-300', !isAuto);

                doseTabManual.classList.toggle('bg-slate-700', !isAuto);
                doseTabManual.classList.toggle('text-slate-50', !isAuto);
                doseTabManual.classList.toggle('text-slate-300', isAuto);

                doseAutoSection.classList.toggle('hidden', !isAuto);
                doseManualSection.classList.toggle('hidden', isAuto);
            }

            function clearDoseMlError() {
                if (!doseMlInput || !doseMlError) return;

                doseMlInput.classList.remove(
                    'border-red-500',
                    'bg-red-50',
                    'dark:border-red-500',
                    'dark:bg-red-950/30'
                );
                doseMlError.classList.add('hidden');
                doseMlError.textContent = '';

                if (doseErrorTimeout) {
                    clearTimeout(doseErrorTimeout);
                    doseErrorTimeout = null;
                }
            }

            function showDoseMlError(message) {
                if (!doseMlInput || !doseMlError) return;

                clearDoseMlError();

                doseMlInput.classList.add(
                    'border-red-500',
                    'bg-red-50',
                    'dark:border-red-500',
                    'dark:bg-red-950/30'
                );
                doseMlError.textContent = message;
                doseMlError.classList.remove('hidden');

                doseErrorTimeout = setTimeout(() => {
                    clearDoseMlError();
                }, 3000);
            }

            function setDoseBusy(isBusy) {
                doseBusy = isBusy;

                if (doseManualStart) doseManualStart.disabled = isBusy;
                if (doseAutoStart)   doseAutoStart.disabled   = isBusy;
                if (doseMlInput)     doseMlInput.readOnly     = isBusy;

                doseCancelButtons.forEach(btn => {
                    btn.disabled = isBusy;
                    if (isBusy) {
                        btn.classList.add('opacity-60', 'cursor-not-allowed');
                    } else {
                        btn.classList.remove('opacity-60', 'cursor-not-allowed');
                    }
                });
            }

            function openDoseModal(actuatorId, nutrientKey, label) {
                if (!canControlActuators) return;

                currentDoseActuatorId = actuatorId;
                currentDoseNutrientKey = nutrientKey;

                if (doseDeviceNameEl) {
                    doseDeviceNameEl.textContent = label || 'Peristáltica';
                }

                if (doseMlInput) {
                    doseMlInput.value = '0';
                }

                clearDoseMlError();

                if (doseAutoInfo) {
                    doseAutoInfo.textContent = computeNextMondayText();
                }

                selectDoseTab('auto');
                setDoseBusy(false);

                if (doseOverlay) {
                    doseOverlay.classList.remove('hidden');
                    doseOverlay.classList.add('flex');
                }
            }

            function closeDoseModal() {
                if (doseBusy) return;

                currentDoseActuatorId = null;
                currentDoseNutrientKey = null;
                clearDoseMlError();

                if (doseTimer) {
                    clearTimeout(doseTimer);
                    doseTimer = null;
                }

                if (doseOverlay) {
                    doseOverlay.classList.add('hidden');
                    doseOverlay.classList.remove('flex');
                }
            }

            if (doseOverlay) {
                doseOverlay.addEventListener('click', (event) => {
                    if (event.target === doseOverlay) {
                        closeDoseModal();
                    }
                });
            }

            if (doseTabAuto && doseTabManual) {
                doseTabAuto.addEventListener('click', () => {
                    if (!doseBusy) selectDoseTab('auto');
                });

                doseTabManual.addEventListener('click', () => {
                    if (!doseBusy) selectDoseTab('manual');
                });
            }

            doseCancelButtons.forEach(btn => {
                btn.addEventListener('click', () => closeDoseModal());
            });

            if (doseManualStart) {
                doseManualStart.addEventListener('click', async () => {
                    if (!canControlActuators) return;
                    if (doseBusy) return;
                    if (!currentDoseActuatorId || !currentDoseNutrientKey || !manualDoseStartUrl) return;

                    const raw = doseMlInput?.value ?? '0';
                    const ml  = parseInt(raw, 10);

                    if (!Number.isFinite(ml) || ml <= 0) {
                        showDoseMlError('Ingresa una cantidad mayor a 0 ml.');
                        return;
                    }

                    if (ml > 10) {
                        showDoseMlError('No se pueden suministrar más de 10 ml en una sola dosis.');
                        return;
                    }

                    clearDoseMlError();
                    setDoseBusy(true);

                    try {
                        const resp = await fetch(manualDoseStartUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(controlMode === 'core'
                                ? {
                                    request_uuid: createUuid(),
                                    nutrient_key: currentDoseNutrientKey,
                                    ml: ml,
                                }
                                : {
                                    id_actuador: currentDoseActuatorId,
                                    ml: ml,
                                }),
                        });

                        const json = await resp.json().catch(() => ({}));
                        if (!resp.ok || !json.ok) {
                            showControlFeedback(json.message || 'No fue posible registrar la dosis.', true);
                            setDoseBusy(false);
                            return;
                        }

                        showControlFeedback(
                            json.message || (controlMode === 'core'
                                ? 'Solicitud de dosis registrada como pendiente; Edge aplicará la calibración.'
                                : 'Dosificación legacy iniciada.'),
                        );

                        if (controlMode === 'core') {
                            setDoseBusy(false);
                            closeDoseModal();
                            await refreshActuatorStates();
                            return;
                        }

                        const durationSec = typeof json.duration === 'number' ? json.duration : 0;

                        if (typeof refreshActuatorStates === 'function') {
                            refreshActuatorStates();
                        }

                        if (durationSec > 0 && manualDoseStopUrl) {
                            doseTimer = setTimeout(async () => {
                                try {
                                    await fetch(manualDoseStopUrl, {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'X-Requested-With': 'XMLHttpRequest',
                                            'X-CSRF-TOKEN': csrfToken,
                                        },
                                        body: JSON.stringify({
                                            id_actuador: currentDoseActuatorId,
                                        }),
                                    });
                                } catch (e) {
                                    console.error('Error al finalizar dosis manual', e);
                                } finally {
                                    setDoseBusy(false);
                                    closeDoseModal();

                                    if (typeof refreshActuatorStates === 'function') {
                                        refreshActuatorStates();
                                    }
                                }
                            }, durationSec * 1000);
                        } else {
                            setDoseBusy(false);
                            closeDoseModal();
                        }
                    } catch (e) {
                        console.error('Exception iniciando dosis manual', e);
                        showControlFeedback('No fue posible registrar la dosis.', true);
                        setDoseBusy(false);
                    }
                });
            }

            function applyLampUi(reportedState) {
                if (!lampControlGroup || !lampStatus || !lampDot || !lightingImage || !lampText) return;

                const isKnown = reportedState === 0 || reportedState === 1 || typeof reportedState === 'boolean';
                const isOn = reportedState === 1 || reportedState === true;
                isLampOn = isOn;

                const lampContainerStyle = window.getComputedStyle(lampControlGroup);
                const lampLeft = lampContainerStyle.getPropertyValue('left');
                const lampTop  = lampContainerStyle.getPropertyValue('top');

                if (isOn) {
                    lampText.textContent = 'Lámpara: On';
                    lightingImage.classList.remove('hidden');
                    lightingImage.style.left = lampLeft;
                    lightingImage.style.top  = lampTop;

                    lampStatus.classList.remove(...statusClassesOff);
                    lampStatus.classList.add(...statusClassesOn);
                    lampDot.classList.remove(...dotClassesOff);
                    lampDot.classList.add(...dotClassesOn);
                } else {
                    lampText.textContent = `Lámpara: ${isKnown ? 'Off' : 'Sin dato'}`;
                    lightingImage.classList.add('hidden');
                    lampStatus.classList.remove(...statusClassesOn);
                    lampStatus.classList.add(...statusClassesOff);
                    lampDot.classList.remove(...dotClassesOn);
                    lampDot.classList.add(...dotClassesOff);
                }
            }

            async function toggleLamp() {
                if (!canControlActuators) return;

                const currentDesired = controlMode === 'core' && lampActuatorKey && actuatorStates[lampActuatorKey]
                    ? actuatorStates[lampActuatorKey].desired_state === 1
                    : isLampOn;
                const next = !currentDesired;
                if (controlMode === 'legacy') {
                    applyLampUi(next);
                }

                if (lampActuatorKey) {
                    await sendActuatorToggleToServer(lampActuatorId, lampActuatorKey, next);
                }
            }

            applyLampUi(lampActuatorKey && actuatorStates[lampActuatorKey]
                ? actuatorStates[lampActuatorKey].reported_state
                : null);

            if (lampControlGroup) {
                lampControlGroup.addEventListener('click', function(event) {
                    if (event.target.id === 'lampStatus' || event.target.tagName === 'SPAN' || event.target.tagName === 'DIV') {
                        toggleLamp();
                    }
                });
            }

            if (lampToggle) {
                lampToggle.addEventListener('click', function(event) {
                    event.stopPropagation();
                    toggleLamp();
                });
            }

            setupActuatorToggle(
                fanToggle,
                fanImage,
                fanDot,
                fanText,
                'FAN',
                isFanOn,
                '{{ asset('images/fan.gif') }}',
                '{{ asset('images/fan_off.png') }}',
                false
            );

            setupActuatorToggle(
                baToggle,
                baImage,
                baDot,
                baText,
                'BA',
                isBAOn
            );

            function labelForDoser(actuatorId) {
                const idNum = parseInt(actuatorId, 10);

                if (idNum === 2) return 'Peristáltica A — FloraMicro';
                if (idNum === 3) return 'Peristáltica B — FloraBloom';
                if (idNum === 1) return 'Peristáltica C — FloraGro';

                return 'Peristáltica';
            }

            function attachDoseClick(toggleEl) {
                if (!toggleEl) return;

                const actuatorId = toggleEl.dataset.actuatorId;
                const nutrientKey = toggleEl.dataset.nutrientKey;
                if (!actuatorId || !nutrientKey) return;
                if (!canControlActuators) return;

                toggleEl.addEventListener('click', () => {
                    openDoseModal(parseInt(actuatorId, 10), nutrientKey, labelForDoser(actuatorId));
                });
            }

            attachDoseClick(bd1Toggle);
            attachDoseClick(bd2Toggle);
            attachDoseClick(bd3Toggle);

            const scadaSensorsContainer = document.getElementById('scada-sensors');

            async function refreshSensors() {
                if (!scadaSensorsContainer || !scadaBlockUrl) return;

                try {
                    const response = await fetch(scadaBlockUrl, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (!response.ok) return;

                    const html = await response.text();
                    scadaSensorsContainer.innerHTML = html;
                } catch (e) {
                    console.error('Error al actualizar sensores SCADA:', e);
                }
            }

            async function refreshActuatorStates() {
                if (!statesUrl) return;

                try {
                    const resp = await fetch(statesUrl, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });

                    if (!resp.ok) return;

                    const data = await resp.json();
                    Object.assign(actuatorStates, data);
                    updateActuatorSummaries(data);

                    if (data.flora_micro_pump !== undefined) {
                        const reported = data.flora_micro_pump.reported_state;
                        isBD1On.value = (controlMode === 'core'
                            ? data.flora_micro_pump.desired_state
                            : reported) === 1;
                        paintActuator(bd1Toggle, bd1Image, bd1Dot, bd1Text, 'BD1', reported);
                    }

                    if (data.flora_bloom_pump !== undefined) {
                        const reported = data.flora_bloom_pump.reported_state;
                        isBD2On.value = (controlMode === 'core'
                            ? data.flora_bloom_pump.desired_state
                            : reported) === 1;
                        paintActuator(bd2Toggle, bd2Image, bd2Dot, bd2Text, 'BD2', reported);
                    }

                    if (data.flora_grow_pump !== undefined) {
                        const reported = data.flora_grow_pump.reported_state;
                        isBD3On.value = (controlMode === 'core'
                            ? data.flora_grow_pump.desired_state
                            : reported) === 1;
                        paintActuator(bd3Toggle, bd3Image, bd3Dot, bd3Text, 'BD3', reported);
                    }

                    if (data.water_pump !== undefined) {
                        const reported = data.water_pump.reported_state;
                        isBAOn.value = (controlMode === 'core'
                            ? data.water_pump.desired_state
                            : reported) === 1;
                        paintActuator(baToggle, baImage, baDot, baText, 'BA', reported);
                    }

                    if (data.light !== undefined) {
                        applyLampUi(data.light.reported_state);
                    }

                    if (data.fan !== undefined) {
                        const reported = data.fan.reported_state;
                        isFanOn.value = (controlMode === 'core'
                            ? data.fan.desired_state
                            : reported) === 1;
                        paintActuator(
                            fanToggle,
                            fanImage,
                            fanDot,
                            fanText,
                            'FAN',
                            reported,
                            '{{ asset('images/fan.gif') }}',
                            '{{ asset('images/fan_off.png') }}',
                            false
                        );
                    }
                } catch (e) {
                    console.error('Error refrescando estados de actuadores:', e);
                }
            }

            function updateActuatorSummaries(states) {
                const availabilityLabels = {
                    online: 'En línea',
                    offline: 'Fuera de línea',
                    stale: 'Desactualizado',
                    unknown: 'Desconocida',
                    legacy: 'Legacy',
                };

                Object.entries(states).forEach(([key, state]) => {
                    const card = document.querySelector(`[data-actuator-summary="${key}"]`);
                    if (!card) return;

                    const desired = card.querySelector('[data-state-field="desired"]');
                    const reported = card.querySelector('[data-state-field="reported"]');
                    const availability = card.querySelector('[data-state-field="availability"]');
                    if (desired) desired.textContent = state.desired_state === 1 ? 'Encendido' : 'Apagado';
                    if (reported) {
                        reported.textContent = state.reported_state === null
                            ? 'Sin dato'
                            : (state.reported_state === 1 ? 'Encendido' : 'Apagado');
                    }
                    if (availability) {
                        availability.textContent = availabilityLabels[state.availability_key]
                            ?? state.availability_key;
                    }
                });
            }

            refreshSensors();
            refreshActuatorStates();

            setInterval(refreshSensors, 10000);
            setInterval(refreshActuatorStates, 5000);
        </script>
    @endpush

    @push('styles')
        <style>
            :root {
                --image-lift: 35px;
                --scada-shift-x: -120px;
            }

            .scada-stage {
                position: relative;
                width: 100%;
                min-height: calc(100vh + 70px);
                overflow-x: hidden;
                overflow-y: visible;
                background: transparent;
                margin-top: 0;
            }

            .bg-container {
                background-image: url('{{ asset('images/Fondo_W.png') }}');
                margin-top: 0;
                min-height: calc(100vh + 70px);
                position: relative;
                width: 100%;
                background-size: 100% auto;
                background-position: calc(50% - 5px) calc(50% - var(--image-lift));
                background-repeat: no-repeat;
                overflow: visible;
                transform: translateX(var(--scada-shift-x));
            }

            .dark .bg-container {
                background-image: url('{{ asset('images/Fondo_B.png') }}');
            }

            .lamp-container {
                top: 0px;
            }

            .lighting-image {
                width: 320px;
                margin-top: 30px;
                margin-left: 5px;
                opacity: 0.8;
                position: absolute;
                z-index: 10;
                transform: translateX(-50%);
                pointer-events: none;
            }

            .scada-status {
                display: inline-flex;
                align-items: center;
                gap: 0.5rem;
                margin-top: 0.35rem;
                padding: 0.38rem 0.8rem;
                border-width: 2px;
                border-style: solid;
                border-radius: 999px;
                font-size: 0.78rem;
                font-weight: 900;
                line-height: 1;
                white-space: nowrap;
                box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
                backdrop-filter: blur(8px);
            }

            .scada-dot {
                width: 0.55rem;
                height: 0.55rem;
                border-radius: 999px;
                box-shadow: 0 0 0 3px rgba(148, 163, 184, 0.18);
            }

            .scada-sensor-chip {
                min-width: 145px;
                border-width: 2px;
                border-style: solid;
                border-radius: 1rem;
                padding: 0.45rem 0.7rem;
                box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
                backdrop-filter: blur(10px);
            }

            .scada-sensor-meta {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 0.55rem;
            }

            .scada-sensor-label {
                font-size: 0.68rem;
                font-weight: 900;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                opacity: 0.78;
            }

            .scada-sensor-status {
                font-size: 0.62rem;
                font-weight: 900;
                border-radius: 999px;
                padding: 0.12rem 0.38rem;
                background: rgba(255, 255, 255, 0.55);
            }

            .scada-sensor-value {
                margin-top: 0.12rem;
                font-size: 1.05rem;
                font-weight: 1000;
                line-height: 1.1;
            }

            .scada-sensor-value span {
                margin-left: 0.12rem;
                font-size: 0.75rem;
                font-weight: 900;
            }

            .scada-sensor-ok {
                background: rgba(209, 250, 229, 0.92);
                border-color: #10b981;
                color: #065f46;
            }

            .scada-sensor-warn {
                background: rgba(254, 243, 199, 0.94);
                border-color: #f59e0b;
                color: #92400e;
            }

            .scada-sensor-bad {
                background: rgba(255, 228, 230, 0.95);
                border-color: #fb7185;
                color: #9f1239;
            }

            .scada-sensor-na {
                background: rgba(248, 250, 252, 0.94);
                border-color: #cbd5e1;
                color: #334155;
            }

            .scada-camera-shell {
                width: 330px;
                border-radius: 1.25rem;
                border: 1px solid rgba(203, 213, 225, 0.9);
                background: rgba(255, 255, 255, 0.85);
                box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
                padding: 0.6rem;
                backdrop-filter: blur(10px);
            }

            .dark .scada-camera-shell {
                border-color: rgba(51, 65, 85, 0.9);
                background: rgba(15, 23, 42, 0.9);
            }

            .scada-camera-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 0.1rem 0.2rem 0.55rem;
                font-size: 0.72rem;
                font-weight: 900;
                color: #334155;
            }

            .dark .scada-camera-header {
                color: #cbd5e1;
            }

            .scada-camera-live {
                border-radius: 999px;
                background: #fee2e2;
                color: #be123c;
                padding: 0.12rem 0.45rem;
                font-size: 0.62rem;
                letter-spacing: 0.08em;
            }

            .camera-frame {
                position: relative;
                width: 100%;
                height: 215px;
                overflow: hidden;
                border-radius: 1rem;
                background: #020617;
                transform-origin: center center;
                transition: transform 0.25s ease, box-shadow 0.25s ease;
            }

            .camera-frame video {
                display: block;
                width: 100%;
                height: 100%;
                object-fit: cover;
            }

            .camera-empty-state {
                position: absolute;
                inset: 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 0.75rem;
                padding: 1rem;
                text-align: center;
                color: #475569;
                background: #f8fafc;
            }

            .camera-empty-state[hidden] { display: none; }

            .dark .camera-empty-state {
                color: #cbd5e1;
                background: #111827;
            }

            .camera-connect-button {
                border: 1px solid #0f766e;
                border-radius: 0.5rem;
                padding: 0.45rem 0.9rem;
                color: white;
                background: #0f766e;
                font-weight: 700;
            }

            .camera-connect-button:hover { background: #115e59; }
            .camera-connect-button:disabled { cursor: wait; opacity: 0.65; }

            .camera-frame.camera-online:hover {
                transform: scale(1.18);
                box-shadow: 0 24px 55px rgba(0, 0, 0, 0.4);
                z-index: 60;
            }

            @keyframes shake {
                0% { transform: translateX(0); }
                25% { transform: translateX(-1px); }
                50% { transform: translateX(1px); }
                75% { transform: translateX(-1px); }
                100% { transform: translateX(0); }
            }

            .animate-shake {
                animation: shake 0.2s infinite;
            }

            @media (max-width: 1535px) {
                :root {
                    --scada-shift-x: -90px;
                }

                .scada-camera-shell {
                    width: 300px;
                }

                .camera-frame {
                    height: 195px;
                }
            }
        </style>
    @endpush
</x-app-layout>
