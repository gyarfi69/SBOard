@php
    $formId = (string) ($template->id ?? 'new');
    $restore = (string) old('template_form') === $formId;
    $value = fn ($key, $default) => $restore ? old($key, $default) : $default;
    $days = $value('weekdays', json_decode($template->weekdays ?? '[]', true));
@endphp
<form class="stack" method="post" action="{{ $template ? route('shift-templates.update', $template->id) : route('shift-templates.create') }}">
    @csrf
    @if($template)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $template->version }}">
    @endif
    <input type="hidden" name="template_form" value="{{ $formId }}">
    <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
    <div class="fields">
        <label>Műszak neve <input name="label" required maxlength="120" value="{{ $value('label', $template->label ?? '') }}"></label>
        <label>Ellátási hely <input name="area" required maxlength="120" value="{{ $value('area', $template->area ?? '') }}"></label>
        <label>Kezdés <input type="time" name="start_time" required value="{{ $value('start_time', $template->start_time ?? '07:00') }}"></label>
        <label>Befejezés <input type="time" name="end_time" required value="{{ $value('end_time', $template->end_time ?? '19:00') }}"></label>
        <label>Minimum orvos <input type="number" name="doctor_minimum" min="0" max="100" required value="{{ $value('doctor_minimum', $template->doctor_minimum ?? 1) }}"></label>
        <label>Minimum szakdolgozó <input type="number" name="nurse_minimum" min="0" max="100" required value="{{ $value('nurse_minimum', $template->nurse_minimum ?? 1) }}"></label>
    </div>
    @include('partials.competency-minimums', ['field' => 'required_skills', 'previous' => $restore ? old('required_skills') : null, 'encoded' => $template->required_skills ?? '[]'])
    @include('partials.shift-positions-editor', ['positionRows' => $restore ? old('positions', []) : \App\Services\ShiftPositions::read($template->required_positions ?? null)])
    <fieldset class="template-days">
        <legend>Ismétlődés a hét napjain</legend>
        @foreach(\App\Services\ShiftTemplateCalendar::WEEKDAYS as $number => $day)
            <label class="check"><input type="checkbox" name="weekdays[]" value="{{ $number }}" @checked(in_array($number, (array) $days))> {{ $day }}</label>
        @endforeach
    </fieldset>
    <div class="template-options">
        <input type="hidden" name="night" value="0">
        <label class="check"><input type="checkbox" name="night" value="1" @checked($value('night', $template->night ?? false))> Éjszakás műszak</label>
        <input type="hidden" name="supervisor_required" value="0">
        <label class="check"><input type="checkbox" name="supervisor_required" value="1" @checked($value('supervisor_required', $template->supervisor_required ?? false))> Kijelölt felügyelő minden szakaszban</label>
        <input type="hidden" name="active" value="0">
        <label class="check"><input type="checkbox" name="active" value="1" @checked($value('active', $template->active ?? true))> Aktív sablon</label>
    </div>
    <button class="primary">Sablon mentése</button>
</form>
