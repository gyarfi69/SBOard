@extends('layout')
@section('title', 'Osztályok kezelése')
@section('content')
<h1>Osztályok kezelése</h1>
<details class="panel">
    <summary>Új osztály</summary>
    <form class="fields" method="post" action="{{ route('departments.create') }}">@csrf
        <label>Osztály neve <input name="name" maxlength="120" required></label>
        <label>Rövid URL-azonosító <input name="slug" required maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="pl. intenziv"><small>Kisbetű, szám és kötőjel.</small></label>
        <button class="primary">Osztály létrehozása</button>
    </form>
</details>
<details class="panel">
    <summary>Új felhasználó</summary>
    <form class="fields" method="post" action="{{ route('departments.users.create') }}">@csrf
        <label>Név <input name="name" maxlength="120" required></label>
        <label>E-mail <input name="email" type="email" required></label>
        <label>Kezdő jelszó <input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <button class="primary">Felhasználó létrehozása</button>
    </form>
</details>
@foreach($departments as $department)
    <section class="panel">
        <div class="page-heading"><h2>{{ $department->name }}</h2><a href="{{ route('roster', ['department' => $department->slug]) }}">Beosztás megnyitása</a></div>
        <details>
            <summary>Felhasználói hozzáférések</summary>
            <ul>@forelse($memberships[$department->id] ?? [] as $membership)
                @php $member = $users->firstWhere('id', $membership->user_id); @endphp
                <li>{{ $member->name }} · {{ $member->email }} · {{ ['manager' => 'Osztályvezető', 'planner' => 'Tervező', 'viewer' => 'Megtekintő'][$membership->role] }}</li>
            @empty<li>Nincs kiosztott hozzáférés.</li>@endforelse</ul>
            @if($users->isNotEmpty())
                <form class="fields" method="post" action="{{ route('departments.users', $department->id) }}">@csrf @method('PUT')
                    <label>Felhasználó <select name="user_id">@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }} · {{ $user->email }}</option>@endforeach</select></label>
                    <label>Hozzáférés <select name="role"><option value="planner">Tervező</option><option value="manager">Osztályvezető</option><option value="viewer">Megtekintő</option><option value="revoke">Hozzáférés visszavonása</option></select></label>
                    <button class="primary">Hozzáférés mentése</button>
                </form>
            @endif
        </details>
        <details>
            <summary>Osztályon tervezhető munkatársak</summary>
            <ul>@forelse($profiles[$department->id] ?? [] as $profile)
                <li>{{ $profile->name }}@unless($profile->active) · Inaktív @endunless</li>
            @empty<li>Nincs hozzárendelt munkatárs.</li>@endforelse</ul>
            @if($people->isNotEmpty())
                <form class="fields" method="post" action="{{ route('departments.staff', $department->id) }}">@csrf @method('PUT')
                    <label>Munkatárs <select name="person_id">@foreach($people as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select></label>
                    <label>Tagság <select name="active"><option value="1">Aktív</option><option value="0">Inaktív</option></select></label>
                    <button class="primary">Munkatársi tagság mentése</button>
                </form>
            @endif
        </details>
    </section>
@endforeach
@endsection
