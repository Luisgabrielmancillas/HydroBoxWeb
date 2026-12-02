const chat = document.querySelector('[data-hb-chat]');

if (chat) {
    const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('es');
    const search = chat.querySelector('[data-chat-search]');
    search?.addEventListener('input', () => {
        const term = normalize(search.value.trim());
        let found = false;
        for (const contact of chat.querySelectorAll('[data-chat-name]')) {
            contact.hidden = !normalize(contact.dataset.chatName).includes(term);
            found ||= !contact.hidden;
        }
        chat.querySelector('[data-chat-no-match]').hidden = found;
    });

    const file = chat.querySelector('[data-chat-file]');
    file?.addEventListener('change', () => {
        const selected = chat.querySelector('[data-chat-file-name]');
        selected.textContent = file.files[0]?.name ?? '';
        selected.hidden = !selected.textContent;
    });

    const log = chat.querySelector('[data-chat-log]');
    if (log) {
        const base = new URL(log.dataset.chatLog);
        const status = chat.querySelector('[data-chat-status]');
        let page = new URL(base);
        let pending = false;
        let lastHtml = '';

        async function refresh(target = page) {
            if (pending || document.hidden) return;
            pending = true;
            try {
                const response = await fetch(target, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok || response.redirected) throw new Error('chat');
                const html = await response.text();
                const changingPage = page.href !== target.href;
                if (html !== lastHtml || changingPage) {
                    const atBottom = !lastHtml || log.scrollHeight - log.scrollTop - log.clientHeight < 48;
                    const scroll = log.scrollTop;
                    log.innerHTML = html;
                    log.scrollTop = changingPage ? 0 : atBottom ? log.scrollHeight : scroll;
                    lastHtml = html;
                }
                page = target;
                status.hidden = true;
            } catch {
                status.textContent = 'No se pudo actualizar la conversación. El chat volverá a intentarlo.';
                status.hidden = false;
            } finally {
                pending = false;
            }
        }

        log.addEventListener('click', (event) => {
            const button = event.target.closest('[data-chat-page]');
            if (button) refresh(new URL(button.dataset.chatPage));
        });
        log.addEventListener('submit', (event) => {
            if (event.target.matches('[data-chat-delete]') && !window.confirm('¿Eliminar este mensaje para ambos participantes?')) {
                event.preventDefault();
            }
        });
        document.addEventListener('visibilitychange', () => refresh());
        setInterval(() => { if (page.href === base.href) refresh(); }, 6000);
        refresh();
    }
}
