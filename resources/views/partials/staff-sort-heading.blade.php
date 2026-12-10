@php
    $sortName = $sortPrefix.'_sort';
    $directionName = $sortPrefix.'_direction';
    $query = $tablePage->getOptions()['query'];
    $current = ($query[$sortName] ?? 'name') === $column;
    $direction = isset($query[$sortName]) ? ($query[$directionName] ?? 'asc') : 'asc';
    $next = $current && $direction === 'asc' ? 'desc' : 'asc';
    $url = $tablePage->path().'?'.http_build_query([$sortName => $column, $directionName => $next] + $query).'#'.$tablePage->fragment();
@endphp
<th scope="col" @class(['table-number' => $numeric ?? false]) @if($current) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a class="table-sort" data-staff-sort="{{ $column }}" href="{{ $url }}" aria-label="{{ $heading }} rendezése {{ $next === 'asc' ? 'növekvő' : 'csökkenő' }} sorrendben">
        {{ $heading }} <span aria-hidden="true">{{ $current ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}</span>
    </a>
</th>
