@extends('layout')
@section('title', 'Felhasználók · Adminisztráció')
@section('content')
@include('partials.admin-nav')
<details class="panel" @if(old('email')) open @endif>
    <summary>Új felhasználó</summary>
    <form class="fields" method="post" action="{{ route('departments.users.create') }}">@csrf
        <label>Név <input name="name" maxlength="120" value="{{ old('name') }}" required></label>
        <label>E-mail <input name="email" type="email" value="{{ old('email') }}" required></label>
        <label>Kezdő jelszó <input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <button class="primary">Felhasználó létrehozása</button>
    </form>
</details>
@if($users->isNotEmpty() && $departments->isNotEmpty())
    <section class="panel" id="tagsag" aria-labelledby="membership-title">
        <h2 id="membership-title">Osztálytagság módosítása</h2>
        <form class="fields" method="post" action="{{ route('admin.memberships') }}">@csrf
            <label>Felhasználó <select name="user_id" required>
                <option value="">Válassz felhasználót</option>
                @foreach($users as $user)<option value="{{ $user->id }}" @selected(old('user_id', request()->integer('user')) == $user->id)>{{ $user->name }} · {{ $user->email }}</option>@endforeach
            </select></label>
            <label>Osztály <select name="department_id" required>
                <option value="">Válassz osztályt</option>
                @foreach($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>@endforeach
            </select></label>
            <label>Művelet <select name="role" required>
                <option value="">Válassz szerepkört vagy visszavonást</option>
                @foreach($roles as $key => $role)<option value="{{ $key }}" @selected(old('role') === $key)>{{ $role }}</option>@endforeach
                <option value="revoke" @selected(old('role') === 'revoke')>Osztálytagság visszavonása</option>
            </select></label>
            <button class="primary">Tagság mentése</button>
        </form>
    </section>
@endif
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Felhasználók és osztálytagságok">
    <table class="data-table">
        <thead><tr><th scope="col">Felhasználó</th><th scope="col">E-mail</th><th scope="col">Szervezeti hozzáférés</th><th scope="col">Osztály és szerepkör</th><th scope="col">Művelet</th></tr></thead>
        <tbody>
        @forelse($users as $user)
            <tr>
                <th scope="row">{{ $user->name }}</th>
                <td>{{ $user->email }}</td>
                <td>{{ $user->is_superadmin ? 'Szervezeti adminisztrátor' : '–' }}</td>
                <td>
                    @forelse($memberships[$user->id] ?? [] as $membership)
                        <div>{{ $departments[$membership->department_id]->name }} · <strong>{{ $roles[$membership->role] }}</strong></div>
                    @empty <span class="muted">Nincs osztálytagság</span> @endforelse
                </td>
                <td><a class="button" aria-label="Profil szerkesztése – {{ $user->name }}" href="{{ route('admin.users.edit', $user->id) }}">Profil szerkesztése</a></td>
            </tr>
        @empty
            <tr><td class="table-empty" colspan="5">Még nincs felhasználó.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
