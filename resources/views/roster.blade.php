@extends('layout')
@section('title', 'Beosztás')
@section('content')
@php
    $zone = \App\Services\RosterRules::ZONE;
    $days = [];
    for ($day = $start; $day < $end; $day = $day->addDay()) $days[] = $day;
    $local = fn ($value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->setTimezone($zone);
    $issueCount = array_sum(array_map('count', $issues));
    $canPlan = app(\App\Services\DepartmentContext::class)->canPlan();
@endphp
<div class="page-heading">
    <div><h1>Beosztás</h1><p class="muted">Tervezet · {{ $start->format('Y. m. d.') }} – {{ $end->subDay()->format('Y. m. d.') }}</p></div>
    @if($canPlan)<div class="toolbar">
        <a class="button" href="{{ route('help.article', 'tervezo') }}">A tervező súgója</a>
        <a class="button {{ $mode === 'week' ? 'primary' : '' }}" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString()]) }}">Automatikus kiegészítés</a>
        @if($mode === 'month')
            <a class="button" href="{{ route('shift-templates', ['month' => $date->format('Y-m')]) }}">Műszakok sablonból</a>
            <a class="button primary" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString(), 'strategy' => 'replan']) }}">Hónap újratervezése</a>
        @endif
    </div>@endif
</div>
<nav class="tabs" aria-label="Beosztás nézete">
    @foreach(['week' => 'Heti', 'month' => 'Havi'] as $view => $label)
        <a href="{{ route('roster', ['view' => $view, 'date' => $date->toDateString()]) }}" @if($mode === $view) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<div class="toolbar">
    <a class="button" href="{{ route('roster', ['view' => $mode, 'date' => $previous->toDateString()]) }}">‹ Előző</a>
    <form method="get" action="{{ route('roster') }}">
        <input type="hidden" name="view" value="{{ $mode }}">
        <label>Dátum <input type="date" name="date" value="{{ $date->toDateString() }}" required></label>
        <button>Ugrás</button>
    </form>
    <a class="button" href="{{ route('roster', ['view' => $mode, 'date' => $end->toDateString()]) }}">Következő ›</a>
</div>
@if($canPlan)<details class="panel" @if(old('label')) open @endif>
    <summary>Új műszak</summary>
    <form class="fields" method="post" action="{{ route('shifts.create') }}">
        @csrf
        <label>Műszak neve <input name="label" required maxlength="120" value="{{ old('label') }}"></label>
        <label>Ellátási hely <input name="area" required maxlength="120" value="{{ old('area') }}"></label>
        <label>Kezdés <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $date->toDateString().'T07:00') }}"></label>
        <label>Befejezés <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $date->toDateString().'T19:00') }}"></label>
        <label>Minimum orvos <input type="number" name="doctor_minimum" min="0" max="100" required value="{{ old('doctor_minimum', 1) }}"></label>
        <label>Minimum szakdolgozó <input type="number" name="nurse_minimum" min="0" max="100" required value="{{ old('nurse_minimum', 1) }}"></label>
        @include('partials.competency-minimums', ['field' => 'skills', 'previous' => old('skill_shift') ? null : old('skills')])
        <label class="check"><input type="checkbox" name="night" value="1" @checked(old('night'))> Éjszakás műszak</label>
        <label class="check"><input type="checkbox" name="supervisor_required" value="1" @checked(old('supervisor_required'))> Kijelölt felügyelő minden szakaszban</label>
        <button class="primary">Műszak létrehozása</button>
    </form>
</details>
@endif
<section aria-labelledby="calendar-title">
    <div class="page-heading"><h2 id="calendar-title">Műszakok</h2>@if($canPlan)<a href="{{ route('help.article', 'szabalyok') }}">{{ $issueCount }} szabályjelzés</a>@endif</div>
    @if($shifts->isEmpty())<p class="muted">Ebben az időszakban még nincs rögzített műszak. Az Új műszak panelen adhatsz hozzá.</p>@endif
    <div class="calendar-scroll" tabindex="0" role="region" aria-label="Görgethető műszaknaptár"><div class="calendar">
        @foreach(['Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat', 'Vasárnap'] as $weekday)
            <div class="weekday" aria-hidden="true">{{ $weekday }}</div>
        @endforeach
        @foreach($days as $day)
        <section class="day @if($day->isWeekend()) weekend @endif" data-day="{{ $day->toDateString() }}" @if($loop->first) style="grid-column-start: {{ $day->dayOfWeekIso }}" @endif>
            <h3>{{ $day->locale('hu')->isoFormat('MM.DD. ddd') }}</h3>
            @foreach($shifts as $shift)
                @continue($local($shift->starts_at) >= $day->addDay() || $local($shift->ends_at) <= $day)
                @php
                    $rows = $assignments[$shift->id] ?? collect();
                    $assigned = $rows->pluck('person_id');
                    $codes = $rows->flatMap(fn ($row) => array_column(json_decode($row->time_segments ?? '[]', true), 'code'));
                    $overtime = $codes->contains('overtime');
                    $duty = $codes->contains('regular_duty') || $codes->contains('ordered_duty');
                    $continuation = $local($shift->starts_at) < $day;
                    [$state, $statusLabel] = match (true) {
                        isset($coverageMissing[$shift->id]) => ['critical', 'Fedezethiány'],
                        isset($issues[$shift->id]) => ['warning', 'Ütközés'],
                        $overtime => ['warning', 'Túlóra'],
                        $assigned->isNotEmpty() => ['covered', 'Lefedett'],
                        default => ['neutral', 'Nincs kiosztás'],
                    };
                @endphp
                @if($continuation)
                    <p class="continuation status-{{ $state }}">{{ $shift->label }} · folytatás<br><small>{{ $statusLabel }}</small></p>
                @endif
                @continue($continuation && $day->greaterThan($start))
                <details class="shift status-{{ $state }}" data-shift="{{ $shift->id }}" @if(session('active_shift') == $shift->id) open @endif>
                    <summary>
                        @if($canPlan)<span class="grip" draggable="true" aria-hidden="true">⠿</span>@endif
                        <strong>{{ $shift->label }}</strong>
                        <small>{{ $local($shift->starts_at)->format('m.d. H:i') }}–{{ $local($shift->ends_at)->format('m.d. H:i') }}</small>
                        <small>{{ $shift->area }} · {{ $assigned->count() }} fő</small>
                        <small class="shift-status">{{ $statusLabel }}@isset($issues[$shift->id]) · {{ count($issues[$shift->id]) }} jelzés @endisset</small>
                        @if($duty)<small class="duty-marker">Ügyelet</small>@endif
                    </summary>
                    @isset($issues[$shift->id])<ul class="warnings">@foreach($issues[$shift->id] as $issue)<li>{{ $issue }}</li>@endforeach</ul>@endisset
                    @if($canPlan)
                    <form class="assignment" method="post" action="{{ route('shifts.assign', $shift->id) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="version" value="{{ $shift->version }}">
                        <fieldset><legend>Munkatársak</legend>
                            @forelse($people as $person)
                                @continue(!$person->active && !$assigned->contains($person->id))
                                <label class="check"><input name="people[]" type="checkbox" value="{{ $person->id }}" @checked($assigned->contains($person->id))> {{ $person->name }}</label>
                            @empty
                                <a href="{{ route('people') }}">Munkatárs hozzáadása</a>
                            @endforelse
                        </fieldset>
                        <button class="primary">Kiosztás mentése</button>
                    </form>
                    <details class="assignment" @if((string) old('skill_shift') === (string) $shift->id) open @endif>
                        <summary>Kompetenciaminimumok</summary>
                        <form class="stack" method="post" action="{{ route('shifts.skills', $shift->id) }}">@csrf @method('PUT')
                            <input type="hidden" name="version" value="{{ $shift->version }}">
                            <input type="hidden" name="skill_shift" value="{{ $shift->id }}">
                            @include('partials.competency-minimums', ['field' => 'skills', 'previous' => (string) old('skill_shift') === (string) $shift->id ? old('skills') : null, 'encoded' => $shift->required_skills])
                            <button>Minimumok mentése</button>
                        </form>
                    </details>
                    @if($assigned->isNotEmpty())
                        <details class="assignment">
                            <summary>Rögzített kiosztások · {{ $rows->filter(fn ($row) => $row->is_locked || $row->time_segments !== null)->count() }}</summary>
                            @foreach($rows as $row)
                                <form class="stack" method="post" action="{{ route('shifts.assignment.lock', [$shift->id, $row->person_id]) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="version" value="{{ $shift->version }}">
                                    <input type="hidden" name="locked" value="{{ $row->is_locked ? 0 : 1 }}">
                                    <span>{{ $people[$row->person_id]->name }}</span>
                                    @if($row->time_segments !== null)
                                        <small>Jogcímbontás miatt megmarad</small>
                                    @else
                                        <button aria-label="{{ ($row->is_locked ? 'Feloldás' : 'Rögzítés').' – '.$people[$row->person_id]->name }}">{{ $row->is_locked ? 'Feloldás' : 'Rögzítés' }}</button>
                                    @endif
                                </form>
                            @endforeach
                        </details>
                        <details class="assignment">
                            <summary>Jogcímbontás</summary>
                            @foreach($assignments[$shift->id] as $assignment)
                                @include('partials.time-segments', ['member' => $people[$assignment->person_id]])
                            @endforeach
                        </details>
                    @endif
                    <form class="assignment move-form" method="post" action="{{ route('shifts.move', $shift->id) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="version" value="{{ $shift->version }}">
                        <input type="hidden" name="view" value="{{ $mode }}">
                        <label>Áthelyezés napja <input type="date" name="date" required value="{{ $local($shift->starts_at)->toDateString() }}"></label>
                        <button>Áthelyezés</button>
                    </form>
                    @elseif($assigned->isNotEmpty())
                        <ul>@foreach($people->only($assigned->all()) as $person)<li>{{ $person->name }}</li>@endforeach</ul>
                    @endif
                </details>
            @endforeach
        </section>
        @endforeach
    </div></div>
</section>
@if($canPlan)<section class="panel table-scroll" tabindex="0" aria-labelledby="hours-title">
    <div class="page-heading"><h2 id="hours-title">Havi órák</h2><a href="{{ route('work-time', ['date' => $date->toDateString()]) }}">Jogcímek és munkaidőkeret</a></div>
    @for($month = $start->startOfMonth(); $month < $end; $month = $month->addMonth())
        <table>
            <caption>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</caption>
            <thead><tr><th scope="col">Munkatárs</th><th scope="col">Tervezve</th><th scope="col">Óracél</th><th scope="col">Jelzés</th></tr></thead>
            <tbody>
            @forelse($people as $person)
                @php $worked = $hours[$month->format('Y-m')][$person->id]['work'] ?? 0; @endphp
                <tr><th scope="row">{{ $person->name }}</th><td>{{ \App\Services\WorkTime::format($worked) }}</td><td>{{ $person->minimum_hours ?? '–' }} / {{ $person->maximum_hours ?? '–' }}</td>
                <td>@if($person->maximum_hours !== null && $worked > $person->maximum_hours * 60) <span class="warning">Maximum felett</span> @elseif($person->minimum_hours !== null && $worked < $person->minimum_hours * 60) Minimum alatt @else – @endif</td></tr>
            @empty
                <tr><td colspan="4">Még nincs munkatárs.</td></tr>
            @endforelse
            </tbody>
        </table>
    @endfor
</section>
@endif
@endsection
