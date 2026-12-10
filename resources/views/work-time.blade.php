@extends('layout')
@section('title', 'Munkaidő')
@section('content')
@php
    $codes = \App\Services\WorkTime::CODES + \App\Services\WorkTime::ABSENCE_CODES;
    $format = \App\Services\WorkTime::format(...);
@endphp
<div class="page-heading">
    <h1>Munkaidő</h1>
    <a class="button" data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'munkaidokeret') }}">Munkaidő-súgó</a>
</div>
<form class="toolbar" method="get" action="{{ route('work-time') }}">
    <label>Hónap kiválasztása <input name="date" type="date" value="{{ $date->toDateString() }}"></label>
    <label>Munkatárs <select name="person"><option value="">Minden munkatárs</option>
        @foreach($people as $member)<option value="{{ $member->id }}" @selected($member->id == $person)>{{ $member->name }}</option>@endforeach
    </select></label>
    <button>Szűrés</button>
</form>
<section class="panel">
    <h2>Munkaidőkeretek</h2>
    @if($people->isNotEmpty())
        <details @if(old('target_hours') !== null && ! old('period_id')) open @endif>
            <summary>Új munkaidőkeret</summary>
            @include('partials.work-period-form', ['period' => null])
        </details>
    @endif
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Munkaidőkeretek táblázata">
        <table class="data-table">
            <caption>Teljes keretidőszak · óra:perc</caption>
            <thead><tr><th scope="col">Munkatárs</th><th scope="col">Időszak</th><th scope="col" class="table-number">Cél</th><th scope="col" class="table-number">Beszámított</th><th scope="col" class="table-number">Eltérés a céltól</th><th scope="col">Részletek</th></tr></thead>
            <tbody>
            @forelse($periods as $period)
                @php $total = $periodTotals[$period->id]; $credit = $total['credit'] ?? 0; @endphp
                <tr>
                    <th scope="row">{{ $people[$period->person_id]->name }}</th>
                    <td class="table-period">{{ $period->starts_on }} – {{ $period->ends_on }}</td>
                    <td class="table-number">{{ $format($period->target_minutes) }}</td>
                    <td class="table-number">{{ $format($credit) }}</td>
                    <td class="table-number">{{ $format($credit - $period->target_minutes) }}</td>
                    <td>
                        <details @if(old('period_id') == $period->id) open @endif>
                            <summary>Jogcímek és szerkesztés</summary>
                            @include('partials.work-time-codes', ['values' => $total['codes'] ?? []])
                            @include('partials.work-period-form')
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td class="table-empty" colspan="6">Erre a hónapra nincs rögzített munkaidőkeret.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<section class="panel">
    <h2>Havi jogcímbontás</h2>
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Havi jogcímbontás táblázata">
    <table class="data-table">
        <caption>{{ $start->locale('hu')->isoFormat('YYYY. MMMM') }} · óra:perc</caption>
        <thead><tr><th scope="col">Munkatárs</th><th scope="col" class="table-number">Tervezett munka</th><th scope="col" class="table-number">Keretbe beszámítható</th><th scope="col">Jogcímek</th></tr></thead>
        <tbody>
        @forelse($people->when($person, fn ($rows) => $rows->only([$person])) as $member)
            @php $total = $month[$member->id] ?? []; @endphp
            <tr><th scope="row">{{ $member->name }}</th><td class="table-number">{{ $format($total['work'] ?? 0) }}</td>
                <td class="table-number">{{ $format($total['credit'] ?? 0) }}</td>
                <td>@include('partials.work-time-codes', ['values' => $total['codes'] ?? []])</td></tr>
        @empty
            <tr><td class="table-empty" colspan="4">Még nincs munkatárs.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</section>
@endsection
