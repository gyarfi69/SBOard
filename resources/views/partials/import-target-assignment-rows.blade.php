@if($entries->isEmpty())
    <p class="muted">Nincs megjeleníthető kiosztás.</p>
@else
    <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="{{ $tableLabel }}">
        <table class="data-table">
            <thead><tr><th scope="col">Cella</th><th scope="col">Nap és idő</th><th scope="col">Műszakhely és munkatárs</th><th scope="col">Ellenőrzés</th></tr></thead>
            <tbody>
            @foreach($entries as $entry)
                <tr>
                    <th scope="row">{{ $entry['cell'] }}</th><td>{{ $entry['date'] }} · {{ $entry['presence'] ?? $entry['time'] }}</td>
                    <td>{{ $entry['position'] }} · {{ $entry['profile'] ?? $entry['name'] ?? 'Egyeztetendő' }}</td>
                    <td>@forelse($entry['blockers'] as $reason)<div class="critical">{{ $reason }}</div>@empty <span class="covered">Átvehető</span>@endforelse</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
