<form method="get" action="{{ $tablePage->path().'#'.$tablePage->fragment() }}" class="toolbar staff-search" data-staff-search>
    @foreach($tablePage->getOptions()['query'] as $name => $value)
        @if(!in_array($name, [$searchName, $roleName], true) && is_scalar($value))
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <label>{{ $searchLabel ?? 'Név vagy Excel-kód' }}
        <input type="search" name="{{ $searchName }}" value="{{ $searchTerm }}" maxlength="120" autocomplete="off"
            aria-describedby="{{ $tablePage->fragment() }}-search-hint">
    </label>
    @include('partials.staff-role-filter')
    <button>Szűrés</button>
    <small class="muted" id="{{ $tablePage->fragment() }}-search-hint">Szöveges keresés 3 karaktertől.</small>
    <p class="muted staff-search-status" data-staff-search-status role="status"></p>
</form>
