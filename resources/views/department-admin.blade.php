@extends('layout')
@section('title', 'Osztályok kezelése')
@section('content')
@include('partials.admin-nav')
@php $staffRoles = \App\Services\StaffTablePage::ROLE_LABELS; @endphp
<h2 class="admin-section-heading">Osztályok kezelése</h2>
<details class="panel">
    <summary>Új osztály</summary>
    <form class="fields" method="post" action="{{ route('departments.create') }}">@csrf
        <label>Osztály neve <input name="name" maxlength="120" required></label>
        <label>Rövid URL-azonosító <input name="slug" required maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="pl. intenziv"><small>Kisbetű, szám és kötőjel.</small></label>
        <button class="primary">Osztály létrehozása</button>
    </form>
</details>
@foreach($departments as $department)
    @php
        $departmentMembers = $memberships[$department->id] ?? collect();
        $departmentProfiles = $profiles[$department->id] ?? collect();
        $availableUsers = $users->except($departmentMembers->pluck('user_id')->all());
        $editingThisDepartment = $selectedDepartment === $department->id;
        $staffPage = $staffPages[$department->id];
        $staffTerm = $staffTerms[$department->id];
        $staffTable = 'dept_staff_'.$department->id;
        $canEditStaff = (bool) auth()->user()->is_superadmin;
    @endphp
    <section class="panel department-panel" id="osztaly-{{ $department->id }}">
        <div class="page-heading"><h2>{{ $department->name }}</h2><a href="{{ route('roster', ['department' => $department->slug]) }}">Beosztás megnyitása</a></div>
        <section>
            <div class="page-heading admin-section-heading">
                <h3 id="hozzaferesek-{{ $department->id }}">Felhasználói hozzáférések</h3>
                @if($availableUsers->isNotEmpty() && !($editingThisDepartment && $access === 'add'))
                    <a class="button primary" href="{{ route('departments.admin', ['department' => $department->id, 'access' => 'add']) }}#hozzaferes-urlap">Hozzáférés hozzáadása</a>
                @endif
            </div>
            @if($editingThisDepartment && $access === 'add')
                <div class="panel" id="hozzaferes-urlap" tabindex="-1">
                    <h3>Új hozzáférés</h3>
                    @if($availableUsers->isNotEmpty())
                        @include('partials.department-access-form', ['membership' => null])
                    @else
                        <p>Minden meglévő fiók hozzá van rendelve ehhez az osztályhoz.</p>
                        <a class="button" href="{{ route('admin.users') }}">Felhasználók megnyitása</a>
                    @endif
                </div>
            @endif
            <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="hozzaferesek-{{ $department->id }}">
                <table class="data-table department-access-table">
                    <thead><tr><th scope="col">Felhasználó</th><th scope="col">E-mail</th><th scope="col">Jelenlegi szerepkör</th><th scope="col">Művelet</th></tr></thead>
                    <tbody>
                    @forelse($departmentMembers as $membership)
                        @php
                            $member = $users[$membership->user_id];
                            $editingMember = $editingThisDepartment && (string) $access === (string) $membership->user_id;
                        @endphp
                        <tr class="department-access-row">
                            <th scope="row">{{ $member->name }}</th><td>{{ $member->email }}</td><td>{{ $roles[$membership->role] }}</td>
                            <td><a class="button" aria-label="Szerkesztés – {{ $member->name }}" href="{{ route('departments.admin', ['department' => $department->id, 'access' => $member->id]) }}#hozzaferes-urlap">Szerkesztés</a></td>
                        </tr>
                        @if($editingMember)
                            <tr class="department-access-editor"><td colspan="4">
                                <section id="hozzaferes-urlap" tabindex="-1">
                                    <h3>{{ $member->name }} hozzáférésének módosítása</h3>
                                    @include('partials.department-access-form')
                                </section>
                            </td></tr>
                        @endif
                    @empty
                        <tr><td class="table-empty" colspan="4">Nincs kiosztott hozzáférés.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <details class="department-staff" data-staff-directory="{{ $staffTable }}" @if(request()->hasAny([$staffTable.'_q', $staffTable.'_page', $staffTable.'_size', $staffTable.'_role', $staffTable.'_sort'])) open @endif>
            <summary id="{{ $staffPage->fragment() }}">Osztályon tervezhető munkatársak <span class="muted">· {{ $departmentProfiles->where('active', true)->count() }} aktív</span></summary>
            @include('partials.staff-table-search', ['tablePage' => $staffPage, 'searchName' => $staffTable.'_q', 'searchTerm' => $staffTerm, 'roleName' => $staffTable.'_role'])
            <div data-staff-search-results>
                @include('partials.staff-table-summary', ['tablePage' => $staffPage, 'sizeName' => $staffTable.'_size', 'tableLabel' => $department->name.' munkatársai'])
                <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="{{ $staffPage->fragment() }}">
                    <table class="data-table department-staff-table">
                        <thead><tr>
                            @include('partials.staff-sort-heading', ['tablePage' => $staffPage, 'sortPrefix' => $staffTable, 'column' => 'name', 'heading' => 'Név'])
                            @include('partials.staff-sort-heading', ['tablePage' => $staffPage, 'sortPrefix' => $staffTable, 'column' => 'role', 'heading' => 'Szerepkör'])
                            <th scope="col">Excel-kód</th><th scope="col">Tervezhetőség</th>@if($canEditStaff)<th scope="col">Művelet</th>@endif
                        </tr></thead>
                        <tbody>
                            @forelse($staffPage as $profile)
                                <tr>
                                    <th scope="row">{{ $profile->name }}</th>
                                    <td>{{ $staffRoles[$profile->role] }}</td>
                                    <td>{{ $profile->import_code ?? '–' }}</td>
                                    <td>{{ $profile->active ? 'Aktív' : 'Inaktív' }}</td>
                                    @if($canEditStaff)
                                        <td><a class="button" aria-label="Szerkesztés – {{ $profile->name }}" href="{{ route('people.edit', ['department' => $department->slug, 'person' => $profile->id, 'from_admin' => 1] + \App\Services\StaffTablePage::profileContext($staffPage, $staffTerm)) }}">Szerkesztés</a></td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td class="table-empty" colspan="{{ $canEditStaff ? 5 : 4 }}">{{ $departmentProfiles->isEmpty() ? 'Nincs hozzárendelt munkatárs.' : 'Nincs találat a szűrésre.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('partials.staff-table-pagination', ['tablePage' => $staffPage, 'tableLabel' => $department->name.' munkatársai'])
            </div>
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
