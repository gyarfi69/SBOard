@php
    $comparison = collect($preview['comparison']);
    $counts = $comparison->countBy('state');
    $conflicts = $comparison->filter(fn ($row) => $row['conflicts'] !== [])->count();
    $selected = array_fill_keys($preview['review']['selected'], true);
    $groups = $comparison->groupBy(fn ($row) => match (true) {
        $row['state'] === 'pending' => 'Tisztázandó adatok',
        $row['conflicts'] !== [] => 'Ütközéssel jelölt',
        $row['state'] === 'same' => 'Egyező kiosztások',
        default => 'Új és változó kiosztások',
    });
    $states = [
        'new' => ['Új', 'covered'],
        'change' => ['Változna', 'warning'],
        'same' => ['Egyezik', 'muted'],
        'pending' => ['Egyeztetendő', 'warning'],
    ];
@endphp
<section class="panel" aria-labelledby="import-comparison">
    <h2 id="import-comparison">Összevetés az SBOard-beosztással</h2>
    <p>A kiválasztott osztály meglévő műszakjaival vetjük össze az előnézetet. Az üres Excel-cellákból nem készül levételi javaslat.</p>
    <p class="notice" data-comparison-summary>
        {{ $counts['new'] ?? 0 }} új · {{ $counts['change'] ?? 0 }} változna · {{ $counts['same'] ?? 0 }} egyezik ·
        {{ $counts['pending'] ?? 0 }} egyeztetendő · {{ $conflicts }} ütközéssel jelölt sor
    </p>
    <div class="toolbar">
        <p data-import-review-count role="status">Kijelölve: {{ count($selected) }}</p>
        <button type="submit" name="intent" value="check" form="roster-import-form">Kijelölt sorok ellenőrzése</button>
    </div>
    <p class="muted">Jelöld be azokat az új vagy változó sorokat, amelyeket elfogadnál. Az ütközés a kijelölt sorokon is látszik. A Piszkozat mentése gomb a kijelöléseket is megőrzi.</p>
    @if($preview['review']['removed'] > 0)
        <p class="notice warning">{{ $preview['review']['removed'] }} korábbi kijelölést újra ellenőrizni kell, mert a javasolt vagy a jelenlegi kiosztás megváltozott.</p>
    @endif
    @if($comparison->isNotEmpty())
        <div class="toolbar">
            <label>Sorok megjelenítése
                <select data-import-comparison-filter>
                    <option value="all">Minden sor</option>
                    @foreach($states as $state => [$label])
                        <option value="{{ $state }}">{{ $label }} ({{ $counts[$state] ?? 0 }})</option>
                    @endforeach
                    <option value="conflict">Ütközéssel jelölt ({{ $conflicts }})</option>
                </select>
            </label>
        </div>
    @endif
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-comparison">
        <table class="data-table">
            <thead><tr><th scope="col">Excel-cella</th><th scope="col">Idő és hely</th><th scope="col">Excel szerinti kiosztás</th><th scope="col">Jelenlegi kiosztás</th><th scope="col">Eredmény és jelzések</th><th scope="col">Elfogadnám</th></tr></thead>
            @foreach(['Új és változó kiosztások', 'Ütközéssel jelölt', 'Tisztázandó adatok', 'Egyező kiosztások'] as $group)
                @if($groups->has($group))
                <tbody data-import-comparison-group>
                <tr><th scope="rowgroup" colspan="6">{{ $group }}</th></tr>
                @foreach($groups[$group] as $row)
                @php [$label, $tone] = $states[$row['state']]; @endphp
                <tr data-import-comparison-state="{{ $row['state'] }}" @if($row['conflicts'] !== []) data-import-comparison-conflict @endif>
                    <th scope="row">
                        @if($row['shift'])
                            <a href="{{ route('roster', ['view' => 'month', 'date' => $row['date']]) }}#muszak-{{ $row['shift'] }}">{{ $row['cell'] }}</a>
                        @else
                            {{ $row['cell'] }}
                        @endif
                    </th>
                    <td>{{ $row['date'] }} · {{ $row['time'] }}<br>{{ $row['position'] }}</td>
                    <td>{{ $row['profile'] ?? $row['name'] ?? 'Egyeztetendő' }} @isset($row['presence'])<br><small>{{ $row['presence'] }}</small>@endisset</td>
                    <td>
                    @forelse($row['current'] as $current)
                        <div>{{ $current->name }} @if($current->fixed)<small>· Védett</small>@endif</div>
                        <small>{{ \Carbon\CarbonImmutable::parse($current->starts_at, 'UTC')->setTimezone(\App\Services\RosterRules::ZONE)->format('m.d. H:i') }}–{{ \Carbon\CarbonImmutable::parse($current->ends_at, 'UTC')->setTimezone(\App\Services\RosterRules::ZONE)->format('m.d. H:i') }}</small>
                    @empty
                        <span class="muted">–</span>
                    @endforelse
                    </td>
                    <td>
                        <strong class="{{ $tone }}">{{ $label }}</strong>
                        @foreach($row['conflicts'] as $message)<div class="critical">{{ $message }}</div>@endforeach
                        @foreach($row['notes'] as $note)<div class="muted">{{ $note }}</div>@endforeach
                    </td>
                    <td>
                        @if($row['review_key'] !== null)
                            <label class="check">
                                <input type="checkbox" name="review[]" form="roster-import-form" value="{{ $row['review_key'] }}"
                                    aria-label="Elfogadnám: {{ $row['cell'] }}, {{ $row['profile'] }}, {{ $row['presence'] ?? $row['time'] }}"
                                    @checked(isset($selected[$row['review_key']]))>
                                Kijelöl
                            </label>
                        @else
                            <span class="muted">–</span>
                        @endif
                    </td>
                </tr>
                @endforeach
                </tbody>
                @endif
            @endforeach
            <tbody>
                @if($comparison->isEmpty())<tr><td colspan="6">A kiválasztott lapon nincs összevethető műszakbejegyzés.</td></tr>@endif
                <tr data-import-comparison-empty hidden><td colspan="6">Ehhez a szűréshez nincs találat.</td></tr>
            </tbody>
        </table>
    </div>
</section>
