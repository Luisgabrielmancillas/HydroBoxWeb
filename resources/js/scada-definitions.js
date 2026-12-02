const selector = '[data-scada-definition-list]';
const list = document.querySelector(selector);
const calendarForm = document.querySelector('[data-scada-calendar-form]');

if (calendarForm) {
    for (const kind of ['action', 'schedule']) {
        const select = calendarForm.querySelector(`[data-${kind}-kind]`);
        const fields = calendarForm.querySelectorAll(`[data-for-${kind}]`);
        const showRelevant = () => {
            for (const field of fields) {
                const visible = field.getAttribute(`data-for-${kind}`).split(' ').includes(select.value);
                field.classList.toggle('hidden', !visible);
                field.querySelectorAll('input, select').forEach(control => { control.disabled = !visible; });
            }
        };
        select.addEventListener('change', showRelevant);
        showRelevant();
    }
}

if (list) {
    let reading = false;
    const canRefresh = () => !document.hidden && !list.contains(document.activeElement) && !list.querySelector('details[open]');

    const refresh = async () => {
        if (reading || !canRefresh()) return;
        reading = true;
        try {
            const response = await fetch(location.href, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
            if (!response.ok || response.redirected) return;
            const updated = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector(selector);
            if (updated && canRefresh() && updated.innerHTML !== list.innerHTML) {
                list.replaceChildren(...updated.childNodes);
            }
        } catch {
            // Keep the current list visible during temporary communication failures.
        } finally {
            reading = false;
        }
    };

    document.addEventListener('visibilitychange', refresh);
    setInterval(refresh, 15000);
}
