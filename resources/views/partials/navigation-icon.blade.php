<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('leadership')
            <path d="M4 20h16M6 17v-6m6 6V7m6 10V4"/>
            @break
        @case('admin')
            <path d="M12 3 4 6v5c0 5 3.5 8 8 10 4.5-2 8-5 8-10V6l-8-3Z"/><path d="M9 12l2 2 4-4"/>
            @break
        @case('roster')
        @case('roster.published')
            <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-14 5h3m4 0h3m-10 3h3"/>
            @break
        @case('work-time')
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @break
        @case('shift-requests')
            <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-13 6 2 2 5-5"/>
            @break
        @case('shift-templates')
            <rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 8h8m-8 4h8m-8 4h4"/>
            @break
        @case('people')
            <circle cx="9" cy="8" r="3"/><path d="M3 20v-1a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v1m1-15a3 3 0 0 1 0 6m5 9v-1a5 5 0 0 0-3-4.6"/>
            @break
        @case('pairing')
            <path d="M8.5 15.5 6 18a3 3 0 0 1-4-4l4-4a3 3 0 0 1 4 0m5.5-1.5L18 6a3 3 0 0 1 4 4l-4 4a3 3 0 0 1-4 0m-5 1 6-6"/>
            @break
        @case('help')
            <circle cx="12" cy="12" r="9"/><path d="M9.3 9.2a2.8 2.8 0 1 1 4.1 2.5c-1.1.6-1.4 1.1-1.4 2m0 2.7h.01"/>
            @break
        @case('assistant')
            <path d="M12 3c.8 5 2.2 6.4 7 7-4.8.8-6.2 2.2-7 7-.8-4.8-2.2-6.2-7-7 4.8-.6 6.2-2 7-7Zm6 12c.5 2.5 1.1 3.1 3.5 3.5-2.4.4-3 1-3.5 3.5-.4-2.5-1-3.1-3.5-3.5 2.5-.4 3.1-1 3.5-3.5Z"/>
            @break
        @case('collapse')
            <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16m7-11-3 3 3 3"/>
            @break
    @endswitch
</svg>
