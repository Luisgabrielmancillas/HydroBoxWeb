// One handler covers desktop and compact navigation, including late module loads.
export function initializeThemeToggle() {
    const sync = () => {
        const dark = document.documentElement.classList.contains('dark');
        document.querySelectorAll('[data-theme-toggle]').forEach(button => {
            button.querySelector('[data-theme-sun]')?.classList.toggle('hidden', dark);
            button.querySelector('[data-theme-moon]')?.classList.toggle('hidden', !dark);
            button.setAttribute('aria-pressed', String(dark));
        });
    };

    sync();
    document.addEventListener('click', event => {
        if (!event.target.closest('[data-theme-toggle]')) return;
        const dark = document.documentElement.classList.toggle('dark');
        // The current page remains usable even if persistence is unavailable.
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch {}
        sync();
    });
}
