@php
    $segments = ['under' => 'Minimum alatt vagy 50% alatt', 'normal' => 'Céltartományban', 'near' => '90–100% a céltartományban', 'over' => 'Maximum felett'];
    $rated = array_sum(array_map(fn ($key) => $loadGroups->get($key, 0), array_keys($segments)));
    $underEnd = $rated ? 100 * $loadGroups->get('under', 0) / $rated : 0;
    $normalEnd = $rated ? 100 * ($loadGroups->get('under', 0) + $loadGroups->get('normal', 0)) / $rated : 0;
    $nearEnd = $rated ? $normalEnd + 100 * $loadGroups->get('near', 0) / $rated : 0;
    $ends = ['under' => $underEnd, 'normal' => $normalEnd, 'near' => $nearEnd, 'over' => 100];
    $start = 0;
    $point = fn (float $offset, int $radius) => sprintf('%.5F %.5F',
        50 + $radius * sin($offset / 100 * 2 * pi()), 50 - $radius * cos($offset / 100 * 2 * pi()));
    $shape = function (float $from, float $to) use ($point) {
        if ($to - $from >= 100) {
            return 'M50 3 A47 47 0 1 1 50 97 A47 47 0 1 1 50 3 Z M50 17 A33 33 0 1 1 50 83 A33 33 0 1 1 50 17 Z';
        }
        $inset = min(0.35, ($to - $from) / 8);
        $from += $inset;
        $to -= $inset;
        $large = (int) ($to - $from > 50);
        return 'M'.$point($from, 47).' A47 47 0 '.$large.' 1 '.$point($to, 47)
            .' L'.$point($to, 33).' A33 33 0 '.$large.' 0 '.$point($from, 33).' Z';
    };
    $descriptions = [];
    $ratios = [];
    foreach ($segments as $key => $title) {
        $count = $loadGroups->get($key, 0);
        $ratio = $rated ? 100 * $count / $rated : 0;
        $ratios[$key] = number_format($ratio, 1, ',', ' ').'%';
        $descriptions[$key] = $title.' · '.$count.' fő · '.$ratios[$key];
    }
    $chartBaseQuery = array_diff_key($workload->getOptions()['query'], ['load_group' => true]);
    $groupUrl = fn ($key) => $workload->path().'?'.http_build_query(
        $key === null ? $chartBaseQuery : ['load_group' => $key] + $chartBaseQuery
    ).'#vezetoi-terheles';
@endphp
<figure class="dashboard-figure workload-chart" aria-labelledby="workload-chart-title" data-workload-chart data-load-active="{{ $loadGroup }}">
    <figcaption id="workload-chart-title">
        <strong>Terhelés a havi óracélokhoz képest</strong>
        @if($rated)<small class="muted"> · Válassz egy szeletet a táblázat szűréséhez.</small>@endif
    </figcaption>
    @if($rated)
        <div class="workload-chart-ring" data-load-ring aria-hidden="true">
            <svg viewBox="0 0 100 100" class="workload-chart-visual">
                @foreach($segments as $key => $title)
                    @if($loadGroups->get($key, 0))
                        <path d="{{ $shape($start, $ends[$key]) }}" class="workload-chart-segment workload-chart-color--{{ $key }}"
                            data-load-slice="{{ $key }}" @if($key === $loadGroup) data-load-selected @endif
                            data-load-description="{{ $descriptions[$key] }}" fill-rule="evenodd" vector-effect="non-scaling-stroke"/>
                    @endif
                    @php
                        $start = $ends[$key];
                    @endphp
                @endforeach
            </svg>
            <span data-load-center>
                <strong>{{ $loadGroup ? $loadGroups->get($loadGroup, 0).' fő' : $rated }}</strong>
                <small data-load-center-label @if($loadGroup) hidden @endif>munkatárs</small>
                <small data-load-center-ratio @unless($loadGroup) hidden @endunless>{{ $ratios[$loadGroup] ?? '' }}</small>
            </span>
            <div class="workload-chart-tooltip" data-load-tooltip hidden></div>
        </div>
    @endif
    <div>
        <ul class="workload-chart-legend">
            @foreach($segments as $key => $title)
                <li data-load-group="{{ $key }}" data-load-count="{{ $loadGroups->get($key, 0) }}">
                    @if($loadGroups->get($key, 0) || $key === $loadGroup)
                        <a class="workload-chart-option" data-load-filter="{{ $key }}" data-load-end="{{ $ends[$key] }}"
                            href="{{ $groupUrl($key === $loadGroup ? null : $key) }}" aria-label="{{ $descriptions[$key] }}" @if($key === $loadGroup) aria-current="true" @endif>
                    @else
                        <span class="workload-chart-option">
                    @endif
                    <span class="workload-chart-swatch workload-chart-swatch--{{ $key }} workload-chart-color--{{ $key }}" aria-hidden="true"></span>
                    <span>{{ $title }}</span>
                    <strong>{{ $loadGroups->get($key, 0) }} fő</strong>
                    @if($loadGroups->get($key, 0) || $key === $loadGroup)</a>@else</span>@endif
                </li>
            @endforeach
        </ul>
        @if($loadGroups->get('unrated', 0))
            <p class="muted">{{ $loadGroups->get('unrated') }} fő havi óracél nélkül</p>
        @elseif(!$rated)
            <p class="muted">A szűréshez nem tartozik munkatárs.</p>
        @endif
    </div>
</figure>
