function openLinkedShift() {
    const shift = document.getElementById(location.hash.slice(1));
    if (shift?.matches('details[data-shift]')) {
        shift.open = true;
        shift.querySelector('summary').focus();
    }
}

window.addEventListener('hashchange', openLinkedShift);
openLinkedShift();

let draggedShift;

function initializePlanner(root) {
    root.querySelectorAll('[data-positions-editor]').forEach((editor) => {
        const rows = editor.querySelector('[data-position-rows]');
        const add = editor.querySelector('[data-position-add]');
        const template = editor.querySelector('[data-position-template]');
        let index = 0;
        const assignIndex = (row) => {
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace(/positions\[[^\]]+\]/, `positions[${index}]`);
            });
            row.querySelector('[data-position-remove]').hidden = false;
            index++;
        };
        Array.from(rows.children).forEach(assignIndex);
        const update = () => { add.disabled = rows.childElementCount >= 32; };
        add.hidden = false;
        add.addEventListener('click', () => {
            if (add.disabled) return;
            const row = template.content.firstElementChild.cloneNode(true);
            assignIndex(row);
            rows.append(row);
            row.querySelector('input').focus();
            update();
        });
        rows.addEventListener('click', (event) => {
            const button = event.target.closest('[data-position-remove]');
            if (!button) return;
            const row = button.closest('[data-position-row]');
            const adjacent = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            update();
            (adjacent?.querySelector('input') || add).focus();
        });
        update();
    });

    root.querySelectorAll('.grip').forEach((handle) => {
        handle.addEventListener('dragstart', (event) => {
            draggedShift = handle.closest('[data-shift]');
            event.dataTransfer.setData('text/plain', draggedShift.dataset.shift);
            event.dataTransfer.effectAllowed = 'move';
        });
        handle.addEventListener('dragend', () => {
            draggedShift = null;
            document.querySelectorAll('.drop-target').forEach((day) => day.classList.remove('drop-target'));
        });
    });

    root.querySelectorAll('[data-day]').forEach((day) => {
        day.addEventListener('dragover', (event) => {
            if (!draggedShift) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            day.classList.add('drop-target');
        });
        day.addEventListener('dragleave', (event) => {
            if (!day.contains(event.relatedTarget)) day.classList.remove('drop-target');
        });
        day.addEventListener('drop', (event) => {
            if (!draggedShift) return;
            event.preventDefault();
            day.classList.remove('drop-target');
            const form = draggedShift.querySelector('.move-form');
            const date = form.elements.namedItem('date');
            if (date.value === day.dataset.day) return;
            date.value = day.dataset.day;
            form.requestSubmit();
        });
    });

    root.querySelectorAll('[data-time-segments]').forEach((form) => {
        const list = form.querySelector('[data-segment-rows]');
        const add = form.querySelector('[data-add-segment]');
        const template = form.querySelector('[data-segment-template]');
        let index = list.children.length;

        const refresh = () => {
            add.disabled = list.children.length >= 24;
            list.querySelectorAll('[data-remove-segment]').forEach((button) => {
                button.hidden = false;
                button.disabled = list.children.length < 2;
            });
        };

        add.hidden = false;
        add.addEventListener('click', () => {
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name]').forEach((field) => {
                field.name = field.name.replace('__INDEX__', index);
            });
            index++;
            list.append(row);
            list.lastElementChild.querySelector('select').focus();
            refresh();
        });
        list.addEventListener('click', (event) => {
            if (!event.target.matches('[data-remove-segment]') || list.children.length < 2) return;
            event.target.closest('[data-segment-row]').remove();
            add.focus();
            refresh();
        });
        refresh();
    });

    root.querySelectorAll('[data-competency-editor]').forEach((editor) => {
        const list = editor.querySelector('[data-competency-rows]');
        const add = editor.querySelector('[data-competency-add]');
        const template = editor.querySelector('[data-competency-template]');
        let index = list.children.length;

        const refresh = () => {
            add.disabled = list.children.length >= 100;
            list.querySelectorAll('[data-competency-remove]').forEach((button) => {
                button.hidden = false;
            });
        };

        add.hidden = false;
        add.addEventListener('click', () => {
            const row = template.content.cloneNode(true);
            row.querySelectorAll('[name]').forEach((input) => {
                input.name = input.name.replace('__INDEX__', index);
            });
            index++;
            list.append(row);
            list.lastElementChild.querySelector('input').focus();
            refresh();
        });
        list.addEventListener('click', (event) => {
            if (!event.target.matches('[data-competency-remove]')) return;
            const row = event.target.closest('[data-competency-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next?.querySelector('input') || add).focus();
            refresh();
        });
        refresh();
    });
}

initializePlanner(document);

const assignmentDialog = document.querySelector('[data-assignment-dialog]');
const assignmentTriggers = '[data-assignment-open], [data-presence-open]';

function enableAssignmentButtons(root) {
    if (!assignmentDialog || typeof assignmentDialog.showModal !== 'function') return;
    root.querySelectorAll(assignmentTriggers).forEach((button) => {
        button.hidden = false;
        button.nextElementSibling.hidden = true;
    });
}

const calendarPager = document.querySelector('[data-calendar-period-controls]');

if (calendarPager) {
    const status = document.querySelector('[data-calendar-period-status]');
    const form = calendarPager.querySelector('form');
    let activeRequest;

    async function showPeriod(destination) {
        activeRequest?.abort();
        const request = new AbortController();
        activeRequest = request;
        const url = new URL(location.href);
        for (const [name, value] of destination.searchParams) url.searchParams.set(name, value);
        url.hash = 'calendar-title';
        status.classList.remove('notice', 'error');
        status.textContent = 'A műszakok betöltése…';
        const current = document.querySelector('[data-calendar-period-content]');
        current.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, { signal: request.signal });
            if (!response.ok || response.redirected) throw new Error();
            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = fresh.querySelector('[data-calendar-period-content]');
            if (!updated) throw new Error();
            if (request.signal.aborted) return;
            if (assignmentDialog?.open) {
                status.classList.add('notice', 'error');
                status.textContent = 'A dátumváltáshoz zárd be a műszak szerkesztőablakát, majd próbáld újra.';
                return;
            }

            const top = calendarPager.getBoundingClientRect().top;
            const scrollOffset = current.querySelector('.calendar-scroll').scrollLeft;
            const sections = [
                '[data-roster-period-heading]',
                '[data-roster-period-tabs]',
                '[data-roster-section-nav]',
                '[data-matrix-link]',
                '[data-assignment-issue-count]',
            ];
            sections.forEach((selector) => {
                const replacement = fresh.querySelector(selector);
                if (replacement) document.querySelector(selector)?.replaceWith(replacement);
            });
            const pagers = fresh.querySelectorAll('[data-roster-period-controls]');
            document.querySelectorAll('[data-roster-period-controls]').forEach((pager, index) => {
                const links = pagers[index].querySelectorAll('a');
                pager.querySelectorAll('a').forEach((link, position) => {
                    link.setAttribute('href', links[position].getAttribute('href'));
                });
                const date = pager.querySelector('input[type="date"]');
                date.defaultValue = pagers[index].querySelector('input[type="date"]').value;
                date.value = date.defaultValue;
            });
            const shiftDates = '[data-new-shift] input[type="datetime-local"]';
            const fields = fresh.querySelectorAll(shiftDates);
            document.querySelectorAll(shiftDates).forEach((field, index) => {
                if (field.value === field.defaultValue) {
                    field.defaultValue = fields[index].value;
                    field.value = field.defaultValue;
                }
            });
            current.replaceWith(updated);
            initializePlanner(updated);
            enableAssignmentButtons(updated);
            updated.querySelector('.calendar-scroll').scrollLeft = scrollOffset;
            history.replaceState(history.state, '', url);
            window.scrollBy({ top: calendarPager.getBoundingClientRect().top - top, behavior: 'instant' });
            status.textContent = 'A műszakok frissültek.';
        } catch {
            if (request.signal.aborted) return;
            status.classList.add('notice', 'error');
            status.textContent = 'A műszakokat nem sikerült betölteni. Próbáld újra.';
        } finally {
            if (activeRequest === request) {
                current.removeAttribute('aria-busy');
                activeRequest = null;
            }
        }
    }

    calendarPager.addEventListener('click', (event) => {
        const link = event.target.closest('a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey) return;
        event.preventDefault();
        showPeriod(new URL(link.href));
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        showPeriod(url);
    });
    calendarPager.dataset.periodReady = 'true';
}

if (assignmentDialog && typeof assignmentDialog.showModal === 'function') {
    const feedback = document.querySelector('[data-assignment-feedback]');
    const dialogBody = assignmentDialog.querySelector('[data-assignment-body]');
    const dialogTitle = assignmentDialog.querySelector('h2');
    const closeButton = assignmentDialog.querySelector('[data-shift-dialog-close]');
    closeButton.addEventListener('click', () => assignmentDialog.close());
    let editor;

    enableAssignmentButtons(document);
    document.addEventListener('click', (event) => {
        const button = event.target.closest(assignmentTriggers);
        if (!button || assignmentDialog.open) return;
        const card = button.closest('[data-shift]');
        const presence = button.hasAttribute('data-presence-open');
        editor = { button, card, presence, busy: false };
        dialogTitle.textContent = presence ? 'Jelenlét és jogcím' : 'Munkatársak kijelölése';
        const summary = card.querySelector('summary');
        assignmentDialog.querySelector('[data-assignment-context]').textContent =
            [summary.querySelector('strong').textContent, ...Array.from(summary.querySelectorAll('small')).slice(0, 2).map((item) => item.textContent)].join(' · ');
        if (presence) {
            const content = button.nextElementSibling.querySelector('.presence-editors').cloneNode(true);
            const first = content.querySelector('details');
            if (content.childElementCount === 1) first.open = true;
            dialogBody.replaceChildren(content);
            initializePlanner(content);
            assignmentDialog.showModal();
            (first?.querySelector(first.open ? 'select' : 'summary') || closeButton).focus();
            return;
        }

        const form = button.nextElementSibling.querySelector('form').cloneNode(true);
        const searchLabel = form.querySelector('[data-assignment-search]');
        const search = searchLabel.querySelector('input');
        const options = Array.from(form.querySelectorAll('[data-assignment-option]'));
        searchLabel.hidden = options.length === 0;
        const cancel = form.querySelector('[data-assignment-cancel]');
        cancel.hidden = false;
        cancel.addEventListener('click', () => assignmentDialog.close());
        search.addEventListener('input', () => {
            const query = search.value.trim().toLocaleLowerCase('hu');
            options.forEach((option) => {
                option.hidden = !option.textContent.toLocaleLowerCase('hu').includes(query);
            });
            form.querySelector('[data-assignment-empty]').hidden = options.some((option) => !option.hidden);
        });
        dialogBody.replaceChildren(form);
        assignmentDialog.showModal();
        (options.length ? search : cancel).focus();
    });

    assignmentDialog.addEventListener('cancel', (event) => {
        if (editor?.busy) event.preventDefault();
    });
    assignmentDialog.addEventListener('close', () => {
        editor?.button.focus({ preventScroll: true });
        dialogBody.replaceChildren();
        editor = null;
    });

    assignmentDialog.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.target;
        const { card, presence } = editor;
        if (editor.busy) return;
        editor.busy = true;
        closeButton.disabled = true;
        const data = new FormData(form);
        const error = form.querySelector('[data-assignment-error]');
        const fields = Array.from(dialogBody.querySelectorAll('input, select, button')).filter((field) => !field.disabled);
        let saved = false;
        error.hidden = true;
        form.setAttribute('aria-busy', 'true');
        fields.forEach((field) => { field.disabled = true; });
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: data,
            });
            if (response.status === 422) {
                const result = await response.json();
                throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message);
            }
            if (!response.ok || !response.redirected) throw new Error('A mentést nem sikerült visszaigazolni. Ellenőrizd a kapcsolatot és a beosztást.');
            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = fresh.getElementById(card.id);
            if (!updated) throw new Error('A mentést nem sikerült visszaigazolni. Nyisd meg újra a beosztást.');
            saved = true;

            const issueCount = '[data-assignment-issue-count]';
            const replacement = fresh.querySelector(issueCount);
            if (replacement) document.querySelector(issueCount)?.replaceWith(replacement);
            document.querySelectorAll('[data-shift-continuation]').forEach((continuation) => {
                const replacement = fresh.querySelector(`[data-shift-continuation="${continuation.dataset.shiftContinuation}"]`);
                if (replacement) continuation.replaceWith(replacement);
            });
            document.querySelectorAll('[data-shift]').forEach((other) => {
                if (other === card) return;
                const replacement = fresh.getElementById(other.id);
                if (!replacement) return;
                other.className = replacement.className;
                other.querySelector('.shift-status').textContent = replacement.querySelector('.shift-status').textContent;
                other.querySelector('[data-shift-warnings]').replaceWith(replacement.querySelector('[data-shift-warnings]'));
            });
            updated.open = true;
            card.replaceWith(updated);
            initializePlanner(updated);
            enableAssignmentButtons(updated);
            editor.button = updated.querySelector(presence ? '[data-presence-open]' : '[data-assignment-open]');
            const status = updated.querySelector('[data-shift-saved]');
            status.hidden = false;
            status.textContent = form.matches('[data-presence-form]') ? 'Jelenlét mentve.'
                : form.matches('[data-time-segments]') ? 'Jogcímbontás mentve.' : 'Kiosztás mentve.';
            assignmentDialog.close();
        } catch (failure) {
            if (saved) {
                feedback.hidden = false;
                feedback.textContent = 'Az adatok mentve. A nézet frissítéséhez nyisd meg újra a beosztást.';
                assignmentDialog.close();
            } else {
                error.textContent = failure.message;
                error.hidden = false;
            }
        } finally {
            if (editor) editor.busy = false;
            closeButton.disabled = false;
            form.removeAttribute('aria-busy');
            fields.forEach((field) => { field.disabled = false; });
            if (assignmentDialog.open && !error.hidden) form.querySelector('button[type="submit"]').focus();
        }
    });
}
