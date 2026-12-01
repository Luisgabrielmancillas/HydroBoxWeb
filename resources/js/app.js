import './bootstrap';

import Alpine from 'alpinejs';
import * as cameraMediaSecurity from './camera-media-security';
import { initializeThemeToggle } from './theme-toggle';
import { initializeAlertBadge } from './alert-badge';
import './scada-definitions';

// A native ES module namespace cannot be frozen (Vite dev serves native ESM).
// Freeze a plain copy so camera helpers stay immutable without aborting the UI.
window.HydroBoxCameraMedia = Object.freeze({ ...cameraMediaSecurity });

window.Alpine = Alpine;

Alpine.start();


// Año en footer (opcional)
document.getElementById('y') && (document.getElementById('y').textContent = new Date().getFullYear());

function initializeLayout() {
    initializeThemeToggle();
    initializeAlertBadge();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeLayout, { once: true });
} else {
    initializeLayout();
}

(function () {
const btn = document.getElementById('scrollTopBtn');
if (!btn) return;

btn.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
});
})();

(function () {
const links = document.querySelectorAll('a[data-scroll]');
links.forEach(link => {
    link.addEventListener('click', (e) => {
    const sel = link.getAttribute('data-scroll');
    const target = document.querySelector(sel);
    if (!target) return;

    e.preventDefault(); // evita que se cambie el hash
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });

    // Si había hash previo, lo limpiamos sin recargar
    if (location.hash) {
        history.replaceState(null, '', location.pathname + location.search);
    }
    });
});
})();
