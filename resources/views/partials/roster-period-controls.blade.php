@php
    $calendarPager = $calendarPager ?? false;
    $fragment = $calendarPager ? '#calendar-title' : '';
@endphp
<div class="toolbar" role="group" aria-label="{{ $calendarPager ? 'Műszakok időszaka' : 'Beosztás időszaka' }}" data-roster-period-controls @if($calendarPager) data-calendar-period-controls @endif>
    <a class="button" href="{{ route('roster', ['date' => $previous->toDateString()] + $periodQuery + $periodFilters).$fragment }}">‹ Előző</a>
    <form method="get" action="{{ route('roster').$fragment }}">
        <input type="hidden" name="view" value="{{ $mode }}">
        <input type="hidden" name="section" value="{{ $section }}">
        @foreach($periodFilters as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <label>Dátum <input type="date" name="date" value="{{ $date->toDateString() }}" required></label>
        <button>Ugrás</button>
    </form>
    <a class="button" href="{{ route('roster', ['date' => $end->toDateString()] + $periodQuery + $periodFilters).$fragment }}">Következő ›</a>
</div>
@if($calendarPager)
    <p data-calendar-period-status role="status" class="calendar-period-status"></p>
@endif
