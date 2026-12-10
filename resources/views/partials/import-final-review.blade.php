@php
    $final = collect($preview['finalReview']);
    $ready = $final->filter(fn ($row) => $row['blockers'] === []);
@endphp
<section class="panel" aria-labelledby="import-final-review">
    <h2 id="import-final-review" tabindex="-1">Kijelölések végső előnézete</h2>
    <p>A kijelölt sorokat együtt vizsgáljuk az aktuális beosztással. Az eredmény csak előnézet.</p>
    <p role="status" class="notice warning" data-final-review-stale hidden>A kijelölés megváltozott. A friss eredményhez válaszd a Kijelölt sorok ellenőrzése gombot.</p>
    <div data-final-review-result>
        @if($final->isEmpty())
            <p class="muted">Jelöld be az ellenőrizendő sorokat az összevetésben.</p>
        @else
            <p class="notice" data-final-review-count data-ready="{{ $ready->count() }}" data-blocked="{{ $final->count() - $ready->count() }}">
                {{ $ready->count() }} átvehető az ellenőrzés szerint · {{ $final->count() - $ready->count() }} akadályos
            </p>
            <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="import-final-review">
                <table class="data-table">
                    <thead><tr><th scope="col">Excel-cella</th><th scope="col">Műszakhely és idő</th><th scope="col">Javasolt változás</th><th scope="col">Az együttes ellenőrzés eredménye</th></tr></thead>
                    @foreach(['Átvehetők az ellenőrzés szerint' => $ready, 'Akadályos sorok' => $final->diffKeys($ready)] as $label => $group)
                        @if($group->isNotEmpty())
                        <tbody>
                            <tr><th scope="rowgroup" colspan="4">{{ $label }}</th></tr>
                            @foreach($group as $row)
                                <tr>
                                    <th scope="row">{{ $row['cell'] }}</th>
                                    <td>{{ $row['date'] }} · {{ $row['presence'] ?? $row['time'] }}<br>{{ $row['position'] }}</td>
                                    <td><strong>{{ $row['profile'] }}</strong><br><small>{{ $row['state'] === 'new' ? 'Új kiosztás' : 'Meglévő kiosztás módosítása' }}</small></td>
                                    <td>
                                        @forelse($row['blockers'] as $message)
                                            <div class="critical">{{ $message }}</div>
                                        @empty
                                            <span class="covered">Átvehető</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        @endif
                    @endforeach
                </table>
            </div>
        @endif
    </div>
</section>
