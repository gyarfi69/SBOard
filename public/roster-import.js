const upload = document.getElementById('roster-import-form');
const result = document.querySelector('[data-import-result]');
const error = document.querySelector('[data-import-error]');
const progress = document.querySelector('[data-import-progress]');
const handoffDialog = document.querySelector('[data-import-handoff-dialog]');
const handoffForm = handoffDialog?.querySelector('[data-import-handoff-form]');
const handoffError = handoffDialog?.querySelector('[data-import-handoff-error]');
const removeHandoff = handoffDialog?.querySelector('[data-import-handoff-remove]');
let openedCell;
let storedTrigger;

if (upload && result) {
    function enableDirectoryControls() {
        const bulk = result.querySelector('[data-directory-select-all]');
        if (bulk) bulk.hidden = false;
    }

    enableDirectoryControls();
    for (const name of ['month', 'workbook']) {
        upload.elements.namedItem(name).addEventListener('change', () => {
            result.replaceChildren();
            upload.elements.namedItem('workbook').required = true;
            error.hidden = true;
        });
    }

    async function refreshPreview(body, errorTarget, focusSummary = true) {
        if (upload.getAttribute('aria-busy') === 'true') return false;
        body.set('review_data', JSON.stringify(body.getAll('review[]')));
        body.delete('review[]');
        const controls = [...upload.elements, ...result.querySelectorAll('button, select'), ...handoffDialog.querySelectorAll('button, select, input')]
            .filter((control) => !control.disabled);
        controls.forEach((control) => { control.disabled = true; });
        upload.setAttribute('aria-busy', 'true');
        errorTarget.hidden = true;
        progress.textContent = 'Előnézet készítése…';
        try {
            const response = await fetch(upload.action, { method: 'POST', headers: { Accept: 'application/json' }, body });
            if (response.status === 422 && response.headers.get('Content-Type')?.includes('application/json')) {
                const details = await response.json();
                throw new Error(Object.values(details.errors ?? {}).flat().join(' ') || details.message);
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!response.ok) {
                const message = page.querySelector('[data-import-error]:not([hidden])')?.textContent.trim();
                throw new Error(message || 'Az előnézet nem készíthető el. Ellenőrizd a munkafüzetet és a bejelentkezést.');
            }

            const preview = page.querySelector('[data-import-result]');
            if (!preview?.querySelector('[data-import-summary]')) throw new Error('Az előnézet nem elérhető. Ellenőrizd a bejelentkezést.');
            result.replaceChildren(...preview.childNodes);
            enableDirectoryControls();
            const savedSource = !!upload.elements.namedItem('draft_source');
            upload.elements.namedItem('workbook').required = !savedSource;
            if (savedSource) upload.elements.namedItem('workbook').value = '';
            if (body.get('intent') === 'directory') result.querySelector('#import-directory').focus();
            else if (body.get('intent') === 'check') result.querySelector('#import-final-review').focus();
            else if (focusSummary) result.querySelector('[data-import-summary]').focus();
            return true;
        } catch (failure) {
            errorTarget.textContent = failure.message;
            errorTarget.hidden = false;
            return false;
        } finally {
            progress.textContent = '';
            upload.removeAttribute('aria-busy');
            controls.forEach((control) => { control.disabled = false; });
        }
    }

    upload.addEventListener('submit', (event) => {
        event.preventDefault();
        refreshPreview(new FormData(upload, event.submitter), error);
    });

    result.addEventListener('change', (event) => {
        if (event.target.matches('[data-import-comparison-filter]')) {
            const filter = event.target.value;
            const rows = [...result.querySelectorAll('[data-import-comparison-state]')];
            rows.forEach((row) => {
                row.hidden = filter === 'conflict' ? !row.hasAttribute('data-import-comparison-conflict')
                    : filter !== 'all' && row.dataset.importComparisonState !== filter;
            });
            result.querySelectorAll('[data-import-comparison-group]').forEach((group) => {
                group.hidden = !group.querySelector('[data-import-comparison-state]:not([hidden])');
            });
            result.querySelector('[data-import-comparison-empty]').hidden = rows.some((row) => !row.hidden);
        }
        if (event.target.matches('input[name="review[]"]')) {
            const count = result.querySelectorAll('input[name="review[]"]:checked').length;
            result.querySelector('[data-import-review-count]').textContent = 'Kijelölve: '+count;
            result.querySelector('[data-final-review-stale]').hidden = false;
            result.querySelector('[data-final-review-result]').hidden = true;
        }
        if (event.target.matches('[data-import-handoff-cell]')) {
            result.querySelector('[data-import-handoff-open=""]').disabled = !event.target.value;
        }
    });

    result.addEventListener('click', (event) => {
        if (event.target.closest('[data-directory-select-all]')) {
            for (const match of result.querySelectorAll('[data-directory-match]')) match.checked = true;
            const submit = result.querySelector('button[value="directory"]');
            upload.requestSubmit(submit);
            return;
        }

        const button = event.target.closest('[data-import-handoff-open]');
        if (!button || handoffDialog.open) return;
        const picker = result.querySelector('[data-import-handoff-cell]');
        const option = Array.from(picker.options).find((item) => item.value === (button.dataset.importHandoffOpen || picker.value));
        if (!option?.value) return;

        storedTrigger = button;
        openedCell = option.value;
        const saved = JSON.parse(upload.elements.namedItem('split_data').value)[openedCell];
        const fields = handoffForm.querySelector('[data-import-handoff-fields]');
        const template = result.querySelector('[data-import-handoff-part]');
        fields.replaceChildren();
        [saved?.[0] ?? { from: option.dataset.start }, saved?.[1] ?? { until: option.dataset.end }].forEach((part, index) => {
            const row = template.content.cloneNode(true);
            row.querySelector('legend').textContent = index === 0 ? 'Első idősáv' : 'Második idősáv';
            for (const key of ['person', 'from', 'until']) {
                row.querySelector('[name="'+key+'"]').value = part[key] ?? '';
            }
            fields.append(row);
        });
        handoffDialog.querySelector('[data-import-handoff-context]').textContent = [openedCell, option.dataset.context, option.dataset.raw].filter(Boolean).join(' · ');
        handoffError.hidden = true;
        removeHandoff.hidden = !saved;
        handoffDialog.showModal();
        fields.querySelector('select').focus();
    });

    handoffDialog.querySelector('[data-import-handoff-close]').addEventListener('click', () => handoffDialog.close());
    handoffDialog.addEventListener('cancel', (event) => {
        if (upload.getAttribute('aria-busy') === 'true') event.preventDefault();
    });
    handoffDialog.addEventListener('close', () => {
        if (storedTrigger?.isConnected) storedTrigger.focus();
        else result.querySelector('[data-import-summary]')?.focus();
    });

    async function applyHandoff(parts) {
        const body = new FormData(upload);
        const selections = JSON.parse(body.get('split_data'));
        if (parts) selections[openedCell] = parts;
        else delete selections[openedCell];
        body.set('split_data', JSON.stringify(selections));
        if (await refreshPreview(body, handoffError, false)) {
            const picker = result.querySelector('[data-import-handoff-cell]');
            if (picker) {
                picker.value = openedCell;
                picker.dispatchEvent(new Event('change', { bubbles: true }));
                storedTrigger = result.querySelector('[data-import-handoff-open=""]');
            }
            handoffDialog.close();
        }
    }

    handoffForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const parts = Array.from(handoffForm.querySelectorAll('fieldset'), (row) =>
            Object.fromEntries(Array.from(row.querySelectorAll('[name]'), (input) => [input.name, input.value])));
        applyHandoff(parts);
    });
    removeHandoff.addEventListener('click', () => applyHandoff(null));
}
