@extends('layout')
@section('title', 'Beosztás')
@section('content')
@php
    $zone = \App\Services\RosterRules::ZONE;
    $days = [];
    for ($day = $start; $day < $end; $day = $day->addDay()) $days[] = $day;
    $local = fn ($value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->setTimezone($zone);
    $issueCount = array_sum(array_map('count', $issues));
    $workspace = app(\App\Services\DepartmentContext::class);
    $canPlan = $workspace->canPlan();
    $canAssign = $canPlan || $workspace->rosterGroup() !== null;
    $editablePeople = $people->filter(fn ($person) => $workspace->canAssign($person->role));
    $periodQuery = ['section' => $section, 'view' => $mode, 'date' => $date->toDateString()];
    $hoursPage = reset($hoursPages) ?: null;
    $periodFilters = $hoursPage ? array_diff_key($hoursPage->getOptions()['query'], $periodQuery) : [];
@endphp
<div class="page-heading" data-roster-period-heading>
    <div><h1>Beosztás</h1><p class="muted">Tervezet · {{ $start->format('Y. m. d.') }} – {{ $end->subDay()->format('Y. m. d.') }}</p></div>
    @if($canAssign && $section === 'calendar')<div class="toolbar">
        <a class="button" data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'tervezo') }}">A tervező súgója</a>
        <a class="button {{ $mode === 'week' ? 'primary' : '' }}" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString()]) }}">Automatikus kiegészítés</a>
        @if($canPlan && $mode === 'month')
            <a class="button" href="{{ route('shift-templates', ['month' => $date->format('Y-m')]) }}">Műszakok sablonból</a>
            <a class="button primary" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString(), 'strategy' => 'replan']) }}">Hónap újratervezése</a>
        @elseif($mode === 'month')
            <a class="button primary" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString(), 'strategy' => 'replan']) }}">Hónap újratervezése</a>
        @endif
        @if($mode === 'month')
            <a class="button" href="{{ route('roster.release', ['month' => $date->format('Y-m')]) }}">Havi jóváhagyás</a>
        @endif
    </div>@endif
</div>
<nav class="roster-section-nav" aria-label="Beosztás témái" data-roster-section-nav>
    <ul>
        @foreach($sections as $key => $title)
            <li><a href="{{ route('roster', ['section' => $key] + $periodQuery) }}" @if($key === $section) aria-current="page" @endif>{{ $title }}</a></li>
        @endforeach
    </ul>
</nav>
@if($section !== 'calendar')
<nav class="tabs" aria-label="Beosztás nézete" data-roster-period-tabs>
    @foreach(['week' => 'Heti', 'month' => 'Havi'] as $view => $label)
        <a href="{{ route('roster', ['view' => $view] + $periodQuery + $periodFilters) }}" @if($mode === $view) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@include('partials.roster-period-controls')
@endif
@if(in_array($section, ['medical', 'nursing'], true))
    @include('partials.roster-team-tables', ['group' => $section, 'title' => $sections[$section]])
@endif
@if($section === 'absence')
    @include('partials.shift-absence-form', ['eligiblePeople' => $editablePeople, 'blockedDate' => $date->toDateString(), 'open' => true])
@endif
@if($section === 'calendar')
@if($canPlan)<details class="panel" @if(old('label')) open @endif>
    <summary>Új műszak</summary>
    <form class="fields" method="post" action="{{ route('shifts.create') }}" data-new-shift>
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
        @include('partials.shift-positions-editor', ['positionRows' => old('positions', [])])
    <button class="primary">Műszak létrehozása</button>
    </form>
</details>
@endif
<p class="notice" data-assignment-feedback role="status" hidden></p>
@if($canAssign)
    <dialog class="assignment-dialog" data-assignment-dialog aria-labelledby="assignment-dialog-title">
        <div class="page-heading shift-dialog-header">
            <h2 id="assignment-dialog-title">Munkatársak kijelölése</h2>
            <button type="button" data-shift-dialog-close aria-label="Ablak bezárása">Bezárás</button>
        </div>
        <p data-assignment-context class="muted"></p>
        <div data-assignment-body></div>
    </dialog>
@endif
<section aria-labelledby="calendar-title">
    <div class="page-heading"><h2 id="calendar-title" tabindex="-1">Műszakok</h2>@if($canPlan)<a data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'szabalyok') }}"><span data-assignment-issue-count>{{ $issueCount }} szabályjelzés</span></a>@endif</div>
    <nav class="tabs" aria-label="Beosztás nézete" data-roster-period-tabs>
        @foreach(['week' => 'Heti', 'month' => 'Havi'] as $view => $label)
            <a href="{{ route('roster', ['view' => $view] + $periodQuery) }}" @if($mode === $view) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($mode === 'month')
        <div class="toolbar" data-matrix-link><a class="button" href="{{ route('roster.matrix', ['month' => $date->format('Y-m')]) }}">Havi ügyeleti mátrix</a></div>
    @endif
    @include('partials.roster-period-controls', ['calendarPager' => true])
    <div data-calendar-period-content>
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
                    <p data-shift-continuation="{{ $shift->id }}" class="continuation status-{{ $state }}">{{ $shift->label }} · folytatás<br><small>{{ $statusLabel }}</small></p>
                @endif
                @continue($continuation && $day->greaterThan($start))
                <details id="muszak-{{ $shift->id }}" class="shift status-{{ $state }}" data-shift="{{ $shift->id }}" @if(session('active_shift') == $shift->id) open @endif>
                    <summary>
                        @if($canPlan)<span class="grip" draggable="true" aria-hidden="true">⠿</span>@endif
                        <strong>{{ $shift->label }}</strong>
                        <small>{{ $local($shift->starts_at)->format('m.d. H:i') }}–{{ $local($shift->ends_at)->format('m.d. H:i') }}</small>
                        <small>{{ $shift->area }} · {{ $assigned->count() }} fő</small>
                        <small class="shift-status">{{ $statusLabel }}@isset($issues[$shift->id]) · {{ count($issues[$shift->id]) }} jelzés @endisset</small>
                        @if($duty)<small class="duty-marker">Ügyelet</small>@endif
                    </summary>
                    <p class="notice" data-shift-saved role="status" hidden></p>
                    @if($canAssign)
                    <div class="shift-actions">
                    <button class="assignment assignment-trigger" type="button" data-assignment-open aria-haspopup="dialog" hidden>
                        <span>Munkatársak</span><span aria-hidden="true">⌄</span>
                    </button>
                    <details class="assignment" data-assignment-fallback>
                    <summary>Munkatársak</summary>
                    <form class="assignment" data-assignment-form method="post" action="{{ route('shifts.assign', $shift->id) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="version" value="{{ $shift->version }}">
                        <label data-assignment-search hidden>Keresés név szerint <input type="search" autocomplete="off"></label>
                        <fieldset><legend>Munkatársak</legend>
                            <div class="assignment-options">
                            @forelse($editablePeople as $person)
                                @continue(!$person->active && !$assigned->contains($person->id))
                                <label class="check" data-assignment-option><input name="people[]" type="checkbox" value="{{ $person->id }}" @checked($assigned->contains($person->id))> {{ $person->name }}</label>
                            @empty
                                @if($canPlan)<a href="{{ route('people') }}">Munkatárs hozzáadása</a>@else Nincs tervezhető munkatárs. @endif
                            @endforelse
                            </div>
                            <p data-assignment-empty hidden>Nincs találat.</p>
                        </fieldset>
                        <p data-assignment-error role="alert" hidden></p>
                        <div class="assignment-actions">
                            <button type="button" data-assignment-cancel hidden>Mégse</button>
                            <button type="submit" class="primary">Kiosztás mentése</button>
                        </div>
                    </form>
                    </details>
                    @if($assigned->intersect($editablePeople->keys())->isNotEmpty())
                        <button class="assignment assignment-trigger" type="button" data-presence-open aria-haspopup="dialog" hidden>
                            <span>Jelenlét és jogcím</span><span aria-hidden="true">⌄</span>
                        </button>
                        <details class="assignment" data-presence-fallback>
                            <summary>Jelenlét és jogcím</summary>
                            <div class="presence-editors">
                            @foreach($assignments[$shift->id] as $assignment)
                                @continue(!$editablePeople->has($assignment->person_id))
                                @include('partials.time-segments', ['member' => $people[$assignment->person_id]])
                            @endforeach
                            </div>
                        </details>
                    @else
                        <div class="assignment" data-presence-empty>
                            <strong>Jelenlét és jogcím</strong>
                            <small>{{ $editablePeople->isEmpty() ? 'Nincs kijelölhető munkatárs.' : 'A fenti Munkatársak gombbal jelölj ki valakit, majd mentsd a kiosztást.' }}</small>
                        </div>
                    @endif
                    @if($canPlan || $assigned->intersect($editablePeople->keys())->isNotEmpty())
                    <details class="assignment shift-more">
                    <summary>További műveletek</summary>
                    @if($canPlan)
                    <details class="assignment" @if((string) old('skill_shift') === (string) $shift->id) open @endif>
                        <summary>Műszakkövetelmények</summary>
                        <form class="stack" method="post" action="{{ route('shifts.skills', $shift->id) }}">@csrf @method('PUT')
                            <input type="hidden" name="version" value="{{ $shift->version }}">
                            <input type="hidden" name="skill_shift" value="{{ $shift->id }}">
                            @include('partials.competency-minimums', ['field' => 'skills', 'previous' => (string) old('skill_shift') === (string) $shift->id ? old('skills') : null, 'encoded' => $shift->required_skills])
                            @include('partials.shift-positions-editor', ['positionRows' => (string) old('skill_shift') === (string) $shift->id ? old('positions', []) : \App\Services\ShiftPositions::read($shift->required_positions)])
                            <button>Követelmények mentése</button>
                        </form>
                    </details>
                    @endif
                    @if($assigned->intersect($editablePeople->keys())->isNotEmpty())
                        <details class="assignment">
                            <summary>Rögzített kiosztások · {{ $rows->filter(fn ($row) => \App\Services\WorkTime::isFixed($row))->count() }}</summary>
                            @foreach($rows as $row)
                                @continue(!$editablePeople->has($row->person_id))
                                <form class="stack" method="post" action="{{ route('shifts.assignment.lock', [$shift->id, $row->person_id]) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="version" value="{{ $shift->version }}">
                                    <input type="hidden" name="locked" value="{{ $row->is_locked ? 0 : 1 }}">
                                    <span>{{ $people[$row->person_id]->name }}</span>
                                    @if($row->presence_from !== null || $row->position_label !== null)
                                        <small>A jelenléti idő vagy a kijelölt hely miatt megmarad</small>
                                    @elseif($row->time_segments !== null)
                                        <small>Jogcímbontás miatt megmarad</small>
                                    @else
                                        <button aria-label="{{ ($row->is_locked ? 'Feloldás' : 'Rögzítés').' – '.$people[$row->person_id]->name }}">{{ $row->is_locked ? 'Feloldás' : 'Rögzítés' }}</button>
                                    @endif
                                </form>
                            @endforeach
                        </details>
                    @endif
                    @if($canPlan)
                    <form class="assignment move-form" method="post" action="{{ route('shifts.move', $shift->id) }}">
                        @csrf @method('PUT')
                        <input type="hidden" name="version" value="{{ $shift->version }}">
                        <input type="hidden" name="view" value="{{ $mode }}">
                        <label>Áthelyezés napja <input type="date" name="date" required value="{{ $local($shift->starts_at)->toDateString() }}"></label>
                        <button>Áthelyezés</button>
                    </form>
                    @endif
                    </details>
                    @endif
                    </div>
                    @endif
                    @if($assigned->isNotEmpty())
                        <ul>@foreach($people->only($assigned->all()) as $person)<li>{{ $person->name }}</li>@endforeach</ul>
                    @endif
                    <div data-shift-warnings>@isset($issues[$shift->id])<ul class="warnings">@foreach($issues[$shift->id] as $issue)<li>{{ $issue }}</li>@endforeach</ul>@endisset</div>
                </details>
            @endforeach
        </section>
        @endforeach
    </div></div>
    </div>
</section>
@endif
@if($section === 'hours')<section class="panel" aria-labelledby="hours-title" data-staff-directory="hours">
    <div class="page-heading"><h2 id="hours-title" tabindex="-1">Havi órák</h2><a href="{{ route('work-time', ['date' => $date->toDateString()]) }}">Jogcímek és munkaidőkeret</a></div>
    @include('partials.staff-table-search', ['tablePage' => $hoursPage, 'searchName' => 'hours_q', 'searchTerm' => $hoursTerm, 'roleName' => 'hours_role', 'searchLabel' => 'Név'])
    <div data-staff-search-results>
    @include('partials.staff-table-summary', ['tablePage' => $hoursPage, 'sizeName' => 'hours_size', 'tableLabel' => 'Havi órák', 'allowSortReset' => true])
    @for($month = $start->startOfMonth(); $month < $end; $month = $month->addMonth())
        @php
            $monthKey = $month->format('Y-m');
            $monthPage = $hoursPages[$monthKey];
        @endphp
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }} – havi órák">
        <table class="data-table" data-hours-table>
            <caption>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</caption>
            <thead><tr>
                @include('partials.staff-sort-heading', ['tablePage' => $monthPage, 'sortPrefix' => 'hours', 'column' => 'name', 'heading' => 'Név'])
                @include('partials.staff-sort-heading', ['tablePage' => $monthPage, 'sortPrefix' => 'hours', 'column' => 'role', 'heading' => 'Szerepkör'])
                @include('partials.staff-sort-heading', ['tablePage' => $monthPage, 'sortPrefix' => 'hours', 'column' => 'planned', 'heading' => 'Tervezve', 'numeric' => true])
                <th scope="col" class="table-number">Óracél (min. / max.)</th>
                @include('partials.staff-sort-heading', ['tablePage' => $monthPage, 'sortPrefix' => 'hours', 'column' => 'status', 'heading' => 'Jelzés'])
            </tr></thead>
            <tbody>
            @forelse($monthPage as $person)
                @php
                    $worked = $hours[$monthKey][$person->id]['work'] ?? 0;
                    [$tone, $label] = \App\Services\WorkTime::monthlyTargetStatus($person, $worked);
                @endphp
                <tr><th scope="row">{{ $person->name }}</th><td>{{ \App\Services\StaffTablePage::ROLE_LABELS[$person->role] }}</td><td class="table-number">{{ \App\Services\WorkTime::format($worked) }}</td><td class="table-number">{{ $person->minimum_hours ?? '–' }} / {{ $person->maximum_hours ?? '–' }}</td>
                <td><span class="hours-badge hours-badge--{{ $tone }}">{{ $label }}</span></td></tr>
            @empty
                <tr><td class="table-empty" colspan="5">{{ $people->isEmpty() ? 'Még nincs munkatárs.' : 'Nincs találat a szűrésre.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    @endfor
    @include('partials.staff-table-pagination', ['tablePage' => $hoursPage, 'tableLabel' => 'Havi órák'])
    </div>
</section>
@endif
@endsection
