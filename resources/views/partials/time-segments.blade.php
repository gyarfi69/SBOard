@php
    $duration = intdiv($local($shift->ends_at)->timestamp - $local($shift->starts_at)->timestamp, 60);
    $segments = app(\App\Services\WorkTime::class)->segments($assignment, $duration);
@endphp
<details>
    <summary>{{ $member->name }}</summary>
    <form class="stack" method="post" action="{{ route('shifts.segments', [$shift->id, $member->id]) }}" data-time-segments>
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ $shift->version }}">
        <small>A műszak elejétől sorban, összesen {{ $duration }} perc.</small>
        <div class="stack" data-segment-rows>
            @foreach($segments as $index => $segment)
                @include('partials.time-segment-row')
            @endforeach
        </div>
        <template data-segment-template>
            @include('partials.time-segment-row', ['index' => '__INDEX__', 'segment' => ['code' => 'regular', 'minutes' => '']])
        </template>
        <button type="button" data-add-segment hidden>Szakasz hozzáadása</button>
        <button class="primary">Bontás mentése</button>
    </form>
</details>
