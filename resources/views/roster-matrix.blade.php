@extends('layout')
@section('title', 'Havi ügyeleti mátrix')
@section('content')
@php
    $month = $start->format('Y-m');
    $roster = route('roster', ['view' => 'month', 'date' => $start->toDateString()]);
@endphp
<div class="page-heading">
    <div>
        <a href="{{ $roster }}">‹ Havi beosztás</a>
        <h1>Havi ügyeleti mátrix</h1>
        <p class="muted">{{ $start->locale('hu')->isoFormat('YYYY. MMMM') }} · Tervezet</p>
    </div>
    <div class="toolbar">
        @if(app(\App\Services\DepartmentContext::class)->canPlan())
            <a class="button" href="{{ route('roster.import', ['month' => $month]) }}">Excel-import előnézete</a>
        @endif
        <a class="button" href="{{ route('roster.matrix', ['month' => $month, 'format' => 'csv']) }}">Letöltés Excelhez (CSV)</a>
    </div>
</div>
<nav class="toolbar" aria-label="Mátrix hónapváltás">
    <a class="button" href="{{ route('roster.matrix', ['month' => $start->subMonth()->format('Y-m')]) }}">‹ Előző hónap</a>
    <form method="get" action="{{ route('roster.matrix') }}">
        <label>Hónap <input type="month" name="month" value="{{ $month }}" required></label>
        <button>Ugrás</button>
    </form>
    <a class="button" href="{{ route('roster.matrix', ['month' => $start->addMonth()->format('Y-m')]) }}">Következő hónap ›</a>
</nav>
@if($groups === [])
    <p class="notice">Ebben a hónapban nincs kezdődő műszak. A műszakokat a Havi beosztás oldalon hozhatod létre.</p>
@endif
<div class="data-table-wrap table-scroll matrix-scroll" tabindex="0" role="region" aria-label="Görgethető havi ügyeleti mátrix">
    <table class="data-table matrix-table">
        <colgroup span="1"></colgroup>
        @foreach($groups as $group)<colgroup span="{{ count($group['columns']) }}"></colgroup>@endforeach
        @if($showAbsences)<colgroup span="1"></colgroup>@endif
        <colgroup span="1"></colgroup>
        <thead>
            <tr>
                <th scope="col" rowspan="2" class="matrix-date">Dátum</th>
                @foreach($groups as $group)
                    <th scope="colgroup" colspan="{{ count($group['columns']) }}">{{ $group['label'] }}<br><small>{{ $group['time'] }} · {{ $group['area'] }}</small></th>
                @endforeach
                @if($showAbsences)<th scope="col" rowspan="2">Távol</th>@endif
                <th scope="col" rowspan="2">Szabályjelzések</th>
            </tr>
            <tr>
                @foreach($groups as $group)
                    @foreach($group['columns'] as $label)<th scope="col">{{ $label }}</th>@endforeach
                @endforeach
            </tr>
        </thead>
        <tbody>
        @foreach($days as $date => $day)
            <tr @class(['matrix-weekend' => $day['day']->isWeekend()])>
                <th scope="row" class="matrix-date"><time datetime="{{ $date }}">{{ $day['day']->format('m.d.') }}</time><br><small>{{ $day['day']->locale('hu')->isoFormat('dddd') }}</small></th>
                @foreach($groups as $key => $group)
                    @foreach(array_keys($group['columns']) as $column)
                        @php $entries = $day['cells'][$key][$column] ?? []; @endphp
                        <td @class(['matrix-missing' => in_array(true, array_column($entries, 'missing'), true)])>
                            @forelse($entries as $entry)
                                <div>
                                    @if($entry['time'])<small>{{ $entry['time'] }}</small><br>@endif
                                    <a class="matrix-entry" href="{{ $roster }}#muszak-{{ $entry['shift'] }}">{{ $entry['text'] }}</a>
                                </div>
                            @empty
                                <span class="muted">–</span>
                            @endforelse
                        </td>
                    @endforeach
                @endforeach
                @if($showAbsences)<td>@forelse($day['absence'] as $absence)<div>{{ $absence }}</div>@empty <span class="muted">–</span> @endforelse</td>@endif
                <td>@forelse($day['issues'] as $issue)<div><a href="{{ $roster }}#muszak-{{ $issue['shift'] }}">{{ $issue['text'] }}</a></div>@empty <span class="muted">–</span> @endforelse</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

<section class="panel" aria-labelledby="matrix-totals">
    <h2 id="matrix-totals">Havi összesítés</h2>
    <p class="muted">A műszakok a kezdőnapjuk szerint számítanak. A munkaórák az adott naptári hónapra eső munkaidőt mutatják.</p>
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="matrix-totals">
        <table class="data-table">
            <thead><tr><th scope="col">Munkatárs</th><th scope="col">Nappali</th><th scope="col">Éjszakai</th><th scope="col">Összes műszak</th><th scope="col">Munkaóra</th></tr></thead>
            <tbody>
            @forelse($totals as $person)
                <tr>
                    <th scope="row">{{ $person['name'] }}</th>
                    <td>{{ $person['day'] }}</td><td>{{ $person['night'] }}</td><td>{{ $person['day'] + $person['night'] }}</td>
                    <td>{{ \App\Services\WorkTime::format($person['minutes']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Ebben a hónapban nincs összesíthető kiosztás.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
