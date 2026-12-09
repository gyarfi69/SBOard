<div class="stack" data-segment-row>
    <label>Jogcím
        <select name="segments[{{ $index }}][code]">
            @foreach(\App\Services\WorkTime::CODES as $code => $name)
                <option value="{{ $code }}" @selected($segment['code'] === $code)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <label>Perc <input type="number" name="segments[{{ $index }}][minutes]" min="1" max="{{ $duration }}" required value="{{ $segment['minutes'] }}"></label>
    <button type="button" data-remove-segment hidden>Szakasz eltávolítása</button>
</div>
