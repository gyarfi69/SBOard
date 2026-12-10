@extends('layout')
@section('title', 'Havi műszakigény')
@section('content')
@php
    $counts = array_count_values(array_column($rows, 'state'));
    $status = [
        'new' => ['Új műszak', 'covered'],
        'existing' => ['Már szerepel', 'muted'],
        'different' => ['Eltérő meglévő műszak', 'warning'],
        'duplicate' => ['Több sablon ugyanarra az időpontra', 'warning'],
        'clock' => ['Ellenőrizendő időpont vagy időtartam', 'warning'],
    ];
@endphp
<a href="{{ route('shift-templates', ['month' => $month->format('Y-m')]) }}">‹ Vissza a műszaksablonokhoz</a>
<div class="page-heading"><h1>Havi műszakigény</h1></div>
<p>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }} · előnézet</p>
@if($rows)
    <p class="notice">{{ $counts['new'] ?? 0 }} új · {{ $counts['existing'] ?? 0 }} meglévő · {{ ($counts['different'] ?? 0) + ($counts['duplicate'] ?? 0) + ($counts['clock'] ?? 0) }} ellenőrizendő</p>
    <div class="panel table-scroll" tabindex="0" role="region" aria-label="Havi műszakigény táblázat">
        <table>
            <thead><tr><th scope="col">Nap és idő</th><th scope="col">Műszak</th><th scope="col">Minimális létszám</th><th scope="col">Kompetenciák és műszakhelyek</th><th scope="col">Állapot</th></tr></thead>
            <tbody>
            @foreach($rows as $row)
                @php $shift = $row['shift']; [$label, $color] = $status[$row['state']]; @endphp
                <tr>
                    <th scope="row">{{ $row['day'] }}<br><small>{{ $row['time'] }}</small></th>
                    <td>{{ $shift['label'] }}<br><small>{{ $shift['area'] }}@if($shift['night']) · Éjszakás @endif</small></td>
                    <td>{{ $shift['doctor_minimum'] }} orvos · {{ $shift['nurse_minimum'] }} szakdolgozó
                        @if($shift['supervisor_required'])<div>Kijelölt felügyelő szükséges</div>@endif
                    </td>
                    <td>@foreach(\App\Services\Competencies::requirements($shift['required_skills']) as $rule)
                        <div>{{ $rule['name'] }}@if($rule['graded']) · legalább {{ $rule['level'] }}/10 · {{ $rule['count'] }} fő @endif</div>
                    @endforeach
                    @foreach(\App\Services\ShiftPositions::read($shift['required_positions']) as $position)
                        <div>{{ $position['label'] }} · {{ $position['count'] }} fő</div>
                    @endforeach
                    @if(\App\Services\Competencies::requirements($shift['required_skills']) === [] && \App\Services\ShiftPositions::read($shift['required_positions']) === []) – @endif
                    </td>
                    <td><span class="{{ $color }}">{{ $label }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@else
    <p>Az adott hónapra nincs műszakigény aktív sablon alapján.</p>
@endif
<div class="toolbar">
    @if(! empty($counts['new']))
        <form method="post" action="{{ route('shift-templates.apply') }}">
            @csrf
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
            <button class="primary">{{ $counts['new'] }} műszak létrehozása</button>
        </form>
    @endif
    <a class="button" href="{{ route('roster', ['view' => 'month', 'date' => $month->toDateString()]) }}">Havi beosztás megnyitása</a>
</div>
@endsection
