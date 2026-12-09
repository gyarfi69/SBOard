@php
    $counted = $counted ?? true;
    $rules = is_array($previous ?? null) ? $previous : ($counted
        ? \App\Services\Competencies::requirements($encoded ?? '[]')
        : collect(\App\Services\Competencies::levels($encoded ?? '[]'))->map(fn ($level, $name) => compact('name', 'level'))->values()->all());
    $rules = array_values(array_filter($rules, 'is_array'));
    $blank = ['name' => '', 'level' => 1, 'count' => 1];
    if (!$rules) $rules = [$blank];
@endphp
<fieldset class="competency-editor {{ $counted ? '' : 'competency-editor-profile' }}" data-competency-editor>
    <legend>{{ $counted ? 'Kompetenciaminimumok' : 'Kompetenciák és szintek' }}</legend>
    @if($counted)
        <p class="muted">Add meg, hány munkatársnak kell legalább az adott szintet elérnie. Egy kompetenciához több szintet is megadhatsz.</p>
    @endif
    <div class="competency-rows" data-competency-rows>
        @foreach($rules as $index => $rule)
            @include('partials.competency-minimum-row')
        @endforeach
    </div>
    <template data-competency-template>@include('partials.competency-minimum-row', ['index' => '__INDEX__', 'rule' => $blank])</template>
    <button class="button" type="button" data-competency-add hidden>+ Kompetencia hozzáadása</button>
</fieldset>
