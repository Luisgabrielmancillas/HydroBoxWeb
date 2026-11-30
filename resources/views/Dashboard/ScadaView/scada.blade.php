<x-app-layout title="Scada | HydroBox">
    @include('Dashboard.ScadaView._modern-layout')

    {{-- MODAL DOSIFICACIÓN --}}
    <div id="doseModalOverlay"
         class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/70 p-4 backdrop-blur-xs">
        <div role="dialog" aria-modal="true" aria-labelledby="doseTitle" class="w-full max-w-xl max-h-[90vh] overflow-y-auto rounded-3xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">

            <div class="border-b border-slate-200 p-6 dark:border-slate-800">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-cyan-600 dark:text-cyan-400">
                            Dosificación
                        </p>
                        <h3 id="doseTitle" class="mt-1 text-2xl font-black text-slate-900 dark:text-white">
                            Dosificar — <span id="doseDeviceName">Peristáltica</span>
                        </h3>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Ingresa el volumen de la solicitud manual.
                        </p>
                    </div>

                    <button type="button"
                            aria-label="Cerrar dosificación" class="dose-cancel-btn flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300">
                        ✕
                    </button>
                </div>
            </div>

            <div class="p-6">
                <p data-dose-feedback role="status" aria-live="polite"
                   class="hidden mb-5 rounded-2xl border px-4 py-3 text-sm font-semibold"></p>
                <div class="space-y-4">
                    <label class="block">
                        <span class="mb-1 block text-xs font-bold uppercase tracking-[0.16em] text-slate-400">
                            Mililitros
                        </span>

                        <input
                            id="doseMlInput"
                            type="number" inputmode="decimal"
                            min="{{ $controlMode === 'core' ? '0.001' : '1' }}"
                            step="{{ $controlMode === 'core' ? '0.001' : '1' }}" max="10"
                            aria-describedby="doseLimit doseMlError"
                            class="h-11 w-full rounded-2xl border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-xs focus:border-cyan-400 focus:ring-cyan-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                    </label>

                    <p id="doseMlError"
                       class="hidden rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300">
                    </p>

                    <p id="doseLimit" class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-semibold leading-5 text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-400">
                        Máximo 10 ml por solicitud. Consulta el estado para verificar la confirmación del equipo.
                    </p>

                    <div class="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                        <button type="button"
                                class="dose-cancel-btn rounded-2xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-black text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">
                            Cancelar
                        </button>

                        <button id="doseManualStart"
                                type="button"
                                class="rounded-2xl bg-cyan-600 px-5 py-2.5 text-sm font-black text-white shadow-lg shadow-cyan-600/20 transition hover:bg-cyan-500 disabled:cursor-not-allowed disabled:opacity-60">
                            Registrar dosis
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
            const dosingRequestUrl   = @json(route('scada.dose.show', ['uuid' => 'REQUEST_UUID']));
            const canRequestDose     = @json($canRequestDose ?? false);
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
                    cameraText.textContent = 'Cámara encendida';
                    cameraStatus.classList.remove(...statusClassesOff);
                    cameraStatus.classList.add(...statusClassesOn);
                    cameraDot.classList.remove(...dotClassesOff);
                    cameraDot.classList.add(...dotClassesOn);

                    if (cameraFrame) {
                        cameraFrame.classList.add('camera-online', 'cursor-pointer');
                    }
                    cameraLiveBadge?.classList.remove('hidden');
                } else {
                    cameraText.textContent = 'Cámara apagada';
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
                    textEl.textContent = `${label}: ${isKnown ? (isOn ? 'En marcha' : 'Detenido') : 'Sin dato'}`;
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

            function showControlFeedback(message, isError = false, actuatorKey = null) {
                const targets = controlFeedback ? [controlFeedback] : [];
                document.querySelectorAll('[data-control-feedback]').forEach(feedback => {
                    if (feedback.closest('dialog')?.open && (!actuatorKey || feedback.dataset.actuatorKey === actuatorKey)) targets.push(feedback);
                });
                if (!actuatorKey) document.querySelectorAll('[data-dose-feedback]').forEach(feedback => {
                    if (!feedback.closest('#doseModalOverlay')?.classList.contains('hidden')) targets.push(feedback);
                });
                targets.forEach(feedback => {
                    feedback.textContent = message;
                    feedback.classList.remove(
                        'hidden',
                        'border-cyan-200', 'bg-cyan-50', 'text-cyan-800',
                        'dark:border-cyan-800', 'dark:bg-cyan-950/40', 'dark:text-cyan-200',
                        'border-rose-200', 'bg-rose-50', 'text-rose-800',
                        'dark:border-rose-800', 'dark:bg-rose-950/40', 'dark:text-rose-200'
                    );
                    feedback.classList.add(...(isError
                        ? ['border-rose-200', 'bg-rose-50', 'text-rose-800', 'dark:border-rose-800', 'dark:bg-rose-950/40', 'dark:text-rose-200']
                        : ['border-cyan-200', 'bg-cyan-50', 'text-cyan-800', 'dark:border-cyan-800', 'dark:bg-cyan-950/40', 'dark:text-cyan-200']
                    ));
                });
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
                        showControlFeedback(result.message || 'No fue posible registrar el comando.', true, actuatorKey);
                        await refreshActuatorStates();
                        return false;
                    }

                    showControlFeedback(
                        result.message || (controlMode === 'core'
                            ? 'Orden registrada y pendiente de confirmación del equipo.'
                            : 'Orden enviada mediante el control anterior.'),
                        false,
                        actuatorKey,
                    );
                    await refreshActuatorStates();
                    return true;
                } catch (e) {
                    console.error('Error enviando toggle actuador:', e);
                    showControlFeedback('No fue posible registrar el comando.', true, actuatorKey);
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
            const doseMlInput       = document.getElementById('doseMlInput');
            const doseMlError       = document.getElementById('doseMlError');
            const doseManualStart   = document.getElementById('doseManualStart');
            const doseCancelButtons = document.querySelectorAll('.dose-cancel-btn');

            let currentDoseActuatorId = null;
            let currentDoseNutrientKey = null;
            const pendingDoseRequests = new Map();
            const doseStatusEl = document.getElementById('dosingRequestStatus');
            let trackedDoseUuid = null;
            let doseStatusTimer = null;
            let doseBusy = false;
            let doseTimer = null;
            let doseErrorTimeout = null;

            function showDosingStatus(request, intent) {
                if (!doseStatusEl || !intent) return;
                const uuid = intent.request_uuid;
                trackedDoseUuid = uuid;
                clearTimeout(doseStatusTimer);
                const labels = {
                    pending: 'Solicitud pendiente de calibración en Edge',
                    command_created: 'Orden creada, pendiente de confirmación del equipo',
                    completed: request?.application_uuid ? 'Dosis confirmada' : 'Confirmación de la dosis sin evidencia disponible',
                    failed: 'La dosis falló',
                    expired: 'La solicitud expiró',
                };
                const label = labels[request?.status_key] || 'Estado de la solicitud sin verificar';
                doseStatusEl.textContent = `${intent.ml} ml · ${label}`;
                doseStatusEl.classList.remove('hidden');
                if (['completed', 'failed', 'expired'].includes(request?.status_key)) return;
                doseStatusTimer = setTimeout(async () => {
                    try {
                        const response = await fetch(dosingRequestUrl.replace('REQUEST_UUID', uuid), {
                            headers: { 'Accept': 'application/json' }, cache: 'no-store',
                            signal: AbortSignal.timeout(6000),
                        });
                        const data = response.ok ? (await response.json()).dosing_request : null;
                        if (trackedDoseUuid !== uuid) return;
                        if (response.status === 401 || response.status === 403) {
                            doseStatusEl.textContent = `${intent.ml} ml · Acceso a la solicitud no disponible`;
                            return;
                        }
                        showDosingStatus(data?.request_uuid === uuid ? data : null, intent);
                    } catch {
                        if (trackedDoseUuid === uuid) showDosingStatus(null, intent);
                    }
                }, 5000);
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
                if (doseMlInput) doseMlInput.readOnly = isBusy || pendingDoseRequests.has(currentDoseNutrientKey);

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
                if (!canRequestDose) return;

                currentDoseActuatorId = actuatorId;
                currentDoseNutrientKey = nutrientKey;

                if (doseDeviceNameEl) {
                    doseDeviceNameEl.textContent = label || 'Peristáltica';
                }

                if (doseMlInput) {
                    doseMlInput.value = pendingDoseRequests.get(nutrientKey)?.ml ?? '';
                }

                clearDoseMlError();

                doseOverlay?.querySelectorAll('[data-dose-feedback]').forEach(feedback => {
                    feedback.textContent = '';
                    feedback.classList.add('hidden');
                });

                setDoseBusy(false);

                if (doseOverlay) {
                    doseOverlay.classList.remove('hidden');
                    doseOverlay.classList.add('flex');
                    doseMlInput?.focus();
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
                    const wasVisible = !doseOverlay.classList.contains('hidden');
                    doseOverlay.classList.add('hidden');
                    doseOverlay.classList.remove('flex');
                    if (wasVisible) componentTrigger?.focus({ preventScroll: true });
                }
            }

            function handleDoseModalKeydown(event) {
                if (!doseOverlay || doseOverlay.classList.contains('hidden')) return;
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeDoseModal();
                    return;
                }
                if (event.key !== 'Tab') return;
                const focusable = Array.from(doseOverlay.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), [tabindex="0"]'))
                    .filter(element => element.getClientRects().length > 0);
                if (!focusable.length) { event.preventDefault(); return; }
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (!doseOverlay.contains(document.activeElement) || (event.shiftKey ? document.activeElement === first : document.activeElement === last)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                }
            }

            if (doseOverlay) {
                doseOverlay.addEventListener('click', (event) => {
                    if (event.target === doseOverlay) {
                        closeDoseModal();
                    }
                });
            }

            doseCancelButtons.forEach(btn => {
                btn.addEventListener('click', () => closeDoseModal());
            });

            if (doseManualStart) {
                doseManualStart.addEventListener('click', async () => {
                    if (!canRequestDose) return;
                    if (doseBusy) return;
                    if (!currentDoseActuatorId || !currentDoseNutrientKey || !manualDoseStartUrl) return;

                    const raw = doseMlInput?.value ?? '0';
                    const ml = controlMode === 'core' ? Number(raw) : parseInt(raw, 10);

                    if (!Number.isFinite(ml) || ml <= 0) {
                        showDoseMlError('Ingresa una cantidad mayor a 0 ml.');
                        return;
                    }

                    if (ml > 10) {
                        showDoseMlError('No se pueden suministrar más de 10 ml en una sola dosis.');
                        return;
                    }
                    if (controlMode === 'core' && !/^\d+(?:\.\d{1,3})?$/.test(raw)) {
                        showDoseMlError('Usa hasta tres decimales en el volumen.');
                        return;
                    }

                    clearDoseMlError();
                    const nutrient = currentDoseNutrientKey;
                    const intent = controlMode === 'core'
                        ? pendingDoseRequests.get(nutrient) ?? { request_uuid: createUuid(), nutrient_key: nutrient, ml }
                        : null;
                    if (intent) pendingDoseRequests.set(nutrient, intent);
                    setDoseBusy(true);

                    try {
                        const resp = await fetch(manualDoseStartUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(intent
                                ? intent
                                : {
                                    id_actuador: currentDoseActuatorId,
                                    ml: ml,
                                }),
                        });

                        const json = await resp.json().catch(() => ({}));
                        if (!resp.ok || !json.ok) {
                            if (resp.status === 422 || resp.status === 403) pendingDoseRequests.delete(nutrient);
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
                            showDosingStatus(json.dosing_request, intent);
                            pendingDoseRequests.delete(nutrient);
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
                        showControlFeedback(controlMode === 'core'
                            ? 'Sin respuesta. Reintenta la misma solicitud sin cambiar el volumen.'
                            : 'No fue posible registrar la dosis.', true);
                        setDoseBusy(false);
                    }
                });
            }

            function applyLampUi(reportedState) {
                if (!lampControlGroup || !lampStatus || !lampDot || !lightingImage || !lampText) return;

                const isKnown = reportedState === 0 || reportedState === 1 || typeof reportedState === 'boolean';
                const isOn = reportedState === 1 || reportedState === true;
                isLampOn = isOn;


                if (isOn) {
                    lampText.textContent = 'Lámpara encendida';
                    lightingImage.classList.remove('hidden');

                    lampStatus.classList.remove(...statusClassesOff);
                    lampStatus.classList.add(...statusClassesOn);
                    lampDot.classList.remove(...dotClassesOff);
                    lampDot.classList.add(...dotClassesOn);
                } else {
                    lampText.textContent = isKnown ? 'Lámpara apagada' : 'Lámpara: sin dato';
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
                '{{ asset('images/scada-modern/fan.svg') }}',
                '{{ asset('images/scada-modern/fan.svg') }}',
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
                if (!canRequestDose) return;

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
                    syncScadaReadings();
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
                    syncScadaDiagramStates(data);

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

                    if (data[lampActuatorKey] !== undefined) {
                        applyLampUi(data[lampActuatorKey].reported_state);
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
                            '{{ asset('images/scada-modern/fan.svg') }}',
                            '{{ asset('images/scada-modern/fan.svg') }}',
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
                    legacy: 'Modo anterior',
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
                            ?? 'Desconocida';
                    }
                });
            }

            syncScadaReadings();
            syncScadaDiagramStates(actuatorStates);
            refreshSensors();
            refreshActuatorStates();

            setInterval(refreshSensors, 10000);
            setInterval(refreshActuatorStates, 5000);
            function syncScadaReadings() {
                const snapshot = document.querySelector('[data-scada-snapshot]');
                if (!snapshot) return;
                document.querySelectorAll('[data-scada-crop]').forEach(el => el.textContent = snapshot.dataset.crop);
                document.querySelectorAll('[data-scada-time]').forEach(el => el.textContent = snapshot.dataset.captured);
                document.querySelectorAll('[data-scada-alerts]').forEach(el => {
                    el.textContent = snapshot.dataset.alertText;
                    el.closest('[data-alert-level]').dataset.alertLevel = snapshot.dataset.alertLevel;
                });
                snapshot.querySelectorAll('[data-reading]').forEach(row => {
                    document.querySelectorAll(`[data-scada-sensor="${row.dataset.reading}"]`).forEach(tag => {
                        tag.textContent = row.dataset.readingText;
                        tag.dataset.readingState = row.dataset.readingState;
                    });
                });
            }

            function scadaActuatorPresentation(state) {
                const reported = state?.reported_state;
                const desired = state?.desired_state;
                const known = reported === 0 || reported === 1;
                const desiredKnown = desired === 0 || desired === 1;
                const available = ['online', 'legacy'].includes(state?.availability_key);
                return {
                    state: !known ? 'unknown' : reported === 1 ? 'on' : 'off',
                    label: !known ? 'Sin dato' : reported === 1 ? 'En marcha' : 'Detenido',
                    pending: desiredKnown && desired !== reported && (known || !!state?.desired_changed_at),
                    motion: reported === 1 && available ? 'active' : 'inactive',
                };
            }

            function syncScadaDiagramStates(states) {
                document.querySelectorAll('[data-diagram-actuator]').forEach(tag => {
                    const presentation = scadaActuatorPresentation(states[tag.dataset.diagramActuator]);
                    tag.dataset.state = presentation.state;
                    tag.dataset.pending = String(presentation.pending);
                    tag.querySelector('span').textContent = `${tag.dataset.diagramLabel}: ${presentation.label}${presentation.pending ? ' · Pendiente' : ''}`;
                });
                document.querySelectorAll('[data-actuator-visual]').forEach(visual => {
                    visual.dataset.motion = scadaActuatorPresentation(states[visual.dataset.actuatorVisual]).motion;
                });
                document.querySelectorAll('[data-scada-target]').forEach(button => {
                    const target = document.getElementById(button.dataset.scadaTarget);
                    // Viewing component details is allowed; its action still enforces its role.
                    button.disabled = !target;
                });
                const equipment = document.getElementById('scadaEquipmentStatus');
                const list = Object.values(states);
                const online = list.filter(s => s.availability_key === 'online').length;
                if (equipment) equipment.textContent = online > 0 ? `${online} actuadores en línea` : list.some(s => s.availability_key === 'offline') ? 'Equipo fuera de línea' : 'Equipo: sin confirmar';
            }

            const componentDialog = document.getElementById('scadaComponentDialog');
            let componentTrigger = null;
            document.querySelectorAll('[data-scada-target]').forEach(button => button.addEventListener('click', () => {
                if (doseOverlay && !doseOverlay.classList.contains('hidden')) return;
                const target = document.getElementById(button.dataset.scadaTarget);
                if (!target || !componentDialog) return;
                componentTrigger = button;
                const controls = componentDialog.querySelectorAll('[data-component-control]');
                controls.forEach(control => control.hidden = control.dataset.componentControl !== button.dataset.scadaTarget);
                const selected = componentDialog.querySelector(`[data-component-control="${button.dataset.scadaTarget}"]`);
                componentDialog.querySelectorAll('[data-control-feedback]').forEach(feedback => {
                    feedback.textContent = '';
                    feedback.classList.add('hidden');
                    feedback.dataset.actuatorKey = target.dataset.actuatorKey || lampActuatorKey;
                });
                document.getElementById('scadaComponentTitle').textContent = selected?.dataset.componentName || 'Componente';
                componentDialog.showModal();
                if (!target.disabled) target.focus();
            }));
            document.querySelector('[data-close-component]')?.addEventListener('click', () => componentDialog?.close());
            componentDialog?.addEventListener('click', event => { if (event.target === componentDialog) componentDialog.close(); });
            componentDialog?.addEventListener('close', () => {
                if (doseOverlay?.classList.contains('hidden')) componentTrigger?.focus({ preventScroll: true });
            });
            [bd1Toggle, bd2Toggle, bd3Toggle].forEach(button => button?.addEventListener('click', () => {
                if (componentDialog?.open) componentDialog.close();
                if (doseOverlay && !doseOverlay.classList.contains('hidden')) doseMlInput?.focus();
            }));
            document.querySelectorAll('[data-open-camera]').forEach(button => button.addEventListener('click', () => {
                document.getElementById('cameraToggle')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                cameraConnect?.focus({ preventScroll: true });
            }));
            document.addEventListener('keydown', handleDoseModalKeydown);
            if (cameraText) new MutationObserver(() => {
                document.querySelectorAll('[data-camera-diagram]').forEach(el => el.textContent = cameraText.textContent);
            }).observe(cameraText, { childList: true });

  const stage = document.querySelector('.hb-scada .scada-canvas');
  const wiringLayer = stage?.querySelector('.control-pipes');
  const diagramLabels = stage?.querySelectorAll('[data-diagram-anchor]') ?? [];
  const nodes = Object.fromEntries(
    ['fan', 'lamp', 'camera', 'jetson', 'arduino', 'rack', 'reservoir',
     'tank-fg', 'tank-fb', 'tank-fm', 'peri-fg', 'peri-fb', 'peri-fm']
      .map((name) => [name, stage?.querySelector(`.${name}`)])
  );

  const getBox = (name) => {
    const node = nodes[name];
    if (!node) return null;
    return {
      x: node.offsetLeft,
      y: node.offsetTop,
      width: node.offsetWidth,
      height: node.offsetHeight,
      right: node.offsetLeft + node.offsetWidth,
      bottom: node.offsetTop + node.offsetHeight
    };
  };

  const roundedOrthogonal = (points, radius = 9) => {
    const fmt = (value) => Number(value.toFixed(2));
    const [first, ...rest] = points;
    if (!first || rest.length === 0) return '';
    let path = `M ${fmt(first[0])} ${fmt(first[1])}`;
    for (let i = 1; i < points.length - 1; i++) {
      const prev = points[i - 1];
      const p = points[i];
      const next = points[i + 1];
      const incoming = Math.hypot(p[0] - prev[0], p[1] - prev[1]);
      const outgoing = Math.hypot(next[0] - p[0], next[1] - p[1]);
      if (incoming < .01 || outgoing < .01) continue;
      const r = Math.min(radius, incoming / 2, outgoing / 2);
      const entry = [p[0] + (prev[0] - p[0]) / incoming * r,
                     p[1] + (prev[1] - p[1]) / incoming * r];
      const exit  = [p[0] + (next[0] - p[0]) / outgoing * r,
                     p[1] + (next[1] - p[1]) / outgoing * r];
      path += ` L ${fmt(entry[0])} ${fmt(entry[1])}`;
      path += ` Q ${fmt(p[0])} ${fmt(p[1])} ${fmt(exit[0])} ${fmt(exit[1])}`;
    }
    const last = points[points.length - 1];
    return `${path} L ${fmt(last[0])} ${fmt(last[1])}`;
  };

  const layoutDiagramOverlays = () => {
    if (!stage || !wiringLayer) return;
    const b = Object.fromEntries(Object.keys(nodes).map((key) => [key, getBox(key)]));
    if (Object.values(b).some((value) => !value)) return;
    for (const label of diagramLabels) {
      const key = label.dataset.diagramAnchor;
      const asset = b[key];
      if (!asset?.height) continue;
      // Algunos SVG tienen transparencia debajo del equipo.
      const visibleBottom = Number(nodes[key].dataset.diagramVisibleBottom ?? 1);
      label.style.left = `${asset.x + asset.width / 2}px`;
      label.style.top = `${asset.y + asset.height * visibleBottom + 5}px`;
    }
    const width = stage.clientWidth;
    const height = stage.clientHeight;
    wiringLayer.setAttribute('viewBox', `0 0 ${width} ${height}`);

    // Puertos de la ilustración actual, incluidos sus márgenes transparentes.
    // Recalcular en el mismo lienzo mantiene la unión al escalar la vista.
    const hydraulicLayer = stage.querySelector('.pipes');
    if (hydraulicLayer) {
      const origin = getComputedStyle(hydraulicLayer);
      const port = (x, y) => [
        b.reservoir.x + b.reservoir.width * x - parseFloat(origin.left),
        b.reservoir.y + b.reservoir.height * y - parseFloat(origin.top)
      ];
      const supply = port(.772, .05);
      const waterReturn = port(.827, .15);
      const waterPaths = {
        supply: [[414, 235], [371, 235], [371, 419], [supply[0], 419], supply],
        return: [[835, 235], [865, 235], [865, 419], [waterReturn[0], 419], waterReturn]
      };
      for (const [key, points] of Object.entries(waterPaths)) {
        hydraulicLayer.querySelectorAll(`[data-water-line="${key}"]`).forEach(path => path.setAttribute('d', roundedOrthogonal(points)));
      }
    }

    // Salidas hacia el extremo IZQUIERDO del Arduino Nano (no al borde del panel).
    const controlIn = b.arduino.x + 3;
    const lampLaneX = b.arduino.x - 102;
    const fanLaneX = b.arduino.x - 115;
    const secondaryLaneX = b.arduino.x - 34;
    const primaryLaneX = b.arduino.x - 44;
    const redHighwayY = b.rack.y - 18;
    const upperJoinY = b.rack.y + 37;

    const wirePaths = {
      // FAN y luminaria: desvíos ortogonales por la parte superior/derecha
      // del cultivo, y entrada lateral a la placa Arduino.
      fan: [
        [b.fan.right - 5, b.fan.y + 59],
        [b.fan.right + 29, b.fan.y + 59],
        [b.fan.right + 29, redHighwayY],
        [fanLaneX, redHighwayY],
        [fanLaneX, upperJoinY],
        [primaryLaneX, upperJoinY],
        [primaryLaneX, b.arduino.y + 16],
        [controlIn, b.arduino.y + 16]
      ],
      lamp: [
        [b.lamp.x + b.lamp.width * .62, b.lamp.y + 109],
        [lampLaneX, b.lamp.y + 109],
        [lampLaneX, upperJoinY - 12],
        [secondaryLaneX, upperJoinY - 12],
        [secondaryLaneX, b.arduino.y + 9],
        [controlIn, b.arduino.y + 9]
      ],
      // Cámara conectada únicamente a la Jetson; Jetson hacia Arduino.
      camera: [
        [b.camera.x + 8, b.camera.y + b.camera.height * .55],
        [b.camera.x - 39, b.camera.y + b.camera.height * .55],
        [b.camera.x - 39, b.jetson.y + b.jetson.height * .53],
        [b.jetson.x + 3, b.jetson.y + b.jetson.height * .53]
      ],
      jetson: [
        [b.jetson.x + b.jetson.width * .5, b.jetson.bottom - 3],
        [b.jetson.x + b.jetson.width * .5, b.arduino.y + 4]
      ]
    };

    // Las mangueras de dosificación recorren carriles diferentes,
    // paralelos y separados, sin cruzar por el cuerpo del depósito.
    // Los carriles de nutrientes dependen del rack, no del ancho del tanque.
    // Así no se desplazan al cambiar el SVG del depósito.
    const greenCornerX = b.rack.x - 141;
    const greenLaneY = b.reservoir.y - 42;
    // Altura real de las boquillas en los SVG transparentes actuales.
    // Cada unión entra ligeramente en la imagen para evitar huecos al escalar.
    const specs = [
      { id: 'fg', tankPortY: 44, leftPortY: 31, rightPortY: 31, cornerX: greenCornerX,      railY: greenLaneY,      inputY: b.arduino.y + 23, approachX: b.arduino.x - 43 },
      { id: 'fb', tankPortY: 46, leftPortY: 30, rightPortY: 30, cornerX: greenCornerX - 11, railY: greenLaneY + 11, inputY: b.arduino.y + 30, approachX: b.arduino.x - 34 },
      { id: 'fm', tankPortY: 50, leftPortY: 36, rightPortY: 36, cornerX: greenCornerX - 23, railY: greenLaneY + 23, inputY: b.arduino.y + 37, approachX: b.arduino.x - 25 }
    ];
    for (const s of specs) {
      const tank = b[`tank-${s.id}`];
      const peri = b[`peri-${s.id}`];
      const tankPort = tank.y + s.tankPortY;
      const periInput = peri.y + s.leftPortY;
      const periOutput = peri.y + s.rightPortY;
      // Entrada ligeramente compensada para encajar con la salida del
      // contenedor; la bomba tapa el pequeño extremo final del trazado.
      wirePaths[`${s.id}-in`] = [
        [tank.right - 8, tankPort],
        [peri.x - 17, tankPort],
        [peri.x - 17, periInput],
        [peri.x + 4, periInput]
      ];
      wirePaths[s.id] = [
        [peri.right - 4, periOutput],
        [s.cornerX, periOutput],
        [s.cornerX, s.railY],
        [s.approachX - 14, s.railY],
        [s.approachX, s.inputY],
        [controlIn, s.inputY]
      ];
    }

    for (const [key, points] of Object.entries(wirePaths)) {
      const path = wiringLayer.querySelector(`[data-wire="${key}"]`);
      if (path) path.setAttribute('d', roundedOrthogonal(points, key === 'jetson' ? 0 : 9));
    }
  };

  // Las etiquetas y el cableado comparten el tamaño real de las imágenes.
  layoutDiagramOverlays();
  window.addEventListener('load', layoutDiagramOverlays);
  window.addEventListener('resize', () => requestAnimationFrame(layoutDiagramOverlays));
  if (typeof ResizeObserver !== 'undefined' && stage) {
    const wiringObserver = new ResizeObserver(layoutDiagramOverlays);
    wiringObserver.observe(stage);
  }
  Object.values(nodes).forEach((node) => {
    if (node && !node.complete) node.addEventListener('load', layoutDiagramOverlays, { once: true });
  });


            const diagramViewport = document.querySelector('.scada-diagram-viewport');
            const diagramCanvas = document.querySelector('.scada-canvas');
            function fitScadaDiagram() {
                if (!diagramViewport || !diagramCanvas) return;
                const scale = Math.min(1.3, diagramViewport.clientWidth / 1050);
                diagramCanvas.style.transform = `scale(${scale})`;
                diagramViewport.style.height = `${760 * scale}px`;
            }
            fitScadaDiagram();
            if (diagramViewport) new ResizeObserver(fitScadaDiagram).observe(diagramViewport);

        </script>
    @endpush

</x-app-layout>
