@extends('layout')
@section('title', 'Vezetői irányítópult')
@section('content')
@php
    $roleNames = ['doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', 'other' => 'Egyéb'];
    $scopeLabel = match ($group) { 'medical' => 'Orvosi csapat', 'nursing' => 'Ápolói csapat', default => 'Teljes osztály' };
    $hours = fn (int $minutes) => \App\Services\WorkTime::format($minutes);
    $percent = fn (float $value) => number_format($value, 1, ',', ' ').' %';
@endphp
<div class="page-heading">
    <div><h1>Vezetői irányítópult</h1><p class="muted">{{ $scopeLabel }}</p></div>
    <a data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'vezetoi-iranyitopult') }}">Az irányítópult súgója</a>
</div>
@include('partials.leadership-tabs')
@if($tab === 'overview')
<div class="dashboard-metrics">
    <a class="panel dashboard-metric" href="{{ route('leadership', ['tab' => 'workload', 'coverage_month' => $coverageMonth]) }}">
        <strong class="{{ $overMaximum ? 'warning' : 'neutral' }}">{{ $overMaximum }}</strong>
        <span>Munkatárs a havi órakorlát felett</span>
        <small>{{ $currentMonth->locale('hu')->isoFormat('YYYY. MMMM') }}</small>
    </a>
    <a class="panel dashboard-metric" href="{{ route('leadership', ['tab' => 'requests', 'coverage_month' => $coverageMonth]) }}">
        <strong>{{ $missingRequests->count() }}</strong>
        <span>Munkatárstól még nincs igény</span>
        <small>{{ $nextMonth->locale('hu')->isoFormat('YYYY. MMMM') }}</small>
    </a>
    <a class="panel dashboard-metric" href="{{ route('leadership', ['tab' => 'coverage', 'coverage_month' => $coverageMonth]) }}">
        <strong class="{{ $gapDays ? 'critical' : 'neutral' }}">{{ $gapDays }}</strong>
        <span>Nap létszámhiánnyal</span>
        <small>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }} · {{ $emptyDays }} nap műszakadat nélkül</small>
    </a>
</div>
@endif

@if(in_array($tab, ['overview', 'coverage'], true))
<section class="panel stack" aria-labelledby="vezetoi-lefedettseg">
    <div class="page-heading">
        <div><h2 id="vezetoi-lefedettseg">Napi lefedettség</h2><p class="muted">A hiány aránya a szükséges és a betöltetlen munkaórákból számítva.</p></div>
        <div class="toolbar">
            <a class="button" href="{{ route('leadership', ['tab' => $tab, 'coverage_month' => $currentMonth->format('Y-m')]) }}">Aktuális hónap</a>
            <a class="button" href="{{ route('leadership', ['tab' => $tab, 'coverage_month' => $nextMonth->format('Y-m')]) }}">Következő hónap</a>
        </div>
    </div>
    <form class="toolbar" method="get" action="{{ route('leadership') }}#vezetoi-lefedettseg">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>Lefedettség hónapja <input type="month" name="coverage_month" value="{{ $coverageMonth }}" required></label>
        <button>Mutatás</button>
    </form>
    @if($emptyDays === count($days))
        <p class="notice">Erre a hónapra még nincs rögzített műszak. A napi lefedettség a műszakok létrehozása után számítható.</p>
    @else
        <p class="muted">{{ $flaggedShifts }} műszak szabályjelzéssel a teljes osztályon. A szakmai hiány jelzése a kompetencia, a kijelölt műszakhely és a felügyelet ellenőrzését foglalja össze.</p>
        @include('partials.leadership-chart')
    @endif
    @if($tab === 'coverage')
    <details class="dashboard-detail">
    <summary>Napi értékek táblázatban</summary>
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="vezetoi-lefedettseg">
        <table class="data-table">
            <thead><tr><th scope="col">Nap</th><th scope="col" class="table-number">Műszak</th><th scope="col" class="table-number">Szükséges óra</th><th scope="col" class="table-number">Hiányzó óra</th><th scope="col" class="table-number">Létszámhiány</th><th scope="col">Szakmai hiány az osztályon</th></tr></thead>
            <tbody>
                @foreach($days as $date => $day)
                    @php
                        $hasShifts = $day['shifts'] !== [];
                        $rate = $day['required'] ? 100 * $day['missing'] / $day['required'] : null;
                    @endphp
                    <tr data-coverage-day="{{ $date }}">
                        <th scope="row"><a href="{{ route('roster', ['section' => 'calendar', 'view' => 'week', 'date' => $date]) }}">{{ \Carbon\CarbonImmutable::parse($date)->locale('hu')->isoFormat('MM.DD. ddd') }}</a></th>
                        <td class="table-number">{{ count($day['shifts']) }}</td>
                        <td class="table-number">{{ $hasShifts ? $hours(intdiv($day['required'], 60)) : '–' }}</td>
                        <td class="table-number">{{ $hasShifts ? $hours(intdiv($day['missing'], 60)) : '–' }}</td>
                        <td class="table-number">
                            @if($rate === null)
                                <span class="muted">{{ $hasShifts ? 'Nincs minimum' : 'Nincs műszakadat' }}</span>
                            @else
                                <span class="hours-badge hours-badge--{{ $rate > 0 ? 'critical' : 'covered' }}">{{ $percent($rate) }}</span>
                            @endif
                        </td>
                        <td>@if($day['professional'])<span class="hours-badge hours-badge--warning">Ellenőrizendő</span>@else – @endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    </details>
    @endif
</section>
@endif

@if($tab === 'workload')
<section class="panel stack" aria-labelledby="vezetoi-terheles" data-staff-directory="load">
    <div class="page-heading">
        <div><h2 id="vezetoi-terheles">Munkatársi terhelés</h2><p class="muted">{{ $currentMonth->locale('hu')->isoFormat('YYYY. MMMM') }} · a rögzített beosztás alapján</p></div>
        <a href="{{ route('roster', ['section' => $group ?? 'hours', 'view' => 'month', 'date' => $currentMonth->toDateString()]) }}">Részletes beosztás</a>
    </div>
    <form method="get" action="{{ route('leadership') }}#vezetoi-terheles" class="staff-filter-form" data-staff-filter-form>
        @php
            $query = $workload->getOptions()['query'];
        @endphp
        @foreach(['tab', 'coverage_month', 'load_size', 'load_sort', 'load_direction', 'load_group'] as $name)
            @if(isset($query[$name]))<input type="hidden" name="{{ $name }}" value="{{ $query[$name] }}">@endif
        @endforeach
        @include('partials.staff-role-filter', ['tablePage' => $workload, 'roleName' => 'load_role'])
        @foreach(['elapsed' => 'Eddig beosztva', 'planned' => 'Hónapra beosztva'] as $key => $title)
            <fieldset class="staff-range">
                <legend>{{ $title }}</legend>
                @foreach(['from' => 'Órától', 'until' => 'Óráig'] as $edge => $label)
                    @php
                        $field = 'load_'.$key.'_'.$edge;
                    @endphp
                    <label>{{ $label }}
                        <input type="number" step="any" min="0" max="10000" name="{{ $field }}" value="{{ old($field, $query[$field] ?? '') }}">
                    </label>
                @endforeach
            </fieldset>
        @endforeach
        <div class="staff-filter-actions">
            <button class="primary">Szűrés</button>
            <a class="button" href="{{ route('leadership', ['tab' => 'workload', 'coverage_month' => $coverageMonth] + array_intersect_key($query, array_flip(['load_size', 'load_sort', 'load_direction']))) }}#vezetoi-terheles">Szűrők törlése</a>
        </div>
    </form>
    @include('partials.workload-chart')
    <p class="muted staff-search-status" data-staff-search-status role="status"></p>
    <div data-staff-search-results>
    @if($loadGroup)
        <div class="toolbar">
            <a class="button" data-load-filter-reset href="{{ route('leadership', array_diff_key($workload->getOptions()['query'], ['load_group' => true])) }}#vezetoi-terheles">Összes terhelési csoport</a>
        </div>
    @endif
    @include('partials.staff-table-summary', ['tablePage' => $workload, 'sizeName' => 'load_size', 'tableLabel' => 'Munkatársi terhelés'])
    <div class="toolbar" aria-label="Terhelési százalékok színjelmagyarázata">
        <span class="hours-badge hours-badge--low">Minimum alatt vagy 50% alatt</span>
        <span class="hours-badge hours-badge--covered">Céltartományban</span>
        <span class="hours-badge hours-badge--near">90–100% a céltartományban</span>
        <span class="hours-badge hours-badge--critical">100% felett</span>
    </div>
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="vezetoi-terheles">
        <table class="data-table">
            <thead><tr><th scope="col">Munkatárs</th>
                @include('partials.staff-sort-heading', ['tablePage' => $workload, 'sortPrefix' => 'load', 'column' => 'role', 'heading' => 'Szerepkör'])
                @include('partials.staff-sort-heading', ['tablePage' => $workload, 'sortPrefix' => 'load', 'column' => 'elapsed', 'heading' => 'Eddig beosztva', 'numeric' => true])
                @include('partials.staff-sort-heading', ['tablePage' => $workload, 'sortPrefix' => 'load', 'column' => 'planned', 'heading' => 'Hónapra beosztva', 'numeric' => true])
                <th scope="col" class="table-number">Havi min. / max.</th><th scope="col" class="table-number">A maximum arányában</th></tr></thead>
            <tbody>
                @forelse($workload as $person)
                    @php
                        $minutes = $planned[$person->id]['work'] ?? 0;
                        $maximum = $person->maximum_hours;
                        $loadPercent = $maximum > 0 ? 100 * $minutes / ($maximum * 60) : null;
                        $above = $maximum !== null && $minutes > $maximum * 60;
                        $loadTone = match ($loadClassification[$person->id]) {
                            'over' => 'critical',
                            'near' => 'near',
                            'normal' => 'covered',
                            default => 'low',
                        };
                    @endphp
                    <tr data-workload-person="{{ $person->id }}">
                        <th scope="row">{{ $person->name }} @unless($person->active)<small class="muted">Inaktív</small>@endunless</th>
                        <td>{{ $roleNames[$person->role] }}</td>
                        <td class="table-number">{{ $hours($toDate[$person->id]['work'] ?? 0) }}</td>
                        <td class="table-number">{{ $hours($minutes) }}</td>
                        <td class="table-number">{{ $person->minimum_hours ?? '–' }} / {{ $maximum ?? '–' }}</td>
                        <td class="table-number">
                            @if($loadPercent !== null || $above)
                                <span class="hours-badge hours-badge--{{ $loadTone }}">{{ $loadPercent !== null ? $percent($loadPercent) : 'Maximum felett' }}</span>
                            @else – @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="table-empty" colspan="6">Nincs megjeleníthető munkatárs.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.staff-table-pagination', ['tablePage' => $workload, 'tableLabel' => 'Munkatársi terhelés'])
    </div>
</section>
@endif

@if($tab === 'requests')
<section class="panel stack" aria-labelledby="vezetoi-igenyek">
    <div class="page-heading">
        <div><h2 id="vezetoi-igenyek">Következő havi igényleadás</h2><p class="muted">{{ $nextMonth->locale('hu')->isoFormat('YYYY. MMMM') }}</p></div>
        <a href="{{ route('shift-requests.overview', ['month' => $nextMonth->format('Y-m')]) }}">Igények és jóváhagyás</a>
    </div>
    <p>{{ $submitted->count() }} / {{ $eligible->count() }} munkatárs adott le igényt · {{ $pending }} elérhetetlenség jóváhagyásra vár</p>
    @if($missingRequests->isNotEmpty())
        @include('partials.staff-table-summary', ['tablePage' => $missingPage, 'sizeName' => 'missing_size', 'tableLabel' => 'Igényt még nem leadó munkatársak'])
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Munkatársak leadott igény nélkül">
            <table class="data-table">
                <thead><tr><th scope="col">Munkatárs igény nélkül</th><th scope="col">Szerepkör</th><th scope="col">Belépési fiók</th></tr></thead>
                <tbody>
                    @foreach($missingPage as $person)
                        <tr data-missing-request-person="{{ $person->id }}">
                            <th scope="row">{{ $person->name }}</th><td>{{ $roleNames[$person->role] }}</td>
                            <td>{{ $linkedAccounts->has($person->staff_identity_id) ? 'Elérhető' : 'Fiók vagy osztálytagság szükséges' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('partials.staff-table-pagination', ['tablePage' => $missingPage, 'tableLabel' => 'Igényt még nem leadó munkatársak'])
    @else
        <p class="muted">{{ $eligible->isEmpty() ? 'Nincs aktív orvosi vagy ápolói profil.' : 'Minden aktív munkatárs adott le legalább egy igényt.' }}</p>
    @endif
</section>
@endif
@endsection
