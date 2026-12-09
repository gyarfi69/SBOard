<div class="competency-row" data-competency-row>
    <label>Kompetencia <input name="{{ $field }}[{{ $index }}][name]" maxlength="120" list="known-competencies" value="{{ is_string($rule['name'] ?? null) ? $rule['name'] : '' }}" placeholder="Válassz vagy írj be egy nevet"></label>
    <label>{{ $counted ? 'Minimumszint' : 'Kompetenciaszint' }} <select name="{{ $field }}[{{ $index }}][level]">
        @for($level = 1; $level <= 10; $level++) <option value="{{ $level }}" @selected($level == ($rule['level'] ?? 1))>{{ $level }}/10</option> @endfor
    </select></label>
    @if($counted)
        <label>Minimum létszám <input type="number" min="1" max="100" name="{{ $field }}[{{ $index }}][count]" value="{{ is_numeric($rule['count'] ?? null) ? $rule['count'] : 1 }}"></label>
    @endif
    <button type="button" data-competency-remove hidden aria-label="Kompetenciasor eltávolítása">Eltávolítás</button>
</div>
