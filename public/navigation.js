const toggleSidebar = document.querySelector('.sidebar-toggle');

if (toggleSidebar) {
    const shell = toggleSidebar.closest('.shell');
    const label = toggleSidebar.querySelector('.nav-label');
    const storageKey = 'sboard.sidebar.collapsed';
    let collapsed = false;

    try {
        collapsed = localStorage.getItem(storageKey) === 'true';
    } catch {
        // The sidebar still works when browser storage is unavailable.
    }

    const render = () => {
        const action = collapsed ? 'Menü kibontása' : 'Menü összecsukása';
        shell.classList.toggle('sidebar-collapsed', collapsed);
        toggleSidebar.setAttribute('aria-expanded', String(!collapsed));
        toggleSidebar.setAttribute('aria-label', action);
        toggleSidebar.title = action;
        label.textContent = action;
    };

    render();
    toggleSidebar.hidden = false;
    toggleSidebar.addEventListener('click', () => {
        collapsed = !collapsed;
        render();
        try {
            localStorage.setItem(storageKey, String(collapsed));
        } catch {
            // The current page retains the selected state.
        }
    });
}
