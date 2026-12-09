@extends('layout')
@section('title', 'Munkatársak')
@section('content')
<h1>Munkatársak</h1>
@php $roles = ['doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', 'other' => 'Egyéb']; @endphp
<details class="panel" @if(old('name')) open @endif>
    <summary>Új munkatárs</summary>
    <form class="fields" method="post" action="{{ route('people.create') }}">@csrf
        <label>Név <input name="name" required value="{{ old('name') }}"></label>
        <label>Szerepkör <select name="role">@foreach($roles as $key => $role)<option value="{{ $key }}" @selected(old('role') === $key)>{{ $role }}</option>@endforeach</select></label>
        <label>Havi minimum óra <input type="number" name="minimum_hours" min="0" max="744" value="{{ old('minimum_hours') }}"></label>
        <label>Havi maximum óra <input type="number" name="maximum_hours" min="0" max="744" value="{{ old('maximum_hours') }}"></label>
        <label class="check"><input type="checkbox" name="supervisor" value="1" @checked(old('supervisor'))> Rezidenst felügyelhet</label>
        @include('partials.competency-minimums', ['field' => 'skills', 'counted' => false, 'previous' => old('skill_person') ? null : old('skills')])
        <button class="primary">Munkatárs hozzáadása</button>
    </form>
</details>
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Munkatársak táblázata"><table class="data-table">
    <thead><tr><th scope="col">Név</th><th scope="col">Szerepkör</th><th scope="col">Kompetenciák</th><th scope="col">Felügyelő</th></tr></thead>
    <tbody>@forelse($people as $person)
        <tr><th scope="row">{{ $person->name }}@unless($person->active) <small>Inaktív</small> @endunless</th><td>{{ $roles[$person->role] }}</td>
            <td>
                @php $restoreProfile = (string) old('skill_person') === (string) $person->id; @endphp
                <ul class="competency-labels" aria-label="Rögzített kompetenciák">
                    @forelse(\App\Services\Competencies::levels($person->skills) as $skill => $level)
                        <li>{{ $skill }} <strong>{{ $level }}/10</strong></li>
                    @empty<li class="muted">Nincs megadva</li>@endforelse
                </ul>
                <details @if($restoreProfile) open @endif>
                <summary>Osztályprofil szerkesztése</summary>
                <form class="stack" method="post" action="{{ route('people.skills', $person->id) }}">@csrf @method('PUT')
                    <input type="hidden" name="skill_person" value="{{ $person->id }}">
                    @include('partials.competency-minimums', ['field' => 'skills', 'counted' => false, 'previous' => $restoreProfile ? old('skills') : null, 'encoded' => $person->skills])
                    <label>Osztályon betöltött szerepkör <select name="role">@foreach($roles as $key => $role)<option value="{{ $key }}" @selected(($restoreProfile ? old('role') : $person->role) === $key)>{{ $role }}</option>@endforeach</select></label>
                    <input type="hidden" name="supervisor" value="0">
                    <label class="check"><input type="checkbox" name="supervisor" value="1" @checked($restoreProfile ? old('supervisor') : $person->supervisor)> Rezidenst felügyelhet</label>
                    <label>Havi minimum óra <input type="number" name="minimum_hours" min="0" max="744" value="{{ $restoreProfile ? old('minimum_hours') : $person->minimum_hours }}"></label>
                    <label>Havi maximum óra <input type="number" name="maximum_hours" min="0" max="744" value="{{ $restoreProfile ? old('maximum_hours') : $person->maximum_hours }}"></label>
                    <button>Osztályprofil mentése</button>
                </form>
            </details></td><td>{{ $person->supervisor ? 'Igen' : '–' }}</td></tr>
    @empty<tr><td class="table-empty" colspan="4">Még nincs munkatárs.</td></tr>@endforelse</tbody>
</table></div>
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
        <li>{{ $people[$absence->person_id]->name }} · {{ \Carbon\CarbonImmutable::parse($absence->starts_at, 'UTC')->setTimezone('Europe/Budapest')->format('Y.m.d. H:i') }} – {{ \Carbon\CarbonImmutable::parse($absence->ends_at, 'UTC')->setTimezone('Europe/Budapest')->format('Y.m.d. H:i') }}</li>
    @empty<li>Még nincs rögzített távollét.</li>@endforelse</ul>
    @if($absences->previousPageUrl())<a href="{{ $absences->previousPageUrl() }}">Előző oldal</a>@endif
    @if($absences->nextPageUrl())<a href="{{ $absences->nextPageUrl() }}">Következő oldal</a>@endif
</details>
@endsection
