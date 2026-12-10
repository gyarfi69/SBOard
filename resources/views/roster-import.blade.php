@extends('layout')
@section('title', 'Excel-import előnézete')
@section('content')
<script defer src="{{ asset('roster-import.js') }}?v=staff-directory"></script>
@php $monthValue = $month->format('Y-m'); @endphp
<div class="page-heading">
    <div>
        <a href="{{ route('roster.matrix', ['month' => $monthValue]) }}">‹ Havi ügyeleti mátrix</a>
        <h1>Excel-import előnézete</h1>
    </div>
</div>
<section class="panel" aria-labelledby="upload-title">
    <h2 id="upload-title">Munkafüzet kiválasztása</h2>
    <p>A kiválasztott hónap azonos nevű SBO-lapját olvassa be a rendszer. Az előnézet adatai az ellenőrzésre szolgálnak.</p>
    <form id="roster-import-form" method="post" class="fields" enctype="multipart/form-data" action="{{ route('roster.import', ['month' => $monthValue]) }}">
        @csrf
        <label>Hónap <input name="month" type="month" value="{{ old('month', $monthValue) }}" required></label>
        <label>Excel-munkafüzet (.xlsx) <input name="workbook" type="file" accept=".xlsx" @if(!$restored) required @endif></label>
        <button class="primary">Előnézet készítése</button>
    </form>
    <p role="alert" class="notice error" data-import-error @if(!$error) hidden @endif>{{ $error }}</p>
    <p role="status" data-import-progress></p>
</section>
<dialog class="assignment-dialog" data-import-handoff-dialog aria-labelledby="import-handoff-title">
    <div class="page-heading shift-dialog-header">
        <h2 id="import-handoff-title">Műszakon belüli váltás</h2>
        <button type="button" data-import-handoff-close>Bezárás</button>
    </div>
    <p data-import-handoff-context class="muted"></p>
    <form class="stack" data-import-handoff-form>
        <div data-import-handoff-fields class="stack"></div>
        <p data-import-handoff-error role="alert" class="notice error" hidden></p>
        <div class="assignment-actions">
            <button type="button" data-import-handoff-remove hidden>Felbontás törlése</button>
            <button type="submit" class="primary">Váltás ellenőrzése</button>
        </div>
    </form>
</dialog>
<div data-import-result>
@if($preview !== null)
    <input type="hidden" name="draft_version" value="{{ $version }}" form="roster-import-form">
    @if($restored)<input type="hidden" name="draft_source" value="1" form="roster-import-form">@endif
    <div class="page-heading">
        <p data-import-draft-status role="status">
            @if($saved) Piszkozat mentve.
            @elseif($restored && request()->isMethod('GET')) Mentett piszkozat megnyitva.
            @elseif($restored) Előnézet mentett piszkozat alapján. A mostani módosítások külön menthetők.
            @elseif($version > 0) Előnézet új fájlból. A mentés lecseréli az erre a hónapra mentett saját piszkozatodat.
            @else Előnézet. A piszkozat külön menthető.
            @endif
        </p>
        <div class="toolbar">
            <button type="submit" name="intent" value="save" form="roster-import-form" class="primary">Piszkozat mentése</button>
            @if($version > 0)<a href="{{ route('roster.import', ['month' => $monthValue]) }}">Mentett piszkozat megnyitása</a>
                <a class="button" href="{{ route('roster.import.transfer', ['month' => $monthValue]) }}">Átvételi csomag ellenőrzése</a>
            @endif
        </div>
    </div>
    @if($dropped)
        <p class="notice warning">{{ $dropped }} egyeztetést vagy váltást újra meg kell adni, mert a mentett munkatárs már nem választható ebben az osztályban.</p>
    @endif
    <p class="notice" tabindex="-1" data-import-summary data-assignments="{{ count($preview['assignments']) }}" data-absences="{{ count($preview['absences']) }}" data-questions="{{ count($preview['questions']) }}">
        <strong>{{ $preview['sheet'] }}</strong> · {{ count($preview['assignments']) }} felismert kiosztás ·
        {{ count($preview['absences']) }} felismert Távol jelölés · {{ count($preview['questions']) }} tisztázandó cella
    </p>
    <nav class="toolbar" aria-label="Előnézet szakaszai">
        <a href="#import-directory">Névjegyzék és Excel-kódok</a>
        @if($preview['reconciliation'] !== [])<a href="#import-mapping">Monogramok egyeztetése</a>@endif
        @if($preview['staff']->isNotEmpty() && $preview['splitCandidates'] !== [])<a href="#import-handoffs">Váltások felbontása</a>@endif
        <a href="#import-targets">Célműszakok előnézete</a>
        <a href="#import-comparison">Összevetés a beosztással</a>
        <a href="#import-final-review">Kijelölések végső előnézete</a>
        <a href="#import-assignments">Kiosztások</a>
        <a href="#import-absences">Távol jelölések</a>
        <a href="#import-questions">Tisztázandó cellák</a>
    </nav>
    @include('partials.import-staff-directory')
    @if($preview['reconciliation'] !== [])
    <section class="panel" aria-labelledby="import-mapping">
        <h2 id="import-mapping">Monogramok egyeztetése</h2>
        <p>Válassz munkatársat a monogramhoz. A választás a kiválasztott lap minden előfordulására érvényes az előnézetben.</p>
        <noscript><p>Az egyeztetések alkalmazása előtt válaszd ki újra ugyanazt a munkafüzetet.</p></noscript>
        @if($preview['staff']->isEmpty())
            <p class="notice">Ebben az osztályban nincs aktív munkatárs, akihez hozzárendelhetnéd a monogramokat.</p>
        @else
        @php
            $duplicateNames = $preview['staff']->countBy('name');
            $roles = ['doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', 'other' => 'Egyéb'];
        @endphp
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-mapping">
            <table class="data-table">
                <thead><tr><th scope="col">Monogram</th><th scope="col">Név a munkafüzetben</th><th scope="col">Érintett cellák</th><th scope="col">SBOard-munkatárs</th></tr></thead>
                <tbody>
                @foreach($preview['reconciliation'] as $key => $entry)
                    <tr>
                        <th scope="row">{{ $entry['code'] }}</th>
                        <td>{{ implode(', ', $entry['names']) ?: 'Nincs a névjegyzékben' }}</td>
                        <td>{{ implode(', ', $entry['cells']) }}</td>
                        <td>
                            <select name="mapping[{{ $key }}]" form="roster-import-form" aria-label="Munkatárs ehhez a monogramhoz: {{ $entry['code'] }}">
                                <option value="">Egyeztetendő</option>
                                @foreach($preview['staff'] as $person)
                                    <option value="{{ $person->id }}" @selected($entry['selected'] === (int) $person->id)>{{ $person->name }} · {{ $roles[$person->role] }}{{ $duplicateNames[$person->name] > 1 ? ' · #'.$person->id : '' }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="fields">
            <button type="submit" form="roster-import-form" class="primary">Egyeztetések alkalmazása</button>
        </div>
        @endif
    </section>
    @endif
    @if($preview['staff']->isNotEmpty() && $preview['splitCandidates'] !== [])
        @include('partials.import-handoffs')
    @endif
    @include('partials.import-targets')
    @include('partials.import-comparison')
    @include('partials.import-final-review')
    <section class="panel" aria-labelledby="import-assignments">
        <h2 id="import-assignments">Felismert kiosztások</h2>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-assignments">
            <table class="data-table">
                <thead><tr><th scope="col">Cella</th><th scope="col">Nap</th><th scope="col">Műszak</th><th scope="col">Műszakhely</th><th scope="col">Munkafüzet szerinti név</th><th scope="col">SBOard-egyezés</th></tr></thead>
                <tbody>
                @forelse($preview['assignments'] as $entry)
                    <tr>
                        <th scope="row">{{ $entry['cell'] }}</th><td>{{ $entry['date'] }}</td><td>{{ $entry['time'] }} @isset($entry['presence'])<br><small>Jelenlét: {{ $entry['presence'] }}</small>@endisset</td><td>{{ $entry['position'] }}</td>
                        <td>@isset($entry['presence']) Kézi váltás @else {{ $entry['name'] ?? '–' }} <small>({{ $entry['code'] }})</small> @endisset</td>
                        <td>
                            @if($entry['profile'] !== null)
                                {{ $entry['profile'] }} <small>· {{ $entry['manual'] ? 'Kézzel hozzárendelve' : (($entry['byCode'] ?? false) ? 'Excel-kód alapján egyezik' : 'Név alapján egyezik') }}</small>
                            @else
                                Egyeztetendő
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">Nincs felismert kiosztás.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel" aria-labelledby="import-absences">
        <h2 id="import-absences">Felismert Távol jelölések</h2>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-absences">
            <table class="data-table">
                <thead><tr><th scope="col">Cella</th><th scope="col">Nap</th><th scope="col">Munkafüzet szerinti név</th><th scope="col">Tiltás</th><th scope="col">SBOard-egyezés</th></tr></thead>
                <tbody>
                @forelse($preview['absences'] as $entry)
                    <tr>
                        <th scope="row">{{ $entry['cell'] }}</th><td>{{ $entry['date'] }}</td>
                        <td>{{ $entry['name'] ?? '–' }} <small>({{ $entry['code'] }})</small></td>
                        <td>{{ \App\Services\RosterRules::ABSENCE_SCOPES[$entry['scope']] }}</td>
                        <td>
                            @if($entry['profile'] !== null)
                                {{ $entry['profile'] }} <small>· {{ $entry['manual'] ? 'Kézzel hozzárendelve' : (($entry['byCode'] ?? false) ? 'Excel-kód alapján egyezik' : 'Név alapján egyezik') }}</small>
                            @else
                                Egyeztetendő
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Nincs felismert Távol jelölés.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel" aria-labelledby="import-questions">
        <h2 id="import-questions">Tisztázandó cellák</h2>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-questions">
            <table class="data-table">
                <thead><tr><th scope="col">Cella</th><th scope="col">Egyeztetendő részlet</th></tr></thead>
                <tbody>
                @forelse($preview['questions'] as $cell => $messages)
                    <tr>
                        <th scope="row">{{ $cell }}</th>
                        <td>
                            <ul>@foreach($messages as $message)<li>{{ $message }}</li>@endforeach</ul>
                            @if($preview['staff']->isNotEmpty() && isset($preview['splitCandidates'][$cell]) && ($preview['splitCandidates'][$cell]['compound'] || isset($preview['appliedSplits'][$cell])))
                                <button type="button" data-import-handoff-open="{{ $cell }}" aria-haspopup="dialog">Váltás szerkesztése</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2">Nincs tisztázandó cella.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endif
</div>
@endsection
