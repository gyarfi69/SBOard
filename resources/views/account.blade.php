@extends('layout')
@section('title', 'Saját fiók')
@section('content')
<h1>Saját fiók</h1>
<section class="panel" aria-labelledby="account-profile-title">
    <h2 id="account-profile-title">Fiókadatok</h2>
    <form class="fields" method="post" action="{{ route('account.profile') }}">@csrf @method('PUT')
        <label>Név <input name="name" maxlength="120" value="{{ old('name', auth()->user()->name) }}" autocomplete="name" required></label>
        <label>E-mail <input name="email" type="email" maxlength="190" value="{{ old('email', auth()->user()->email) }}" autocomplete="email" required></label>
        <label>Jelenlegi jelszó <input name="current_password" type="password" autocomplete="current-password"><small>Az e-mail-cím módosításához szükséges.</small></label>
        <button class="primary">Fiókadatok mentése</button>
    </form>
</section>
<section class="panel" aria-labelledby="account-password-title">
    <h2 id="account-password-title">Jelszó módosítása</h2>
    <form class="fields" method="post" action="{{ route('account.password') }}">@csrf @method('PUT')
        <label>Jelenlegi jelszó <input name="current_password" type="password" autocomplete="current-password" required></label>
        <label>Új jelszó <input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><small>Legalább 12 karakter.</small></label>
        <label>Új jelszó ismét <input name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <button class="primary">Jelszó mentése</button>
    </form>
</section>
<section class="panel">
    <h2>Megjelenés</h2>
    <form class="toolbar" method="post" action="{{ route('account.theme') }}">@csrf @method('PUT')
        <label>Téma <select name="theme">
            @foreach(['system' => 'Rendszer szerint', 'light' => 'Világos', 'dark' => 'Sötét'] as $value => $label)
                <option value="{{ $value }}" @selected(auth()->user()->theme === $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        <button class="primary">Mentés</button>
    </form>
</section>
@endsection
