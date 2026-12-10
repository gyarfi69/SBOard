@if($tablePage->hasPages())
<nav class="table-pagination" aria-label="{{ $tableLabel }} lapozása">
    <ul>
        @if($tablePage->previousPageUrl())<li><a class="button" rel="prev" href="{{ $tablePage->previousPageUrl() }}">‹ Előző</a></li>@endif
        @foreach($tablePage->getUrlRange(1, $tablePage->lastPage()) as $number => $url)
            <li><a class="button" href="{{ $url }}" aria-label="{{ $number }}. oldal" @if($number === $tablePage->currentPage()) aria-current="page" @endif>{{ $number }}</a></li>
        @endforeach
        @if($tablePage->nextPageUrl())<li><a class="button" rel="next" href="{{ $tablePage->nextPageUrl() }}">Következő ›</a></li>@endif
    </ul>
</nav>
@endif
