import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import * as cameraMediaSecurity from '../../resources/js/camera-media-security.js';

// Execute the actual entry body with a native module namespace, like Vite dev.
// A production bundle turns that namespace into a plain object and masked this bug.
const entry = readFileSync(new URL('../../resources/js/app.js', import.meta.url), 'utf8')
    .replace(/^import .+;\r?$/gm, '');

for (const readyState of ['loading', 'complete']) {
    test(`native ESM camera exports do not abort menus and theme at ${readyState}`, () => {
        let alpineStarted = false;
        let themeStarted = false;
        let alertsStarted = false;
        const handlers = new Map();
        const context = {
            window: {}, cameraMediaSecurity,
            Alpine: { start() { alpineStarted = true; } },
            initializeThemeToggle() { themeStarted = true; },
            initializeAlertBadge() { alertsStarted = true; },
            document: {
                readyState, getElementById() { return null; }, querySelectorAll() { return []; },
                addEventListener(name, handler) { handlers.set(name, handler); },
            },
        };
        assert.doesNotThrow(() => runInNewContext(entry, context));
        if (readyState === 'loading') handlers.get('DOMContentLoaded')();
        assert.equal(alpineStarted, true);
        assert.equal(themeStarted, true);
        assert.equal(alertsStarted, true);
        assert.equal(Object.isFrozen(context.window.HydroBoxCameraMedia), true);
        for (const [key, value] of Object.entries(cameraMediaSecurity)) {
            assert.equal(context.window.HydroBoxCameraMedia[key], value);
        }
        assert.throws(() => { context.window.HydroBoxCameraMedia.mediaFetch = () => {}; }, TypeError);
    });
}
