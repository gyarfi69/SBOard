@extends('layout')
@section('title', 'Excel-átvétel')
@section('content')
<div class="page-heading">
    <div>
        <h1>Excel-átvétel</h1>
        <p>{{ $month }} · Válaszd ki az átvenni kívánt sorokat a mentett piszkozatból.</p>
    </div>
    <a class="button" href="{{ route('roster.import', ['month' => $month]) }}">Vissza az Excel-előnézethez</a>
</div>
@if(session('transfer_saved'))
    <p class="notice" role="status">Átvétel mentve. Naplóbejegyzés: #{{ session('transfer_saved') }}.</p>
@endif
@if($error || session('transfer_error') || $errors->any())
    <p class="notice error" role="alert">{{ $error ?? session('transfer_error') ?? 'Ellenőrizd a kiválasztott sorokat és a mentési megerősítést.' }}</p>
@endif
@php
    $groups = ['targets' => 'Új célműszakok', 'assignments' => 'Kiosztások', 'absences' => 'Távol jelölések', 'codes' => 'Excel-kódok'];
@endphp
@if($plan)
    @if($checked)
        <section class="panel stack" aria-labelledby="transfer-result">
            <h2 id="transfer-result">Ellenőrzés eredménye</h2>
            <ul>
                @foreach($groups as $group => $title)
                    <li>{{ $title }} – {{ count($plan['operations'][$group]) }} ellenőrzött művelet</li>
                @endforeach
            </ul>
            @if($plan['blockers'])
                <div class="notice error" role="alert">
                    <strong>A csomag mentéséhez rendezd az akadályokat, majd ellenőrizd újra.</strong>
                    <ul>
                        @foreach($plan['blockers'] as $reason)<li>{{ $reason }}</li>@endforeach
                    </ul>
                </div>
            @elseif($confirmation)
                <form method="post" class="stack" action="{{ route('roster.import.transfer.commit') }}">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="confirmation" value="{{ $confirmation }}">
                    <label class="checkbox"><input type="checkbox" name="confirmed" value="1" required> Jóváhagyom az ellenőrzött csomag átvételét.</label>
                    <div><button class="primary">Átvétel mentése</button></div>
                    <p class="muted">A jóváhagyás 15 percig érvényes. A rendszer mentéskor újraellenőrzi a csomagot.</p>
                </form>
            @else
                <p role="status">Jelölj ki legalább egy átvehető sort az ellenőrzéshez.</p>
            @endif
        </section>
    @endif
    <section class="panel stack" aria-labelledby="transfer-choices">
        <h2 id="transfer-choices">Átveendő sorok</h2>
        <p>A tisztázandó cellákat az Excel-előnézetben egyeztesd. Új célműszakhoz a műszakot és a kiosztásait is jelöld ki.</p>
        <form class="stack" method="post" action="{{ route('roster.import.transfer.check') }}">
            @csrf
            <input type="hidden" name="month" value="{{ $month }}">
            @foreach($groups as $group => $title)
                <details @if($plan['picks'][$group]) open @endif>
                    <summary>{{ $title }} ({{ count($plan['options'][$group]) }})</summary>
                    <div class="stack">
                        @forelse($plan['options'][$group] as $key => $label)
                            <label class="checkbox">
                                <input type="checkbox" name="chosen[{{ $group }}][]" value="{{ $key }}" @checked(in_array($key, $plan['picks'][$group]))>
                                {{ $label }}
                            </label>
                        @empty
                            <p class="muted">Jelenleg nincs kijelölhető sor.</p>
                        @endforelse
                    </div>
                </details>
            @endforeach
            <div><button class="primary">Kijelölt csomag ellenőrzése</button></div>
        </form>
    </section>
@endif
@if($history->isNotEmpty())
    <section class="panel stack" aria-labelledby="transfer-history">
        <h2 id="transfer-history">Átvételi napló</h2>
        <ul>
            @foreach($history as $entry)
                <li>#{{ $entry->id }} · {{ \Carbon\CarbonImmutable::parse($entry->created_at, 'UTC')->tz('Europe/Budapest')->format('Y. m. d. H:i') }} · Piszkozatverzió {{ $entry->draft_version }}</li>
            @endforeach
        </ul>
    </section>
@endif
@endsection
