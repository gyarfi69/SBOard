@php $restore = (string) old('period_id', 'new') === (string) ($period->id ?? 'new'); @endphp
<form class="fields" method="post" action="{{ $period ? route('work-time.period.update', $period->id) : route('work-time.period') }}">
    @csrf
    @if($period)
        @method('PUT')
        <input type="hidden" name="period_id" value="{{ $period->id }}">
        <input type="hidden" name="person_id" value="{{ $period->person_id }}">
    @else
        <label>Munkatárs <select name="person_id" required>
            @foreach($people as $member)<option value="{{ $member->id }}" @selected(($restore ? old('person_id', $person) : $person) == $member->id)>{{ $member->name }}</option>@endforeach
        </select></label>
    @endif
    <label>Kezdőnap <input name="starts_on" type="date" required value="{{ ($restore ? old('starts_on') : null) ?? $period->starts_on ?? $start->toDateString() }}"></label>
    <label>Zárónap (beleértve) <input name="ends_on" type="date" required value="{{ ($restore ? old('ends_on') : null) ?? $period->ends_on ?? $start->endOfMonth()->toDateString() }}"></label>
    <label>Célóra <input name="target_hours" type="number" min="0" max="17568" required value="{{ ($restore ? old('target_hours') : null) ?? intdiv($period->target_minutes ?? 0, 60) }}"></label>
    <label>Célperc az egész órán felül <input name="target_minutes" type="number" min="0" max="59" required value="{{ ($restore ? old('target_minutes') : null) ?? (($period->target_minutes ?? 0) % 60) }}"></label>
    <button class="primary">Keret mentése</button>
</form>
