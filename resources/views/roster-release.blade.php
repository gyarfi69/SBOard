@extends('layout')
@section('title', 'Havi jóváhagyás')
@section('content')
@php
    $coverageMonth = $month->format('Y-m');
    $tab = 'release';
    $gapCount = $snapshot ? collect($snapshot['shifts'])->filter(fn ($shift) => $shift['gaps'] !== [])->count() : 0;
    $time = fn ($value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->tz(\App\Services\RosterRules::ZONE)->format('Y. m. d. H:i');
@endphp
<div class="page-heading">
    <div><h1>Havi jóváhagyás</h1><p class="muted">{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</p></div>
    <a data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'havi-jovahagyas') }}">A jóváhagyás súgója</a>
</div>
@include('partials.leadership-tabs')
@include('partials.shift-request-month', ['monthRoute' => 'roster.release', 'monthLabel' => 'A jóváhagyás hónapja'])
<section class="panel stack" aria-labelledby="release-draft">
    <div class="page-heading">
        <h2 id="release-draft">Jóváhagyási piszkozat</h2>
        <a href="{{ route('roster', ['view' => 'month', 'date' => $month->toDateString()]) }}">Havi munkapéldány</a>
    </div>
    @if(!$draft)
        <p>{{ $canPrepare ? 'A havi munkapéldány készen áll a jóváhagyási folyamat indítására.' : 'Jelenleg nincs jóváhagyásra váró havi piszkozat.' }}</p>
    @elseif($trial)
        <p class="notice">Excel-próbaterv · megtekinthető piszkozat</p>
        <p>{{ $trial['source'] }} · {{ count($snapshot['shifts']) }} célműszak · {{ $trial['seeds'] }} ellenőrzött Excel-kiosztás · {{ $trial['automatic'] }} tervezői kiegészítés</p>
        <p>{{ $trial['absences'] }} felismert Távol jelölés · {{ count($trial['request_outcomes']) }} leadott igény · {{ $gapCount }} műszak fedezeti hiánnyal</p>
        @if($trial['sample_profiles'] ?? [])
            <p class="notice">Próbaadatok · {{ count($trial['sample_profiles']) }} ápolói profil · {{ $trial['sample_nursing_minimum'] }} ápoló célműszakonként</p>
            <details class="dashboard-detail">
                <summary>Ápolói próbakövetelmények és profilok</summary>
                <ul>@foreach($trial['sample_nursing_positions'] as $position)
                    <li>{{ $position['label'] }} · {{ $position['count'] }} fő @if($position['skill']) · {{ $position['skill'] }} legalább {{ $position['level'] }}/10 @endif</li>
                @endforeach</ul>
                <ul>@foreach($trial['sample_profiles'] as $profile)
                    <li>{{ $profile['name'] }} · {{ $profile['maximum_hours'] }} óra/hó ·
                        {{ collect(\App\Services\Competencies::levels($profile['skills']))->map(fn ($level, $name) => $name.' '.$level.'/10')->join(', ') }}</li>
                @endforeach</ul>
            </details>
        @endif
        @unless($trial['nursing_defined'])
            <p class="notice warning">Az ápolói részhez nincs forrás szerinti létszámminimum. Aktív ápolói profilok az osztályon · {{ $trial['nursing_active'] }}. Az ápolói lefedettség nem számítható.</p>
        @endunless
        @if($trial['request_outcomes'])
            <details class="dashboard-detail">
                <summary>Igények eredménye · {{ collect($trial['request_outcomes'])->countBy('status')->map(fn ($total, $status) => $total.' '.mb_strtolower($status))->join(' · ') }}</summary>
                <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Januári igények eredménye">
                    <table class="data-table">
                        <thead><tr><th scope="col">Csoport</th><th scope="col">Dátum</th><th scope="col">Időszak</th><th scope="col">Igény</th><th scope="col">Eredmény</th></tr></thead>
                        <tbody>@foreach($trial['request_outcomes'] as $outcome)
                            @php
                                $entry = $outcome['request'];
                            @endphp
                            <tr>
                                <th scope="row">{{ ($outcome['role'] ?? null) === 'nurse' ? 'Ápolói' : 'Orvosi' }} @if($outcome['sample'] ?? false)<small>· Próbaigény</small>@endif</th>
                                <td>{{ $entry['day'] }}</td><td>{{ \App\Services\ShiftRequests::SCOPES[$entry['scope']] ?? 'Konkrét műszak' }}</td>
                                <td>{{ \App\Services\ShiftRequests::KINDS[$entry['kind']] }}</td><td>{{ $outcome['status'] }}</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
            </details>
        @endif
    @elseif(!$current)
        <p class="notice warning">A munkapéldány időközben változott. Indíts új jóváhagyást a friss beosztásból.</p>
    @endif
    @if($canPrepare)
        <form method="post" action="{{ route('roster.release.prepare') }}">
            @csrf
            <input type="hidden" name="month" value="{{ $coverageMonth }}">
            <button class="primary">{{ $draft ? 'Új jóváhagyás indítása' : 'Piszkozat jóváhagyásra küldése' }}</button>
        </form>
    @endif
    @if($draft)
        <p class="muted">Piszkozat #{{ $draft->id }} · {{ $time($draft->prepared_at) }} · {{ $actors[$draft->prepared_by] ?? '–' }}</p>
        <div class="dashboard-metrics">
            @foreach(['medical' => 'Orvosi jóváhagyás', 'nursing' => 'Ápolói jóváhagyás'] as $key => $label)
                @php
                    $approved = $draft->{$key.'_at'};
                @endphp
                <section class="panel dashboard-metric" data-approval-group="{{ $key }}">
                    <h3>{{ $label }}</h3>
                    @if($approved)
                        <p class="covered">Jóváhagyva · {{ $actors[$draft->{$key.'_by'}] ?? '–' }} · {{ $time($approved) }}</p>
                    @elseif($trial)
                        <p>{{ $key === 'nursing' && !$trial['nursing_defined'] ? 'Hiányzó ápolói tervezési adatok' : 'Próbaterv áttekintésre' }}</p>
                    @else
                        <p>Jóváhagyásra vár</p>
                        @if($current && $group === $key)
                            <form method="post" action="{{ route('roster.release.approve') }}">
                                @csrf
                                <input type="hidden" name="month" value="{{ $coverageMonth }}">
                                <input type="hidden" name="revision" value="{{ $draft->id }}">
                                <button class="primary">{{ $key === 'medical' ? 'Orvosi rész jóváhagyása' : 'Ápolói rész jóváhagyása' }}</button>
                            </form>
                        @endif
                    @endif
                </section>
            @endforeach
        </div>
        @if($snapshot['blocks'])
            <details class="notice error" @unless($trial) open @endunless>
                <summary>{{ count($snapshot['blocks']) }} {{ $trial ? 'ütközés vagy kizárási ok' : 'közzétételt akadályozó ütközés' }}</summary>
                <ul>@foreach($snapshot['blocks'] as $block)<li>{{ $block }}</li>@endforeach</ul>
            </details>
        @endif
        @if($trial && $trial['questions'])
            <details class="dashboard-detail">
                <summary>{{ count($trial['questions']) }} tisztázandó jelölés</summary>
                <ul>@foreach($trial['questions'] as $question)<li>{{ $question }}</li>@endforeach</ul>
            </details>
        @endif
        @if($trial && $gapCount)
            <details class="dashboard-detail">
                <summary>Fennmaradó fedezeti hiányok · {{ $gapCount }} műszak</summary>
                <ul>@foreach(collect($snapshot['shifts'])->filter(fn ($shift) => $shift['gaps'] !== []) as $shift)
                    <li>{{ $time($shift['starts']) }} · {{ $shift['label'] }} · {{ implode(' ', $shift['gaps']) }}</li>
                @endforeach</ul>
            </details>
        @endif
        <details class="dashboard-detail">
            <summary>Műszakok és kiosztások · {{ $gapCount }} műszak fedezeti hiánnyal</summary>
            @include('partials.roster-revision-table', ['review' => true])
        </details>
        @if($current && $canPublish && $draft->medical_at && $draft->nursing_at && !$snapshot['blocks'])
            <form class="stack" method="post" action="{{ route('roster.release.publish') }}">
                @csrf
                <input type="hidden" name="month" value="{{ $coverageMonth }}">
                <input type="hidden" name="revision" value="{{ $draft->id }}">
                @if($gapCount)<label class="check"><input type="checkbox" name="acknowledge_gaps" value="1" required> Ellenőriztem a fennmaradó fedezeti hiányokat.</label>@endif
                <label class="check"><input type="checkbox" name="confirmed" value="1" required> A jóváhagyott beosztás megjelenhet a munkatársaknak.</label>
                <div><button class="primary">Beosztás közzététele</button></div>
            </form>
        @endif
    @endif
</section>
@if($versions->isNotEmpty())
    <section class="panel stack">
        <h2>Közzétett változatok</h2>
        <ul>@foreach($versions as $version)
            <li><a href="{{ route('roster.published', ['month' => $coverageMonth, 'version' => $version->version]) }}">v{{ $version->version }} · {{ $time($version->published_at) }}</a></li>
        @endforeach</ul>
    </section>
@endif
@endsection
