@php
    $clock = app(\App\Services\WorkTime::class);
    [$from, $until] = $clock->window((object) ((array) $assignment + (array) $shift));
    $duration = intdiv($until->timestamp - $from->timestamp, 60);
    $segments = $clock->segments($assignment, $duration);
    $locations = \App\Services\ShiftPositions::read($shift->required_positions);
    $from = $from->setTimezone(\App\Services\RosterRules::ZONE);
    $until = $until->setTimezone(\App\Services\RosterRules::ZONE);
@endphp
<details>
    <summary>{{ $member->name }} · {{ $from->format('H:i') }}–{{ $until->format('H:i') }} @if($assignment->position_label) · {{ $assignment->position_label }} @endif</summary>
    <form class="stack presence-form" method="post" action="{{ route('shifts.presence', [$shift->id, $member->id]) }}" data-presence-form>
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ $shift->version }}">
        <label>Műszakhely
            <select name="position_label">
                <option value="">Automatikusan a kompetenciák alapján</option>
                @foreach($locations as $location)
                    <option value="{{ $location['label'] }}" @selected($assignment->position_label === $location['label'])>{{ $location['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Jelenlét kezdete <input type="datetime-local" name="presence_from" value="{{ $from->format('Y-m-d\TH:i') }}" required></label>
        <label>Jelenlét vége <input type="datetime-local" name="presence_until" value="{{ $until->format('Y-m-d\TH:i') }}" required></label>
        <p data-assignment-error role="alert" hidden></p>
        <button type="submit" class="primary">Hely és jelenlét mentése</button>
    </form>
    <form class="stack" method="post" action="{{ route('shifts.segments', [$shift->id, $member->id]) }}" data-time-segments>
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ $shift->version }}">
        <small>A jelenlét kezdetétől sorban, összesen {{ $duration }} perc.</small>
        <div class="stack" data-segment-rows>
            @foreach($segments as $index => $segment)
                @include('partials.time-segment-row')
            @endforeach
        </div>
        <template data-segment-template>
            @include('partials.time-segment-row', ['index' => '__INDEX__', 'segment' => ['code' => 'regular', 'minutes' => '']])
        </template>
        <button type="button" data-add-segment hidden>Szakasz hozzáadása</button>
        <p data-assignment-error role="alert" hidden></p>
        <button type="submit" class="primary">Bontás mentése</button>
    </form>
</details>
