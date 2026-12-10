@php
    $targets = $preview['targets'];
    $rows = collect($targets['evaluation']);
    $ready = $rows->filter(fn ($row) => in_array($row['state'], ['new', 'change'], true) && $row['blockers'] === []);
    $blocked = $rows->filter(fn ($row) => $row['blockers'] !== []);
    $counts = collect($targets['targets'])->countBy('state');
@endphp
<section class="panel" aria-labelledby="import-targets">
    <h2 id="import-targets">Célműszakok előnézete</h2>
    <p>A nappali és éjszakai sávot a havi lap minden napjára tervezzük. A gyakorlat, a csúcsidős és a délutáni sáv csak kitöltött cellánál kerül be a javaslatba.</p>
    <p class="notice" data-import-target-count data-new="{{ $counts['new'] ?? 0 }}" data-ready="{{ $ready->count() }}" data-blocked="{{ $blocked->count() }}">
        {{ $counts['new'] ?? 0 }} új célműszak · {{ $counts['existing'] ?? 0 }} meglévő · {{ $counts['ambiguous'] ?? 0 }} egyeztetendő műszak.
        Kiosztások: {{ $ready->count() }} átvehető az ellenőrzés szerint · {{ $blocked->count() }} akadályos.
    </p>
    <p class="muted">Az átvehetőség a megadott kiosztásokra vonatkozik. A hónap teljes lefedettségét külön kell megtervezni.</p>
    @if($targets['suggestion'])
        <div class="notice warning">
            <h3>Javaslat az NL pihenőidejére (C5)</h3>
            <p>NL a rögzített decemberi műszak után a pihenőidő alapján január 1-jén legkorábban {{ $targets['suggestion']['earliest'] }}-kor kezdhet.</p>
            @if($targets['suggestion']['replacement'])
                <p>A teljes 08:00–20:00 műszakvezetői helyre {{ $targets['suggestion']['replacement'] }} javasolt: a jelenlegi előnézetben a csere nem okoz új akadályt a már átvehető soroknál.</p>
            @else
                <p>A reggeli műszakvezetői helyre válassz másik kijelölt felügyelőt. Későbbi váltás esetén add meg mindkét jelenléti idősávot.</p>
            @endif
        </div>
    @endif
    <details>
        <summary>Célműszakok és szerepek ({{ count($targets['targets']) }})</summary>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Javasolt célműszakok">
            <table class="data-table">
                <thead><tr><th scope="col">Nap</th><th scope="col">Műszak</th><th scope="col">Műszakhelyek</th><th scope="col">Állapot</th></tr></thead>
                <tbody>
                @foreach($targets['targets'] as $target)
                    <tr>
                        <th scope="row">{{ $target['date'] }}</th><td>{{ $target['label'] }} · {{ $target['time'] }}</td>
                        <td>{{ implode(', ', array_column($target['positions'], 'label')) }}</td>
                        <td>{{ match ($target['state']) { 'new' => 'Új célműszak', 'existing' => 'Már van ilyen műszak', default => 'Több műszak egyezik' } }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
    <details open>
        <summary>Átvehető kiosztások ({{ $ready->count() }})</summary>
        @include('partials.import-target-assignment-rows', ['entries' => $ready, 'tableLabel' => 'Átvehető kiosztások'])
    </details>
    <details open>
        <summary>Akadályos kiosztások ({{ $blocked->count() }})</summary>
        @include('partials.import-target-assignment-rows', ['entries' => $blocked, 'tableLabel' => 'Akadályos kiosztások'])
    </details>
</section>
