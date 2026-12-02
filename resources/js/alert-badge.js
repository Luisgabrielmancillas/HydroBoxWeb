export function initializeAlertBadge() {
    const links = [...document.querySelectorAll('[data-alert-count-url]')];
    if (!links.length) return;

    let loading = false;
    async function refresh() {
        if (document.hidden || loading) return;
        loading = true;

        let count = 0;
        try {
            const response = await fetch(links[0].dataset.alertCountUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: AbortSignal.timeout(10000),
            });
            if (response.ok) {
                const data = await response.json();
                if (Number.isSafeInteger(data?.open) && data.open > 0) count = data.open;
            }
        } catch {
            // Keep the Alertas link available when the count cannot be refreshed.
        } finally {
            loading = false;
        }

        for (const link of links) {
            const badge = link.querySelector('[data-alert-badge]');
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.classList.toggle('hidden', count === 0);
            link.setAttribute('aria-label', count > 0 ? `Alertas (${count} ${count === 1 ? 'abierta' : 'abiertas'})` : 'Alertas');
        }
    }

    refresh();
    window.setInterval(refresh, 45000);
    window.addEventListener('pageshow', refresh);
    document.addEventListener('visibilitychange', refresh);
}
