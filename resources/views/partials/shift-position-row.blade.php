<div class="position-row" data-position-row>
    <label>Hely neve
        <input name="positions[{{ $index }}][label]" maxlength="80" required placeholder="pl. Műszakvezető" value="{{ $position['label'] ?? '' }}">
    </label>
    <label>Ki töltheti be?
        <select name="positions[{{ $index }}][qualification]">
            @foreach(\App\Services\ShiftPositions::QUALIFICATIONS as $key => $label)
                <option value="{{ $key }}" @selected(($position['qualification'] ?? 'doctor') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>Helyek száma
        <input type="number" name="positions[{{ $index }}][count]" min="1" max="32" required value="{{ $position['count'] ?? 1 }}">
    </label>
    <label>Kompetencia
        <input name="positions[{{ $index }}][skill]" list="known-competencies" maxlength="120" value="{{ $position['skill'] ?? '' }}">
    </label>
    <label>Kompetencia minimumszintje
        <select name="positions[{{ $index }}][level]">
            @foreach(range(1, 10) as $level)
                <option value="{{ $level }}" @selected((int) ($position['level'] ?? 1) === $level)>{{ $level }}/10</option>
            @endforeach
        </select>
    </label>
    <button type="button" data-position-remove hidden>Hely törlése</button>
</div>
