@extends('layout')
@section('title', 'Munkatársak')
@section('content')
<h1>Munkatársak</h1>
@php $roles = \App\Services\StaffTablePage::ROLE_LABELS; @endphp
<details class="panel" @if(old('name')) open @endif>
    <summary>Új munkatárs</summary>
    <form class="fields" method="post" action="{{ route('people.create') }}">@csrf
        <label>Név <input name="name" maxlength="120" required value="{{ old('name') }}"></label>
        <label>Excel-kód <input name="import_code" maxlength="40" autocomplete="off" value="{{ old('import_code') }}"> <small>Opcionális. Például AB vagy AB12.</small></label>
        <label>Szerepkör <select name="role">@foreach($roles as $key => $role)<option value="{{ $key }}" @selected(old('role') === $key)>{{ $role }}</option>@endforeach</select></label>
        <label>Havi minimum óra <input type="number" name="minimum_hours" min="0" max="744" value="{{ old('minimum_hours') }}"></label>
        <label>Havi maximum óra <input type="number" name="maximum_hours" min="0" max="744" value="{{ old('maximum_hours') }}"></label>
        <label class="check"><input type="checkbox" name="supervisor" value="1" @checked(old('supervisor'))> Rezidenst felügyelhet</label>
        @include('partials.competency-minimums', ['field' => 'skills', 'counted' => false, 'previous' => old('skill_person') ? null : old('skills')])
        <button class="primary">Munkatárs hozzáadása</button>
    </form>
</details>
<section class="panel" aria-labelledby="staff-table-title" data-staff-directory="staff">
<h2 id="staff-table-title" tabindex="-1">Munkatársi lista</h2>
@include('partials.staff-table-search', ['tablePage' => $staffPage, 'searchName' => 'staff_q', 'searchTerm' => $staffTerm, 'roleName' => 'staff_role'])
<div data-staff-search-results>
@include('partials.staff-table-summary', ['tablePage' => $staffPage, 'sizeName' => 'staff_size', 'tableLabel' => 'Munkatársak', 'allowSortReset' => true])
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Munkatársak táblázata"><table class="data-table" data-staff-table>
    <thead><tr>
        @include('partials.staff-sort-heading', ['tablePage' => $staffPage, 'sortPrefix' => 'staff', 'column' => 'name', 'heading' => 'Név'])
        @include('partials.staff-sort-heading', ['tablePage' => $staffPage, 'sortPrefix' => 'staff', 'column' => 'role', 'heading' => 'Szerepkör'])
        <th scope="col">Excel-kód</th><th scope="col">Kompetenciák</th><th scope="col">Felügyelő</th><th scope="col">Művelet</th>
    </tr></thead>
    <tbody>@forelse($staffPage as $person)
        <tr><th scope="row">{{ $person->name }}@unless($person->active) <small>Inaktív</small> @endunless</th><td>{{ $roles[$person->role] }}</td>
            <td>{{ $person->import_code ?? '–' }}</td>
            <td>
                <ul class="competency-labels" aria-label="Rögzített kompetenciák">
                    @forelse(\App\Services\Competencies::levels($person->skills) as $skill => $level)
                        <li>{{ $skill }} <strong>{{ $level }}/10</strong></li>
                    @empty<li class="muted">Nincs megadva</li>@endforelse
                </ul>
            </td>
            <td>{{ $person->supervisor ? 'Igen' : '–' }}</td>
            <td><a class="button" aria-label="Szerkesztés – {{ $person->name }}" href="{{ route('people.edit', ['person' => $person->id] + \App\Services\StaffTablePage::profileContext($staffPage, $staffTerm)) }}">Szerkesztés</a></td>
        </tr>
    @empty<tr><td class="table-empty" colspan="6">{{ $people->isEmpty() ? 'Még nincs munkatárs.' : 'Nincs találat a szűrésre.' }}</td></tr>@endforelse</tbody>
</table></div>
@include('partials.staff-table-pagination', ['tablePage' => $staffPage, 'tableLabel' => 'Munkatársak'])
</div>
</section>
<details class="panel" @if(old('person_id')) open @endif>
    <summary>Jóváhagyott távollét rögzítése</summary>
    @if($people->isEmpty())<p>A távolléthez először hozz létre munkatársat.</p>@else
    <form class="fields" method="post" action="{{ route('absences.create') }}">@csrf
        <label>Munkatárs <select name="person_id" required>@foreach($people as $person)<option value="{{ $person->id }}" @selected(old('person_id') == $person->id)>{{ $person->name }}</option>@endforeach</select></label>
        <label>Kezdés <input type="datetime-local" name="starts_at" required value="{{ old('starts_at') }}"></label>
        <label>Befejezés <input type="datetime-local" name="ends_at" required value="{{ old('ends_at') }}"></label>
        <label>Távollét jogcíme <select name="credit_code"><option value="">Nincs megadva</option>
            @foreach(\App\Services\WorkTime::ABSENCE_CODES as $code => $label)
                <option value="{{ $code }}" @selected(old('credit_code') === $code)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Beszámított perc (egy napra) <input type="number" name="credit_minutes" min="0" max="1440" value="{{ old('credit_minutes', 0) }}"></label>
        <button class="primary">Távollét mentése</button>
    </form>
    @endif
    <h2>Rögzített távollétek</h2>
    <ul>@forelse($absences as $absence)
        <li>{{ $people[$absence->person_id]->name }} · {{ \Carbon\CarbonImmutable::parse($absence->starts_at, 'UTC')->setTimezone('Europe/Budapest')->format('Y.m.d. H:i') }} – {{ \Carbon\CarbonImmutable::parse($absence->ends_at, 'UTC')->setTimezone('Europe/Budapest')->format('Y.m.d. H:i') }} @if($absence->shift_scope) · {{ \App\Services\RosterRules::ABSENCE_SCOPES[$absence->shift_scope] }} @endif</li>
    @empty<li>Még nincs rögzített távollét.</li>@endforelse</ul>
    @if($absences->previousPageUrl())<a href="{{ $absences->previousPageUrl() }}">Előző oldal</a>@endif
    @if($absences->nextPageUrl())<a href="{{ $absences->nextPageUrl() }}">Következő oldal</a>@endif
</details>
@endsection
