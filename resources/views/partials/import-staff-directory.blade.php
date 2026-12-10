@php
    $directory = $preview['directory'];
    $ready = collect($directory['planned'])->whereNull('blocker')->count();
    $duplicateNames = $preview['staff']->countBy('name');
@endphp
<section class="panel" aria-labelledby="import-directory" data-import-directory>
    <h2 id="import-directory" tabindex="-1">Névjegyzék és Excel-kódok</h2>
    <p>A névjegyzék kódjait az osztály aktív munkatársaihoz rendelheted az előnézetben.</p>
    <p class="notice" data-directory-count data-matches="{{ count($directory['matches']) }}" data-pending="{{ count($directory['pending']) }}" data-planned="{{ $ready }}">
        {{ count($directory['matches']) }} egyértelmű egyezés · {{ count($directory['pending']) }} kézzel tisztázandó ·
        {{ $ready }} előnézeti hozzárendelés
    </p>
    <h3 id="directory-matches">Egyértelmű egyezések</h3>
    @if($directory['matches'] === [])
        <p class="muted">Nincs egyértelmű egyezés az aktív SBOard-munkatársak között.</p>
    @else
        @if(collect($directory['matches'])->contains(fn ($row) => !$row['existing']))
            <div class="toolbar">
                <button type="button" data-directory-select-all hidden>Összes új, egyértelmű egyezés kijelölése</button>
            </div>
        @endif
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="directory-matches">
            <table class="data-table">
                <thead><tr><th scope="col">Excel-kód</th><th scope="col">Név a munkafüzetben</th><th scope="col">SBOard-munkatárs</th><th scope="col">Hozzárendelés</th></tr></thead>
                <tbody>
                @foreach($directory['matches'] as $row)
                    <tr>
                        <th scope="row">{{ $row['code'] }} <small>· {{ $row['cell'] }}</small></th>
                        <td>{{ $row['name'] }}</td><td>{{ $preview['staff'][$row['person']]->name }}</td>
                        <td>
                            @if($row['existing'])
                                Már beállítva
                            @else
                                <label class="check">
                                    <input type="checkbox" name="directory[{{ $row['cell'] }}]" value="{{ $row['person'] }}" form="roster-import-form"
                                        aria-label="{{ $row['code'] }} kód hozzárendelése {{ $preview['staff'][$row['person']]->name }} munkatárshoz"
                                        data-directory-match @checked($row['selected'] !== null)>
                                    Kijelöl
                                </label>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <h3 id="directory-pending">Kézzel tisztázandók</h3>
    @if($directory['pending'] === [])
        <p class="muted">Nincs kézzel tisztázandó névjegyzéksor.</p>
    @else
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="directory-pending">
            <table class="data-table">
                <thead><tr><th scope="col">Excel-kód</th><th scope="col">Név a munkafüzetben</th><th scope="col">Tisztázandó részlet</th><th scope="col">SBOard-munkatárs</th></tr></thead>
                <tbody>
                @foreach($directory['pending'] as $row)
                    <tr>
                        <th scope="row">{{ $row['code'] ?: '–' }} <small>· {{ $row['cell'] }}</small></th>
                        <td>{{ $row['name'] ?: '–' }}</td>
                        <td>{{ $row['reason'] }}</td>
                        <td>
                            @if($row['selectable'] && $preview['staff']->isNotEmpty())
                                <select name="directory[{{ $row['cell'] }}]" form="roster-import-form" aria-label="Munkatárs kiválasztása a {{ $row['cell'] }} cella Excel-kódjához">
                                    <option value="">Egyeztetendő</option>
                                    @foreach($preview['staff'] as $person)
                                        <option value="{{ $person->id }}" @selected($row['selected'] === (int) $person->id)>{{ $person->name }}{{ $duplicateNames[$person->name] > 1 ? ' · #'.$person->id : '' }}</option>
                                    @endforeach
                                </select>
                            @else
                                <span class="muted">–</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if($directory['matches'] !== [] || $directory['pending'] !== [])
        <div class="fields">
            <button type="submit" class="primary" name="intent" value="directory" form="roster-import-form">Kód-hozzárendelések előnézete</button>
        </div>
    @endif
    @if($directory['planned'] !== [])
        <h3 id="directory-planned">Tervezett hozzárendelések</h3>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="directory-planned">
            <table class="data-table">
                <thead><tr><th scope="col">Munkatárs</th><th scope="col">Jelenlegi kód</th><th scope="col">Excel-kód</th><th scope="col">Eredmény</th></tr></thead>
                <tbody>
                    @foreach($directory['planned'] as $row)
                        @php $person = $preview['staff'][$row['selected']]; @endphp
                        <tr>
                            <th scope="row">{{ $person->name }}</th>
                            <td>{{ $person->import_code ?? '–' }}</td>
                            <td>{{ $row['code'] }}</td>
                            <td>
                                @if($row['blocker'])
                                    <span class="critical">{{ $row['blocker'] }}</span>
                                @elseif($person->import_code_key === $row['key'])
                                    Már beállítva
                                @elseif($person->import_code !== null)
                                    <span class="warning">A jelenlegi kód lecserélődne</span>
                                @else
                                    <span class="covered">Új Excel-kód</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
