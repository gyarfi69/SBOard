@extends('layout')
@section('title', 'Igénynaptár')
@section('content')
<div class="page-heading">
    <div><h1>Igénynaptár</h1><p>{{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</p></div>
    <div class="toolbar">
        @if($showOverview)
            <a class="button" href="{{ route('shift-requests.overview', ['month' => $month->format('Y-m')]) }}">Vezetői áttekintő</a>
        @endif
        <a data-help-article aria-haspopup="dialog" href="{{ route('help.article', 'muszakigenyek') }}">Az igényleadás súgója</a>
    </div>
</div>
@include('partials.shift-request-month', ['monthRoute' => 'shift-requests'])
@if(!$profile)
    <p class="notice">A fiókodhoz ezen az osztályon még nincs aktív orvosi vagy ápolói profil kapcsolva. A kapcsolatot a szervezeti adminisztrátor állíthatja be.</p>
@else
    @if($open)
        <p>{{ $profile->name }} · Leadási határidő {{ $month->subDay()->format('Y. m. d.') }} 23:59. Válassz napot, majd add meg az igényt egész napra vagy műszakra.</p>
    @else
        <p class="notice">Erre a hónapra az igényleadás lezárult.</p>
    @endif
    <div class="request-calendar">
        @for($day = $month; $day < $month->addMonth(); $day = $day->addDay())
            @php
                $date = $day->toDateString();
                $scopes = \App\Services\ShiftRequests::SCOPES;
                foreach($shifts[$date] ?? [] as $shift) {
                    $scopes['shift:'.$shift->id] = $shift->label.' · '.\Carbon\CarbonImmutable::parse($shift->starts_at, 'UTC')->tz($month->timezone)->format('H:i');
                }
                $entries = $requests[$date] ?? collect();
            @endphp
            <details class="panel request-day" data-request-day="{{ $date }}" @if($day->day === 1) style="--request-start: {{ $day->dayOfWeekIso }}" @endif @if(old('day', session('shift_request_day')) === $date) open @endif>
                <summary>{{ $day->locale('hu')->isoFormat('D. ddd') }} @if($entries->isNotEmpty())<small>· {{ $entries->count() }} igény</small>@endif</summary>
                <ul class="stack">
                    @forelse($entries as $entry)
                        <li>
                            {{ $scopes[$entry->scope] ?? 'A célműszak időpontja megváltozott vagy törölték' }} · {{ \App\Services\ShiftRequests::KINDS[$entry->kind] }}
                            @if($entry->kind === 'unavailable')
                                <span class="muted">· {{ match($entry->decision) { 'approved' => 'Jóváhagyva', 'rejected' => 'Elutasítva', default => 'Jóváhagyásra vár' } }}</span>
                            @endif
                            @if($open)
                                <form method="post" action="{{ route('shift-requests.withdraw', ['entry' => $entry->id, 'month' => $month->format('Y-m')]) }}">
                                    @csrf @method('DELETE')
                                    <button>Visszavonás</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="muted">Nincs leadott igény.</li>
                    @endforelse
                </ul>
                @if($open)
                    <form method="post" action="{{ route('shift-requests.save') }}" class="stack">
                        @csrf
                        <input type="hidden" name="day" value="{{ $date }}">
                        <label>Időszak <select name="scope">
                            @foreach($scopes as $scope => $label)<option value="{{ $scope }}" @selected(old('day') === $date && old('scope') === $scope)>{{ $label }}</option>@endforeach
                        </select></label>
                        <label>Igény <select name="kind" required>
                            <option value="">Válassz</option>
                            @foreach(\App\Services\ShiftRequests::KINDS as $kind => $label)<option value="{{ $kind }}" @selected(old('day') === $date && old('kind') === $kind)>{{ $label }}</option>@endforeach
                        </select></label>
                        <button class="primary">Igény leadása</button>
                    </form>
                @endif
            </details>
        @endfor
    </div>
@endif
@endsection
