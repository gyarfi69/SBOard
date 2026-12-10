<figure class="dashboard-figure" aria-labelledby="daily-shortage-title">
    <figcaption id="daily-shortage-title"><strong>Napi létszámhiány</strong> <span class="muted">· {{ $month->locale('hu')->isoFormat('YYYY. MMMM') }}</span></figcaption>
    <div class="dashboard-chart-scroll" tabindex="0" role="region" aria-label="Görgethető napi oszlopdiagram">
        <div class="dashboard-chart">
            <div class="dashboard-chart-axis" aria-hidden="true"><span>100%</span><span>50%</span><span>0%</span></div>
            <ol>
                @foreach($days as $date => $day)
                    @php
                        $rate = $day['required'] ? 100 * $day['missing'] / $day['required'] : null;
                        $value = $rate === null ? ($day['shifts'] ? 'Nincs minimum' : 'Nincs műszakadat') : $percent($rate);
                    @endphp
                    <li>
                        <a href="{{ route('roster', ['section' => 'calendar', 'view' => 'week', 'date' => $date]) }}"
                            aria-label="{{ $date }} · {{ $value }}" title="{{ $date }} · {{ $value }}"
                            class="{{ $rate === null ? 'unmeasured' : ($rate > 0 ? 'shortage' : 'complete') }}"
                            style="--shortage: {{ $rate ?? 0 }}%">
                            <span class="dashboard-chart-bar" aria-hidden="true"></span>
                            <small aria-hidden="true">{{ (int) substr($date, -2) }}</small>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
    <p class="muted">Korall · hiány · Zöld · 0% hiány · Szaggatott · nincs adat vagy létszámminimum</p>
</figure>
