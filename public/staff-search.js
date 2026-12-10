for (const directory of document.querySelectorAll('[data-staff-directory]')) {
    const form = directory.querySelector('[data-staff-search]');
    const filterForm = form ?? directory.querySelector('[data-staff-filter-form]');
    const input = form?.querySelector('input[type="search"]');
    const role = form?.querySelector('select');
    const status = directory.querySelector('[data-staff-search-status]');
    const chart = directory.querySelector('[data-workload-chart]');
    const selector = `[data-staff-directory="${CSS.escape(directory.dataset.staffDirectory)}"]`;
    let results = directory.querySelector('[data-staff-search-results]');
    let applied = [input?.value ?? '', role?.value ?? ''].join('|');
    let pending;
    let delay;

    function applySearch(url) {
        const term = input.value.trim();
        if ([...term].length >= 3) url.searchParams.set(input.name, term);
        else url.searchParams.delete(input.name);
        if (role.value) url.searchParams.set(role.name, role.value);
        else url.searchParams.delete(role.name);
        return [url.searchParams.get(input.name) ?? '', role.value].join('|');
    }

    async function update(url, key, trigger) {
        clearTimeout(delay);
        pending?.abort();
        const request = new AbortController();
        pending = request;
        results.setAttribute('aria-busy', 'true');
        const chartFilter = trigger?.matches('[data-load-filter], [data-load-filter-reset]');
        status.textContent = chartFilter ? 'Terhelési csoport betöltése…' : (trigger ? 'Rendezés…' : 'Keresés…');
        try {
            const response = await fetch(url, { signal: request.signal });
            if (!response.ok || response.redirected) throw new Error();
            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
            const incoming = fresh.querySelector(selector);
            const replacement = incoming?.querySelector('[data-staff-search-results]');
            if (!replacement) throw new Error();
            if (request.signal.aborted) return;

            const scrollOffsets = Array.from(results.querySelectorAll('.table-scroll'), (table) => table.scrollLeft);
            const focused = document.activeElement;
            const oldSorts = Array.from(results.querySelectorAll('[data-staff-sort]'));
            const focusedSort = oldSorts.indexOf(focused);
            const resetFocused = focused.matches('[data-staff-sort-reset]');
            const focusedGroup = focused.dataset.loadFilter
                ?? (focused.matches('[data-load-filter-reset]') ? new URL(location.href).searchParams.get('load_group') : null);

            if (chart) {
                const incomingChart = incoming.querySelector('[data-workload-chart]');
                chart.dataset.loadActive = incomingChart.dataset.loadActive;
                const center = chart.querySelector('[data-load-center]');
                if (center) {
                    const incomingCenter = incomingChart.querySelector('[data-load-center]');
                    center.querySelector('strong').textContent = incomingCenter.querySelector('strong').textContent;
                    const label = center.querySelector('[data-load-center-label]');
                    const incomingLabel = incomingCenter.querySelector('[data-load-center-label]');
                    label.textContent = incomingLabel.textContent;
                    label.hidden = incomingLabel.hidden;
                    const ratio = center.querySelector('[data-load-center-ratio]');
                    const incomingRatio = incomingCenter.querySelector('[data-load-center-ratio]');
                    ratio.textContent = incomingRatio.textContent;
                    ratio.hidden = incomingRatio.hidden;
                }
                chart.querySelectorAll('[data-load-slice]').forEach((slice) => {
                    slice.toggleAttribute('data-load-selected', slice.dataset.loadSlice === chart.dataset.loadActive);
                });
                chart.querySelectorAll('[data-load-filter]').forEach((link) => {
                    const replacement = incomingChart.querySelector(`[data-load-filter="${CSS.escape(link.dataset.loadFilter)}"]`);
                    if (!replacement) return;
                    link.setAttribute('href', replacement.getAttribute('href'));
                    link.toggleAttribute('aria-current', replacement.hasAttribute('aria-current'));
                    if (replacement.hasAttribute('aria-current')) link.setAttribute('aria-current', 'true');
                });
            }
            results.replaceWith(replacement);
            results = replacement;
            results.querySelectorAll('.table-scroll').forEach((table, index) => {
                table.scrollLeft = scrollOffsets[index] ?? 0;
            });
            if (focusedSort >= 0 || resetFocused) {
                const newSorts = results.querySelectorAll('[data-staff-sort]');
                (newSorts[focusedSort] ?? results.querySelector('[data-staff-sort="name"]'))?.focus({ preventScroll: true });
            }
            if (focusedGroup) {
                chart?.querySelector(`[data-load-filter="${CSS.escape(focusedGroup)}"]`)?.focus({ preventScroll: true });
            }
            if (filterForm) {
                const incomingForm = incoming.querySelector('[data-staff-search], [data-staff-filter-form]');
                filterForm.querySelectorAll('input[type="hidden"]').forEach((field) => field.remove());
                filterForm.prepend(...incomingForm.querySelectorAll('input[type="hidden"]'));
            }
            if (url.searchParams.get('section') === 'hours') {
                for (const periodSelector of ['[data-roster-period-tabs]', '[data-roster-period-controls]']) {
                    document.querySelector(periodSelector)?.replaceWith(fresh.querySelector(periodSelector));
                }
            }
            applied = key;
            url.hash = location.hash;
            history.replaceState(history.state, '', url);
            if (chartFilter) {
                const total = results.querySelector('[data-table-page-summary]').dataset.total;
                status.textContent = url.searchParams.has('load_group') ? `${total} munkatárs a kiválasztott csoportban.` : 'Minden terhelési csoport látható.';
            } else if (trigger) {
                status.textContent = trigger.hasAttribute('data-staff-sort-reset') ? 'Rendezés törölve.' : 'Rendezés frissítve.';
            } else {
                const total = results.querySelector('[data-table-page-summary]').dataset.total;
                status.textContent = key !== '|' ? `${total} találat.` : 'A teljes lista látható.';
            }
        } catch {
            if (!request.signal.aborted) status.textContent = 'A táblázatot nem sikerült frissíteni. Próbáld újra.';
        } finally {
            if (pending === request) {
                results.removeAttribute('aria-busy');
                pending = null;
            }
        }
    }

    directory.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        let trigger = event.target.closest('a[data-staff-sort], a[data-staff-sort-reset], a[data-load-filter], a[data-load-filter-reset]');
        const slice = event.target.closest('[data-load-slice]');
        if (slice) {
            trigger = chart?.querySelector(`[data-load-filter="${CSS.escape(slice.dataset.loadSlice)}"]`);
            chart.querySelector('[data-load-tooltip]').hidden = true;
            trigger?.focus({ preventScroll: true });
        }
        if (!trigger) return;
        event.preventDefault();
        const url = new URL(trigger.href);
        const key = form ? applySearch(url) : applied;
        update(url, key, trigger);
    });

    directory.addEventListener('pointerover', (event) => {
        const slice = event.target.closest('[data-load-slice]');
        if (!slice) return;
        const tooltip = slice.closest('[data-load-ring]').querySelector('[data-load-tooltip]');
        tooltip.textContent = slice.dataset.loadDescription;
        tooltip.hidden = false;
    });
    directory.addEventListener('pointerout', (event) => {
        const slice = event.target.closest('[data-load-slice]');
        if (slice) slice.closest('[data-load-ring]').querySelector('[data-load-tooltip]').hidden = true;
    });

    if (form) {
        function refresh() {
            const url = new URL(form.action);
            url.search = new URLSearchParams(new FormData(form));
            const key = applySearch(url);
            if (key === applied) {
                pending?.abort();
                results.removeAttribute('aria-busy');
                status.textContent = '';
                return;
            }
            update(url, key);
        }

        input.addEventListener('input', (event) => {
            if (event.isComposing) return;
            clearTimeout(delay);
            pending?.abort();
            delay = setTimeout(refresh, 250);
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            clearTimeout(delay);
            refresh();
        });
        role.addEventListener('change', () => {
            clearTimeout(delay);
            refresh();
        });
    }
}
