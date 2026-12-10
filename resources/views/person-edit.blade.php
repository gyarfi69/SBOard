@extends('layout')
@section('title', 'Munkatársi profil szerkesztése')
@section('content')
@php $roles = ['doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', 'other' => 'Egyéb']; @endphp
<a href="{{ $backUrl }}">{{ $backToAdmin ? '‹ Vissza az osztály munkatársaihoz' : '‹ Vissza a munkatársakhoz' }}</a>
<h1>{{ $profile->name }} profilja</h1>
<p class="muted">{{ app(\App\Services\DepartmentContext::class)->department->name }}</p>
<form class="stack" method="post" action="{{ route('people.skills', ['person' => $profile->id] + $returnContext) }}">
    @csrf @method('PUT')
    <input type="hidden" name="skill_person" value="{{ $profile->id }}">
    <fieldset class="panel profile-section">
        <legend>Alapadatok</legend>
        <div class="fields">
            <label>Név <input name="name" value="{{ old('name', $profile->name) }}" maxlength="120" required></label>
            <label>Excel-kód
                <input name="import_code" maxlength="40" autocomplete="off" value="{{ old('import_code', $profile->import_code) }}" aria-describedby="excel-code-hint @error('import_code') excel-code-error @enderror" @error('import_code') aria-invalid="true" @enderror>
                <small id="excel-code-hint">Opcionális. Betűvel kezdődjön, utána betűk vagy számok szerepelhetnek. Osztályonként egyedi.</small>
                @error('import_code')<span class="critical" id="excel-code-error">{{ $message }}</span>@enderror
            </label>
            @if(auth()->user()->is_superadmin)
                <label>Tervezhetőség
                    <select name="active">
                        <option value="1" @selected((bool) old('active', $profile->active))>Aktív</option>
                        <option value="0" @selected(!(bool) old('active', $profile->active))>Inaktív</option>
                    </select>
                </label>
            @else
                <div><strong>Tervezhetőség</strong><br>{{ $profile->active ? 'Aktív' : 'Inaktív' }}</div>
            @endif
        </div>
    </fieldset>
    <fieldset class="panel profile-section">
        <legend>Szakmai szerepkör</legend>
        <div class="fields">
            <label>Osztályon betöltött szerepkör
                <select name="role">@foreach($roles as $key => $role)<option value="{{ $key }}" @selected(old('role', $profile->role) === $key)>{{ $role }}</option>@endforeach</select>
            </label>
            <input type="hidden" name="supervisor" value="0">
            <label class="check"><input type="checkbox" name="supervisor" value="1" @checked(old('supervisor', $profile->supervisor))> Rezidenst felügyelhet</label>
        </div>
        @include('partials.competency-minimums', ['field' => 'skills', 'counted' => false, 'previous' => old('skill_person') ? old('skills', []) : null, 'encoded' => $profile->skills])
    </fieldset>
    <fieldset class="panel profile-section">
        <legend>Havi tervezési órák</legend>
        <div class="fields">
            <label>Minimum óra <input type="number" name="minimum_hours" min="0" max="744" value="{{ old('minimum_hours', $profile->minimum_hours) }}"></label>
            <label>Maximum óra <input type="number" name="maximum_hours" min="0" max="744" value="{{ old('maximum_hours', $profile->maximum_hours) }}"></label>
        </div>
    </fieldset>
    <div class="profile-actions">
        <a class="button" href="{{ $backUrl }}">Vissza</a>
        <button class="primary">Osztályprofil mentése</button>
    </div>
</form>
@endsection
