<div class="toolbar table-page-summary">
    <p class="muted" data-table-page-summary data-current="{{ $tablePage->currentPage() }}" data-pages="{{ $tablePage->lastPage() }}" data-total="{{ $tablePage->total() }}">
        {{ $tablePage->currentPage() }}. oldal / {{ $tablePage->lastPage() }} oldal ·
        @if($tablePage->total()){{ $tablePage->firstItem() }}–{{ $tablePage->lastItem() }}. sor, összesen @endif
        {{ $tablePage->total() }} munkatárs
    </p>
    <form method="get" action="{{ $tablePage->path().'#'.$tablePage->fragment() }}" aria-label="{{ $tableLabel }} listaméret">
        @foreach($tablePage->getOptions()['query'] as $name => $value)
            @if($name !== $sizeName && is_scalar($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
        @endforeach
        <label>Sorok oldalanként
            <select name="{{ $sizeName }}">
                <option value="25" @selected($tablePage->getOptions()['query'][$sizeName] === '25')>25</option>
                <option value="all" @selected($tablePage->getOptions()['query'][$sizeName] === 'all')>Összes</option>
            </select>
        </label>
        <button type="submit">Mutatás</button>
    </form>
    @if($allowSortReset ?? false)
        @php
            $sortPrefix = substr($tablePage->getPageName(), 0, -5);
            $query = $tablePage->getOptions()['query'];
        @endphp
        @if(isset($query[$sortPrefix.'_sort']))
            @php
                $resetQuery = array_diff_key($query, [$sortPrefix.'_sort' => true, $sortPrefix.'_direction' => true]);
                $resetUrl = $tablePage->path().'?'.http_build_query($resetQuery).'#'.$tablePage->fragment();
            @endphp
            <a class="button" data-staff-sort-reset href="{{ $resetUrl }}">Rendezés törlése</a>
        @endif
    @endif
</div>
