<!doctype html>
<html lang="hu" data-theme="{{ auth()->user()?->theme ?? 'system' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · SBOard</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/sboard-favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('app.css') }}?v=template-tables">
    <script defer src="{{ asset('navigation.js') }}"></script>
    <script defer src="{{ asset('planner.js') }}?v=competency-editor"></script>
</head>
<body>
<a class="skip" href="#main">Ugrás a tartalomra</a>
@php $workspace = app(\App\Services\DepartmentContext::class); @endphp
@auth
<header class="top">
    <a class="brand" href="{{ $workspace->department ? route('roster') : route('home') }}" aria-label="SBOard – Beosztás">@include('partials.brand')</a>
    <a class="button" href="{{ route('departments') }}">{{ $workspace->department?->name ?? 'Osztályok' }}</a>
    <details class="account">
        <summary>Saját fiók <small>{{ auth()->user()->name }}</small></summary>
        <div class="popover">
            <a href="{{ route('account') }}">Megjelenés és fiók</a>
            @if(auth()->user()->is_superadmin)<a href="{{ route('departments.admin') }}">Osztályok kezelése</a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button>Kijelentkezés</button></form>
        </div>
    </details>
</header>
@endauth
<div @if(auth()->check() && $workspace->department) class="shell" @endif>
    @if(auth()->check() && $workspace->department)
    <aside class="sidebar">
        <button type="button" class="sidebar-toggle" aria-expanded="true" aria-controls="primary-navigation" aria-label="Menü összecsukása" title="Menü összecsukása" hidden>
            @include('partials.navigation-icon', ['name' => 'collapse'])
            <span class="nav-label">Menü összecsukása</span>
        </button>
        <nav id="primary-navigation" aria-label="Főmenü">
            @foreach(['roster' => 'Beosztás', 'shift-templates' => 'Műszaksablonok', 'work-time' => 'Munkaidő', 'people' => 'Munkatársak', 'pairing' => 'Párosítási szabályok', 'help' => 'Súgóközpont', 'assistant' => 'Asszisztens'] as $name => $label)
                @continue($workspace->role === 'viewer' && $name !== 'roster')
                @continue($name === 'pairing' && !$workspace->canManagePairing())
                <a href="{{ route($name) }}" title="{{ $label }}" @if(request()->routeIs($name, $name.'.*')) aria-current="page" @endif>
                    @include('partials.navigation-icon')
                    <span class="nav-label">{{ $label }}</span>
                </a>
            @endforeach
        </nav>
    </aside>
    @endif
    <main id="main">
        @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        @if($errors->any())
            <div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
</div>
@if($workspace->canPlan() && request()->routeIs('roster', 'shift-templates', 'people'))
    <datalist id="known-competencies">
        @foreach($workspace->people()->where('active', true)->pluck('skills')->flatMap(fn ($skills) => array_keys(\App\Services\Competencies::levels($skills)))->unique()->sort() as $skill)
            <option value="{{ $skill }}">
        @endforeach
    </datalist>
@endif
</body>
</html>
