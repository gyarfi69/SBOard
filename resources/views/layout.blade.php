<!doctype html>
<html lang="hu" data-theme="{{ auth()->user()?->theme ?? 'system' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · SBOard</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/sboard-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('app.css') }}?v=load-chart-ratio-emphasis">
    <script defer src="{{ asset('navigation.js') }}"></script>
    <script defer src="{{ asset('planner.js') }}?v=calendar-period"></script>
    @auth<script defer src="{{ asset('help-dialog.js') }}"></script>@endauth
    @if(request()->routeIs('people', 'departments.admin', 'leadership') || (request()->routeIs('roster') && request()->query('section') === 'hours'))
        <script defer src="{{ asset('staff-search.js') }}?v=load-chart-count-and-ratio"></script>
    @endif
</head>
<body>
<a class="skip" href="#main">Ugrás a tartalomra</a>
@php
    $workspace = app(\App\Services\DepartmentContext::class);
    $isAdminPage = request()->routeIs('departments.admin', 'admin.users', 'admin.users.*', 'admin.roles');
    $menuDepartment = $workspace->department ?? $navigationDepartment ?? null;
    $menuRole = $workspace->role ?? $navigationRole ?? null;
@endphp
@auth
<header class="top">
    <a class="brand" href="{{ $menuDepartment ? route('roster', ['department' => $menuDepartment->slug]) : route('home') }}" aria-label="SBOard – Beosztás">@include('partials.brand')</a>
    <a class="button" href="{{ route('departments') }}">{{ $menuDepartment?->name ?? 'Osztályok' }}</a>
    <details class="account">
        <summary>Saját fiók <small>{{ auth()->user()->name }}</small></summary>
        <div class="popover">
            <a href="{{ route('account') }}">Megjelenés és fiók</a>
            @if(auth()->user()->is_superadmin)<a href="{{ route('departments.admin') }}">Adminisztráció</a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button>Kijelentkezés</button></form>
        </div>
    </details>
</header>
@endauth
<div @if(auth()->check() && ($menuDepartment || $isAdminPage)) class="shell" @endif>
    @if(auth()->check() && ($menuDepartment || $isAdminPage))
    <aside class="sidebar">
        <button type="button" class="sidebar-toggle" aria-expanded="true" aria-controls="primary-navigation" aria-label="Menü összecsukása" title="Menü összecsukása" hidden>
            @include('partials.navigation-icon', ['name' => 'collapse'])
            <span class="nav-label">Menü összecsukása</span>
        </button>
        <nav id="primary-navigation" aria-label="Főmenü">
            @foreach(['leadership' => 'Vezetői irányítópult', 'roster' => 'Beosztás', 'roster.published' => 'Közzétett beosztás', 'shift-requests' => 'Igénynaptár', 'shift-templates' => 'Műszaksablonok', 'work-time' => 'Munkaidő', 'people' => 'Munkatársak', 'pairing' => 'Párosítási szabályok', 'help' => 'Súgóközpont', 'assistant' => 'Asszisztens'] as $name => $label)
                @continue(!$menuDepartment || ($menuRole === 'viewer' && !in_array($name, ['roster.published', 'shift-requests'], true)))
                @continue(in_array($menuRole, ['medical_lead', 'nursing_lead'], true) && !in_array($name, ['leadership', 'roster', 'roster.published', 'shift-requests', 'help', 'assistant'], true))
                @continue($name === 'pairing' && $menuRole !== 'manager')
                <a href="{{ route($name, ['department' => $menuDepartment->slug]) }}" title="{{ $label }}" @if(
                    request()->routeIs($name)
                    || ($name === 'leadership' && request()->routeIs('roster.release'))
                    || ($name === 'roster' && request()->routeIs('roster.*') && !request()->routeIs('roster.published', 'roster.release'))
                    || (!in_array($name, ['leadership', 'roster'], true) && request()->routeIs($name.'.*'))
                ) aria-current="page" @endif>
                    @include('partials.navigation-icon')
                    <span class="nav-label">{{ $label }}</span>
                </a>
            @endforeach
            @if(auth()->user()->is_superadmin)
                <a href="{{ route('departments.admin') }}" title="Adminisztráció" @if($isAdminPage) aria-current="page" @endif>
                    @include('partials.navigation-icon', ['name' => 'admin'])
                    <span class="nav-label">Adminisztráció</span>
                </a>
            @endif
        </nav>
    </aside>
    @endif
    <main id="main" @if($isAdminPage) class="admin-page" @endif>
        @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        @if($errors->any())
            <div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
</div>
@auth
    <dialog class="help-dialog" aria-labelledby="help-dialog-title" data-help-dialog>
        <div class="page-heading shift-dialog-header">
            <h2 id="help-dialog-title" tabindex="-1">Súgó</h2>
            <form method="dialog"><button autofocus>Bezárás</button></form>
        </div>
        <p data-help-status role="status"></p>
        <div class="prose" data-help-content></div>
    </dialog>
@endauth
@if($workspace->canPlan() && request()->routeIs('roster', 'shift-templates', 'people', 'people.edit'))
    <datalist id="known-competencies">
        @foreach($workspace->people()->where('active', true)->pluck('skills')->flatMap(fn ($skills) => array_keys(\App\Services\Competencies::levels($skills)))->unique()->sort() as $skill)
            <option value="{{ $skill }}">
        @endforeach
    </datalist>
@endif
</body>
</html>
