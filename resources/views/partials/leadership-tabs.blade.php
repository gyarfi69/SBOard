<nav class="tabs dashboard-tabs" aria-label="Vezetői irányítópult lapjai">
    @foreach(['overview' => 'Áttekintés', 'coverage' => 'Lefedettség', 'workload' => 'Terhelés', 'requests' => 'Igények'] as $key => $label)
        <a href="{{ route('leadership', ['tab' => $key, 'coverage_month' => $coverageMonth]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('roster.release', ['month' => $coverageMonth]) }}" @if($tab === 'release') aria-current="page" @endif>Jóváhagyás</a>
</nav>
