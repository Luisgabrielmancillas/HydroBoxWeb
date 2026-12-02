// Authenticated media boundary. No redirects, ambient cookies, logs or storage.
const MAX_SDP_BYTES = 65536;

function httpsUrl(value, base) {
    if (typeof value !== 'string' || !value || value.length > 2048
        || /[\u0000-\u0020\u007f\\]/.test(value)) throw new Error('camera_invalid_url');
    const url = new URL(value, base);
    if (url.protocol !== 'https:' || !url.hostname || url.username || url.password
        || url.search || url.hash) throw new Error('camera_invalid_url');
    return url;
}

export function relayOrigin(value) {
    return httpsUrl(value).origin;
}

export function mediaUrl(value, expectedOrigin, base) {
    const url = httpsUrl(value, base);
    if (url.origin !== relayOrigin(expectedOrigin)) throw new Error('camera_origin_denied');
    return url.href;
}

export async function mediaFetch(url, token, expectedOrigin, options = {}, fetcher = globalThis.fetch) {
    const target = mediaUrl(url, expectedOrigin);
    if (typeof token !== 'string' || token.length < 32 || token.length > 8192
        || /[^\x21-\x7e]/.test(token)) throw new Error('camera_invalid_token');
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 10000);
    try {
        return await fetcher(target, {
            ...options,
            headers: { ...options.headers, Authorization: `Bearer ${token}` },
            credentials: 'omit', redirect: 'error', referrerPolicy: 'no-referrer',
            cache: 'no-store', signal: controller.signal,
        });
    } finally {
        clearTimeout(timer);
    }
}

export async function readSdp(response) {
    if (response.status !== 201
        || response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== 'application/sdp'
        || !response.body) throw new Error('camera_invalid_response');
    const reader = response.body.getReader();
    const decoder = new TextDecoder('utf-8', { fatal: true });
    let bytes = 0, text = '';
    let expired = false;
    const timeout = setTimeout(() => { expired = true; void reader.cancel().catch(() => {}); }, 10000);
    try {
        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            bytes += value.byteLength;
            if (bytes > MAX_SDP_BYTES) throw new Error('camera_response_too_large');
            text += decoder.decode(value, { stream: true });
        }
        if (expired) throw new Error('camera_response_timeout');
        text += decoder.decode();
        if (!text.startsWith('v=0') || !text.includes('m=video ')) throw new Error('camera_invalid_sdp');
        return text;
    } finally {
        clearTimeout(timeout);
        await reader.cancel().catch(() => {});
        reader.releaseLock();
    }
}
