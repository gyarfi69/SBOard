let draggedShift;

document.querySelectorAll('.grip').forEach((handle) => {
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

document.querySelectorAll('[data-day]').forEach((day) => {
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

document.querySelectorAll('[data-time-segments]').forEach((form) => {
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

document.querySelectorAll('[data-competency-editor]').forEach((editor) => {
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
