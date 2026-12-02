import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import * as boundary from '../../resources/js/camera-media-security.js';

const origin = 'https://media.example.invalid';
const sdp = 'v=0\r\nm=video 9 UDP/TLS/RTP/SAVPF 96\r\n';
const uuid = '11111111-2222-4333-8444-555555555555';
const session = { session_uuid: uuid, transport: 'webrtc-whep', status: 'requested',
    playback_url: `${origin}/whep/session`, access_token: 'synthetic-media-token-for-tests-only',
    expires_at: new Date(Date.now() + 300000).toISOString() };

function deferred() { let resolve; const promise = new Promise(r => { resolve = r; }); return { promise, resolve }; }

function harness({ location = '/resource/1', apiGate, mediaGate } = {}) {
    const calls = [], elements = new Map(), timers = new Map();
    const element = () => ({ hidden: false, textContent: '', disabled: false, srcObject: null,
        classList: { add() {}, remove() {} }, addEventListener() {} });
    const fetcher = async (url, options) => {
        calls.push({ url, options });
        if (url === '/scada/camera-sessions') {
            if (apiGate) await apiGate.promise;
            return new Response(JSON.stringify({ data: session }), { status: 201 });
        }
        if (url === session.playback_url && options.method === 'POST') {
            if (mediaGate) await mediaGate.promise;
            return new Response(sdp, { status: 201, headers: { Location: location, 'Content-Type': 'application/sdp' } });
        }
        return new Response(null, { status: 204 });
    };
    class Peer {
        iceGatheringState = 'complete'; connectionState = 'connecting'; listeners = {};
        localDescription = { sdp };
        addTransceiver(kind, options) { assert.equal(kind, 'video'); assert.equal(options.direction, 'recvonly'); }
        addEventListener(name, fn) { this.listeners[name] = fn; }
        removeEventListener() {}
        async createOffer() { return { sdp }; }
        async setLocalDescription() {}
        async setRemoteDescription() { this.listeners.track?.({ streams: [{}], track: {} }); }
        close() { this.connectionState = 'closed'; this.listeners.connectionstatechange?.(); }
    }
    const window = {
        setTimeout(fn, ms) { const id = timers.size + 1; timers.set(id, { fn, ms }); return id; },
        clearTimeout(id) { timers.delete(id); }, addEventListener() {},
        HydroBoxCameraMedia: { ...boundary, mediaFetch: (url, token, allowed, options) =>
            boundary.mediaFetch(url, token, allowed, options, fetcher) },
    };
    const context = vm.createContext({ window, fetch: fetcher, RTCPeerConnection: Peer, MediaStream: class {},
        crypto: { randomUUID: () => uuid }, csrfTokenMeta: { content: 'synthetic-csrf' },
        document: { getElementById(id) { if (!elements.has(id)) elements.set(id, element()); return elements.get(id); } },
        statusClassesOff: [], statusClassesOn: [], dotClassesOff: [], dotClassesOn: [],
    });
    const blade = readFileSync(new URL('../../resources/views/Dashboard/ScadaView/scada.blade.php', import.meta.url), 'utf8');
    const source = blade.slice(blade.indexOf("const cameraStream ="), blade.indexOf('function paintActuator'))
        .replace('@json($cameraRelayOrigin)', JSON.stringify(origin));
    vm.runInContext(source, context);
    return { context, calls, elements, timers, connect: () => vm.runInContext('connectCamera()', context),
        close: () => vm.runInContext('closeCameraSession()', context) };
}

function motionHarness() {
    const tagText = { textContent: '' };
    const tag = { dataset: { diagramActuator: 'fan', diagramLabel: 'FAN' }, querySelector: () => tagText };
    const visual = { dataset: { actuatorVisual: 'fan' } };
    const context = vm.createContext({
        document: {
            querySelectorAll(selector) {
                if (selector === '[data-diagram-actuator]') return [tag];
                if (selector === '[data-actuator-visual]') return [visual];
                return [];
            },
            getElementById() { return null; },
        },
    });
    const blade = readFileSync(new URL('../../resources/views/Dashboard/ScadaView/scada.blade.php', import.meta.url), 'utf8');
    const source = blade.slice(blade.indexOf('function scadaActuatorPresentation'), blade.indexOf('const componentDialog'));
    vm.runInContext(source, context);
    return {
        tag, visual, tagText,
        sync(state) { context.states = state === undefined ? {} : { fan: state }; vm.runInContext('syncScadaDiagramStates(states)', context); },
    };
}

test('control feedback is visible inside the open component dialog and late responses cannot overwrite another component', () => {
    const classes = () => {
        const names = new Set(['hidden']);
        return { add: (...values) => values.forEach(v => names.add(v)), remove: (...values) => values.forEach(v => names.delete(v)), contains: name => names.has(name) };
    };
    const dialog = { open: true };
    const page = { textContent: '', classList: classes() };
    const feedback = { textContent: '', dataset: { actuatorKey: 'fan' }, classList: classes(), closest: () => dialog };
    const overlay = { classList: classes() };
    const doseFeedback = { textContent: '', classList: classes(), closest: () => overlay };
    const context = vm.createContext({ controlFeedback: page, document: { querySelectorAll: selector => selector === '[data-dose-feedback]' ? [doseFeedback] : [feedback] } });
    const blade = readFileSync(new URL('../../resources/views/Dashboard/ScadaView/scada.blade.php', import.meta.url), 'utf8');
    vm.runInContext(blade.slice(blade.indexOf('function showControlFeedback'), blade.indexOf('async function sendActuatorToggleToServer')), context);
    vm.runInContext("showControlFeedback('Comando pendiente', false, 'fan')", context);
    assert.equal(page.textContent, 'Comando pendiente');
    assert.equal(feedback.textContent, 'Comando pendiente');
    assert.equal(feedback.classList.contains('hidden'), false);
    vm.runInContext("showControlFeedback('No fue posible registrar', true, 'fan')", context);
    assert.equal(feedback.classList.contains('border-rose-200'), true);
    feedback.dataset.actuatorKey = 'led_lamp';
    feedback.textContent = '';
    feedback.classList.add('hidden');
    vm.runInContext("showControlFeedback('Respuesta tardía FAN', true, 'fan')", context);
    assert.equal(feedback.textContent, '');
    assert.equal(feedback.classList.contains('hidden'), true);
    dialog.open = false;
    vm.runInContext("showControlFeedback('Dosis pendiente')", context);
    assert.equal(page.textContent, 'Dosis pendiente');
    assert.equal(feedback.textContent, '');
    assert.equal(doseFeedback.textContent, '');
    overlay.classList.remove('hidden');
    vm.runInContext("showControlFeedback('Dosis rechazada', true)", context);
    assert.equal(doseFeedback.textContent, 'Dosis rechazada');
    assert.equal(doseFeedback.classList.contains('hidden'), false);
    assert.equal(doseFeedback.classList.contains('border-rose-200'), true);
    vm.runInContext("showControlFeedback('Respuesta tardía FAN', true, 'fan')", context);
    assert.equal(doseFeedback.textContent, 'Dosis rechazada');
});

test('dosing keeps keyboard focus inside the visible modal and ignores hidden tab panels', () => {
    const document = { activeElement: null };
    const element = visible => ({ getClientRects: () => visible ? [{}] : [], focus() { document.activeElement = this; } });
    const first = element(true), hidden = element(false), last = element(true);
    let visible = true, closed = 0;
    const doseOverlay = { classList: { contains: () => !visible }, querySelectorAll: () => [first, hidden, last], contains: target => [first, hidden, last].includes(target) };
    const context = vm.createContext({ document, doseOverlay, closeDoseModal: () => { closed++; } });
    const blade = readFileSync(new URL('../../resources/views/Dashboard/ScadaView/scada.blade.php', import.meta.url), 'utf8');
    const start = blade.indexOf('function handleDoseModalKeydown');
    vm.runInContext(blade.slice(start, blade.indexOf('\n            if (doseOverlay)', start)), context);
    const press = (key, shiftKey = false) => {
        const event = { key, shiftKey, prevented: false, preventDefault() { this.prevented = true; } };
        context.event = event;
        vm.runInContext('handleDoseModalKeydown(event)', context);
        return event;
    };
    document.activeElement = last;
    assert.equal(press('Tab').prevented, true);
    assert.equal(document.activeElement, first);
    press('Tab', true);
    assert.equal(document.activeElement, last);
    document.activeElement = {};
    press('Tab');
    assert.equal(document.activeElement, first);
    assert.equal(press('Escape').prevented, true);
    assert.equal(closed, 1);
    visible = false;
    assert.equal(press('Tab').prevented, false);
    press('Escape');
    assert.equal(closed, 1);
});

test('an unconfirmed ON request is pending and never animates an unreported actuator', () => {
    const h = motionHarness();
    h.sync({ desired_state: 1, reported_state: null, desired_changed_at: '2026-10-26T12:00:00Z', availability_key: 'online' });
    assert.equal(h.tag.dataset.state, 'unknown');
    assert.equal(h.tag.dataset.pending, 'true');
    assert.equal(h.visual.dataset.motion, 'inactive');
    assert.match(h.tagText.textContent, /Sin dato.*Pendiente/);
});

test('reported ON animates while an OFF request stays pending until physical confirmation', () => {
    const h = motionHarness();
    h.sync({ desired_state: 0, reported_state: 1, availability_key: 'online' });
    assert.equal(h.visual.dataset.motion, 'active');
    assert.equal(h.tag.dataset.pending, 'true');
    h.sync({ desired_state: 0, reported_state: 0, availability_key: 'online' });
    assert.equal(h.visual.dataset.motion, 'inactive');
    assert.equal(h.tag.dataset.pending, 'false');
    assert.equal(h.tag.dataset.state, 'off');
});

for (const availability of ['offline', 'stale', 'unknown']) {
    test(`last reported ON cannot animate a device whose availability is ${availability}`, () => {
        const h = motionHarness();
        h.sync({ desired_state: 1, reported_state: 1, availability_key: availability });
        assert.equal(h.visual.dataset.motion, 'inactive');
    });
}

test('an empty initial snapshot is unknown rather than a fabricated pending command', () => {
    const h = motionHarness();
    h.sync({ desired_state: 0, reported_state: null, desired_changed_at: null, availability_key: 'unknown' });
    assert.equal(h.visual.dataset.motion, 'inactive');
    assert.equal(h.tag.dataset.pending, 'false');
    h.sync(undefined);
    assert.equal(h.tag.dataset.state, 'unknown');
});

test('actual SCADA script rejects an adversarial Location without leaking its media bearer', async () => {
    const h = harness({ location: 'https://evil.invalid/steal' });
    await h.connect();
    assert.equal(h.calls.some(c => c.url.startsWith('https://evil.invalid')), false);
    assert.equal(h.calls.filter(c => c.options.method === 'DELETE').length, 1); // API close only
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara apagada');
});

test('track negotiation does not report LIVE until the video starts playing', async () => {
    const h = harness();
    await h.connect();
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara apagada');
    h.elements.get('cameraStream').onplaying();
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara encendida');
    await h.close();
    assert.equal(h.elements.get('cameraStream').srcObject, null);
    assert.equal(h.calls.find(c => c.url === origin + '/resource/1').options.redirect, 'error');
});

test('page exit before API response closes the late session without opening a peer/media request', async () => {
    const apiGate = deferred(), h = harness({ apiGate });
    const connecting = h.connect();
    await h.close();
    apiGate.resolve();
    await connecting;
    assert.equal(h.calls.some(c => c.url.startsWith(origin)), false);
    assert.equal(h.calls.at(-1).url, '/scada/camera-sessions/' + uuid);
});

test('page exit during WHEP POST deletes the confined late resource without restoring video', async () => {
    const mediaGate = deferred(), h = harness({ mediaGate });
    const connecting = h.connect();
    while (!h.calls.some(c => c.url === session.playback_url)) await new Promise(r => setImmediate(r));
    await h.close();
    mediaGate.resolve();
    await connecting;
    assert.equal(h.elements.get('cameraStream').srcObject, null);
    assert.equal(h.calls.filter(c => c.url === origin + '/resource/1' && c.options.method === 'DELETE').length, 1);
});
