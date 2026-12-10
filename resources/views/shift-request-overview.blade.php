@extends('layout')
@section('title', 'Műszakigények áttekintése')
@section('content')
<div class="page-heading">
    <div><h1>Műszakigények áttekintése</h1><p>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</p></div>
    <div class="toolbar">
        <a class="button" href="{{ route('shift-requests', ['month' => $month->format('Y-m')]) }}">Saját igénynaptár</a>
        <a class="button primary" href="{{ route('roster.suggestion', array_filter(['view' => 'month', 'strategy' => 'replan', 'date' => $month->toDateString(), 'group' => $group])) }}">Újratervezési előnézet</a>
        <a data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'muszakigenyek') }}">Az igényleadás súgója</a>
    </div>
</div>
@include('partials.shift-request-month', ['monthRoute' => 'shift-requests.overview'])
@foreach(['medical' => 'Orvosi igények', 'nursing' => 'Ápolói igények'] as $team => $title)
    @continue($group && $group !== $team)
    @php
        $staff = $people->whereIn('role', \App\Services\DepartmentContext::ROSTER_GROUPS[$team]);
        $rows = $requests->whereIn('person_id', $staff->keys());
        $submitted = $rows->pluck('person_id')->unique();
        $pending = $rows->where('kind', 'unavailable')->whereNull('decision')->count();
    @endphp
    <section class="panel stack" aria-labelledby="requests-{{ $team }}">
        <h2 id="requests-{{ $team }}">{{ $title }}</h2>
        <p>{{ $submitted->count() }} / {{ $staff->count() }} munkatárs adott le igényt · {{ $pending }} jóváhagyásra vár</p>
        @if($staff->except($submitted->all())->isNotEmpty())
            <details><summary>Akiktől még nincs igény</summary><p>{{ $staff->except($submitted->all())->pluck('name')->join(', ') }}</p></details>
        @endif
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="requests-{{ $team }}">
            <table class="data-table">
                <thead><tr><th scope="col">Munkatárs</th><th scope="col">Dátum</th><th scope="col">Időszak</th><th scope="col">Igény</th><th scope="col">Állapot</th>@if($canReview)<th scope="col">Döntés</th>@endif</tr></thead>
                <tbody>
                    @forelse($rows as $entry)
                        @php
                            $shift = $shifts[substr($entry->scope, 6)] ?? null;
                        @endphp
                        <tr data-request-entry="{{ $entry->id }}">
                            <th scope="row">{{ $staff[$entry->person_id]->name }}</th>
                            <td>{{ $entry->day }}</td>
                            <td>{{ \App\Services\ShiftRequests::SCOPES[$entry->scope] ?? ($shift && \App\Services\ShiftRequests::day($shift) === $entry->day ? $shift->label.' · '.\Carbon\CarbonImmutable::parse($shift->starts_at, 'UTC')->tz($month->timezone)->format('H:i') : 'A célműszak megváltozott vagy törölték') }}</td>
                            <td>{{ \App\Services\ShiftRequests::KINDS[$entry->kind] }}</td>
                            <td>{{ $entry->kind !== 'unavailable' ? 'Rögzített preferencia' : match($entry->decision) { 'approved' => 'Jóváhagyva', 'rejected' => 'Elutasítva', default => 'Jóváhagyásra vár' } }}</td>
                            @if($canReview)
                                <td>
                                    @if($entry->kind === 'unavailable')
                                        <form method="post" action="{{ route('shift-requests.decide', ['entry' => $entry->id, 'month' => $month->format('Y-m')]) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="version" value="{{ $entry->version }}">
                                            @if($entry->decision !== 'approved')<button name="decision" value="approved">Jóváhagyás</button>@endif
                                            @if($entry->decision !== 'rejected')<button name="decision" value="rejected">Elutasítás</button>@endif
                                        </form>
                                    @else
                                        –
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canReview ? 6 : 5 }}">Erre a hónapra még nem érkezett igény.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endforeach
@endsection
