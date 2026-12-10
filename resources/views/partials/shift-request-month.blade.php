<div class="toolbar" aria-label="{{ $monthLabel ?? 'Igények hónapja' }}" role="group">
    <a class="button" href="{{ route($monthRoute, ['month' => $month->subMonth()->format('Y-m')]) }}">‹ Előző hónap</a>
    <form method="get" action="{{ route($monthRoute) }}">
        <label>Hónap <input type="month" name="month" value="{{ $month->format('Y-m') }}" required></label>
        <button>Ugrás</button>
    </form>
    <a class="button" href="{{ route($monthRoute, ['month' => $month->addMonth()->format('Y-m')]) }}">Következő hónap ›</a>
</div>
