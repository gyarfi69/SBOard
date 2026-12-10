<section class="panel" aria-labelledby="import-handoffs">
    <h2 id="import-handoffs">Váltások felbontása</h2>
    <p>Válassz műszakcellát, majd add meg a két munkatársat és a hozzájuk tartozó időszakokat.</p>
    <input type="hidden" name="split_data" form="roster-import-form" value="{{ json_encode((object) $preview['appliedSplits'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}">
    <div class="toolbar">
        <label>Cella
            <select data-import-handoff-cell>
                <option value="">Válassz cellát</option>
                @foreach(collect($preview['splitCandidates'])->sortByDesc('compound') as $cell => $candidate)
                    <option value="{{ $cell }}"
                        data-context="{{ $candidate['date'] }} · {{ $candidate['time'] }} · {{ $candidate['position'] }}"
                        data-raw="{{ $candidate['raw'] }}"
                        data-start="{{ $candidate['bounds'][0] }}" data-end="{{ $candidate['bounds'][1] }}">{{ $cell }} · {{ $candidate['date'] }} · {{ $candidate['position'] }}@if(isset($preview['appliedSplits'][$cell])) · Felbontva @elseif($candidate['compound']) · Összetett jelölés @endif</option>
                @endforeach
            </select>
        </label>
        <button type="button" data-import-handoff-open aria-haspopup="dialog" disabled>Szerkesztés</button>
    </div>
    @if($preview['appliedSplits'] !== [])
        <ul>
            @foreach($preview['appliedSplits'] as $cell => $parts)
                <li><button type="button" data-import-handoff-open="{{ $cell }}" aria-haspopup="dialog">{{ $cell }} · Felbontás szerkesztése</button></li>
            @endforeach
        </ul>
    @endif
    <template data-import-handoff-part>
        <fieldset class="stack">
            <legend></legend>
            <label>Munkatárs
                <select name="person" required>
                    <option value="">Válassz munkatársat</option>
                    @foreach($preview['staff'] as $person)
                        <option value="{{ $person->id }}">{{ $person->name }} · {{ match ($person->role) { 'doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', default => 'Egyéb' } }}</option>
                    @endforeach
                </select>
            </label>
            <label>Kezdés <input type="datetime-local" name="from" required></label>
            <label>Befejezés <input type="datetime-local" name="until" required></label>
        </fieldset>
    </template>
</section>
