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

test('actual SCADA script rejects an adversarial Location without leaking its media bearer', async () => {
    const h = harness({ location: 'https://evil.invalid/steal' });
    await h.connect();
    assert.equal(h.calls.some(c => c.url.startsWith('https://evil.invalid')), false);
    assert.equal(h.calls.filter(c => c.options.method === 'DELETE').length, 1); // API close only
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara: Off');
});

test('track negotiation does not report LIVE until the video starts playing', async () => {
    const h = harness();
    await h.connect();
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara: Off');
    h.elements.get('cameraStream').onplaying();
    assert.equal(h.elements.get('cameraText').textContent, 'Cámara: On');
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
