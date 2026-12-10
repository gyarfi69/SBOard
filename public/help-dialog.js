const helpDialog = document.querySelector('[data-help-dialog]');

if (helpDialog && typeof helpDialog.showModal === 'function') {
    const heading = helpDialog.querySelector('h2');
    const status = helpDialog.querySelector('[data-help-status]');
    const content = helpDialog.querySelector('[data-help-content]');
    let active;

    document.addEventListener('click', async (event) => {
        const link = event.target.closest('a[data-help-article]');
        if (!link || helpDialog.open || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();

        const request = new AbortController();
        active = { request, link };
        heading.textContent = 'Súgó';
        status.classList.remove('notice', 'error');
        status.textContent = 'A súgócikk betöltése…';
        content.replaceChildren();
        helpDialog.showModal();
        helpDialog.scrollTop = 0;

        try {
            const response = await fetch(link.href, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok || response.redirected) throw new Error();
            const article = await response.json();
            if (request.signal.aborted) return;
            heading.textContent = article.title;
            content.replaceChildren(...article.paragraphs.map((text) => {
                const paragraph = document.createElement('p');
                paragraph.textContent = text;
                return paragraph;
            }));
            status.textContent = '';
            heading.focus({ preventScroll: true });
        } catch {
            if (request.signal.aborted) return;
            status.classList.add('notice', 'error');
            status.textContent = 'A súgócikket nem sikerült betölteni. Zárd be az ablakot, és próbáld újra.';
        }
    });

    helpDialog.addEventListener('close', () => {
        active?.request.abort();
        if (active && !active.link.isConnected) {
            const replacement = Array.from(document.querySelectorAll('a[data-help-article]'))
                .find((link) => link.href === active.link.href);
            replacement?.focus({ preventScroll: true });
        } else {
            active?.link.focus({ preventScroll: true });
        }
        active = null;
    });
}
