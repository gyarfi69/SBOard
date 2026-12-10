@extends('layout')
@section('title', 'Felhasználói profil szerkesztése')
@section('content')
@include('partials.admin-nav')
<a href="{{ route('admin.users') }}">‹ Vissza a felhasználókhoz</a>
<h2>{{ $profile->name }} profilja</h2>
<form class="stack" method="post" action="{{ route('admin.users.update', $profile->id) }}">
    @csrf @method('PUT')
    <fieldset class="panel profile-section">
        <legend>Fiókadatok</legend>
        <div class="fields">
            <label>Név <input name="name" maxlength="120" value="{{ old('name', $profile->name) }}" autocomplete="name" required></label>
            <label>E-mail <input type="email" name="email" maxlength="190" value="{{ old('email', $profile->email) }}" autocomplete="email" required></label>
        </div>
    </fieldset>
    <fieldset class="panel profile-section">
        <legend>Munkatársi kapcsolat</legend>
        <label>Munkatárs
            <select name="staff_identity">
                <option value="">Nincs összekapcsolva</option>
                @foreach($staffOptions as $id => $profiles)
                    <option value="{{ $id }}" @selected(old('staff_identity', $staffIdentity) == $id)>{{ $profiles->first()->name }} · {{ $profiles->pluck('department')->unique()->join(', ') }}</option>
                @endforeach
                @if($staffIdentity && !$staffOptions->has($staffIdentity))
                    <option value="{{ $staffIdentity }}" @selected(old('staff_identity', $staffIdentity) == $staffIdentity)>Jelenlegi inaktív munkatárs</option>
                @endif
            </select>
        </label>
        <p class="muted">A munkatárs a saját osztálytagságain belül adhat le műszakigényt.</p>
    </fieldset>
    <fieldset class="panel profile-section">
        <legend>Jelszó alaphelyzetbe állítása</legend>
        <p class="muted">Opcionális. Új jelszó esetén legalább 12 karaktert adj meg.</p>
        <div class="fields">
            <label>Új jelszó <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72"></label>
            <label>Új jelszó ismét <input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72"></label>
        </div>
    </fieldset>
    <div class="profile-actions">
        <a class="button" href="{{ route('admin.users') }}">Vissza</a>
        <button class="primary">Felhasználói profil mentése</button>
    </div>
</form>
<section class="panel">
    <h2>Osztálytagságok és szerepkörök</h2>
    @if($profile->is_superadmin)<p>Szervezeti adminisztrátor</p>@endif
    <ul>
        @forelse($memberships as $membership)
            <li>{{ $membership->name }} · {{ $roles[$membership->role] }}</li>
        @empty
            <li>Nincs osztálytagság.</li>
        @endforelse
    </ul>
    <a href="{{ route('admin.users', ['user' => $profile->id]) }}#tagsag">Osztálytagság módosítása</a>
</section>
@endsection
