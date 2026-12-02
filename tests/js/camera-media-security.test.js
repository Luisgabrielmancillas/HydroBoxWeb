import test from 'node:test';
import assert from 'node:assert/strict';
import { mediaUrl, relayOrigin, mediaFetch, readSdp } from '../../resources/js/camera-media-security.js';

const origin = 'https://media.example.invalid';
const endpoint = `${origin}/whep/sites/university-lab/session`;
const token = 'synthetic-media-token-for-boundary-tests';
const sdp = 'v=0\r\nm=video 9 UDP/TLS/RTP/SAVPF 96\r\n';

test('relative and absolute cleanup locations stay within the expected HTTPS origin', () => {
    assert.equal(mediaUrl('/resource/1', origin, endpoint), origin + '/resource/1');
    assert.equal(mediaUrl('child', origin, endpoint), origin + '/whep/sites/university-lab/child');
    assert.equal(relayOrigin(origin.toUpperCase() + ':443/media'), origin);
});

test('malicious locations cannot select another host scheme port userinfo or query', () => {
    for (const value of ['https://evil.invalid/a', '//evil.invalid/a', 'http://media.example.invalid/a',
        origin + ':444/a', 'https://u:p@media.example.invalid/a', '/a?token=secret', '/a#x',
        '\\evil.invalid\\a', '\n/a', '', 'data:text/html,bad']) {
        assert.throws(() => mediaUrl(value, origin, endpoint), undefined, value);
    }
});

test('fetch guard blocks unsafe destinations before sending any bearer', async () => {
    let calls = 0;
    const fetcher = async () => { calls++; };
    for (const url of ['https://evil.invalid/a', 'http://media.example.invalid/a']) {
        await assert.rejects(mediaFetch(url, token, origin, { method: 'DELETE' }, fetcher));
    }
    assert.equal(calls, 0);
});

test('POST and DELETE never inherit cookies follow redirects or send a referrer', async () => {
    for (const method of ['POST', 'DELETE']) {
        let received;
        await mediaFetch(endpoint, token, origin, { method, redirect: 'follow', credentials: 'include' },
            async (url, options) => { received = options; return new Response(null, { status: 204 }); });
        assert.equal(received.redirect, 'error');
        assert.equal(received.credentials, 'omit');
        assert.equal(received.referrerPolicy, 'no-referrer');
        assert.equal(received.headers.Authorization, `Bearer ${token}`);
        assert.equal(received.cache, 'no-store');
    }
});

test('invalid tokens are rejected before transport', async () => {
    let called = false;
    for (const value of ['short', token + '\r\nX-Injected: yes', token + ' ']) {
        await assert.rejects(mediaFetch(endpoint, value, origin, {}, async () => { called = true; }));
    }
    assert.equal(called, false);
});

test('valid bounded SDP is decoded without trusting a generic 200 response', async () => {
    assert.equal(await readSdp(new Response(sdp, { status: 201, headers: { 'Content-Type': 'application/sdp' } })), sdp);
    await assert.rejects(readSdp(new Response(sdp, { status: 200, headers: { 'Content-Type': 'application/sdp' } })));
});

test('HTML malformed SDP and oversized bodies fail closed', async () => {
    for (const [body, content] of [['bad', 'application/sdp'], [sdp, 'text/html'],
        [sdp + 'x'.repeat(65536), 'application/sdp']]) {
        await assert.rejects(readSdp(new Response(body, { status: 201, headers: { 'Content-Type': content } })));
    }
});

test('network deadline aborts media requests instead of following a late response', async () => {
    const timeout = globalThis.setTimeout, clear = globalThis.clearTimeout;
    globalThis.setTimeout = callback => { queueMicrotask(callback); return 1; };
    globalThis.clearTimeout = () => {};
    try {
        await assert.rejects(mediaFetch(endpoint, token, origin, {}, async (url, options) =>
            new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(new Error('aborted'))))));
    } finally { globalThis.setTimeout = timeout; globalThis.clearTimeout = clear; }
});

test('partial but plausible SDP is not accepted after its stream deadline', async () => {
    const timeout = globalThis.setTimeout, clear = globalThis.clearTimeout;
    globalThis.setTimeout = callback => { queueMicrotask(callback); return 1; };
    globalThis.clearTimeout = () => {};
    try {
        const stream = new ReadableStream({ start(controller) { controller.enqueue(new TextEncoder().encode(sdp)); } });
        await assert.rejects(readSdp(new Response(stream, { status: 201, headers: { 'Content-Type': 'application/sdp' } })),
            /camera_response_timeout/);
    } finally { globalThis.setTimeout = timeout; globalThis.clearTimeout = clear; }
});
