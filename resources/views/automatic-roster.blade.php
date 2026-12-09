@extends('layout')
@section('title', $replan ? 'Hónap újratervezése' : 'Automatikus javaslat')
@section('content')
<a href="{{ route('roster', ['view' => $mode, 'date' => $date]) }}">‹ Vissza a beosztáshoz</a>
<div class="page-heading">
    <h1>{{ $replan ? 'Hónap újratervezése' : 'Automatikus javaslat' }}</h1>
    <a href="{{ route('help.article', $replan ? 'havi-ujratervezes' : 'automatikus-tervezes') }}">A javaslat súgója</a>
</div>
<p>{{ $start->format('Y. m. d.') }} – {{ $end->subDay()->format('Y. m. d.') }} · {{ $mode === 'week' ? 'Heti' : 'Havi' }} tervezet</p>
@php
    $newCount = array_sum(array_map(fn ($item) => count($item['add']), $plan));
    $removedCount = array_sum(array_map(fn ($item) => count($item['remove']), $plan));
    $gapsCount = count(array_filter($plan, fn ($item) => $item['gaps'] !== []));
    $names = fn ($ids) => implode(', ', $people->only($ids)->values()->all());
@endphp
@if($replan)
    <p class="notice">{{ $newCount }} új kiosztás · {{ $removedCount }} levétel · {{ $gapsCount }} műszak fennmaradó hiánnyal</p>
@endif
@if($plan === [])
    <p class="notice">A kiválasztott időszakban nincs kiegészítendő rögzített műszak.</p>
@else
    <div class="panel table-scroll">
        <table>
            <thead><tr><th scope="col">Műszak</th>
                @if($replan)
                    <th scope="col">Jelenlegi kiosztás</th><th scope="col">Változások</th><th scope="col">Javasolt kiosztás</th>
                @else
                    <th scope="col">Javasolt munkatársak</th>
                @endif
                <th scope="col">Fennmaradó hiány</th></tr></thead>
            <tbody>
            @foreach($plan as $item)
                @php $shift = $item['shift']; @endphp
                <tr>
                    <th scope="row">{{ $shift->label }}<br><small>{{ \Carbon\CarbonImmutable::parse($shift->starts_at, 'UTC')->setTimezone(\App\Services\RosterRules::ZONE)->format('m.d. H:i') }} · {{ $shift->area }}</small>
                        @foreach(\App\Services\Competencies::requirements($shift->required_skills) as $rule)
                            @if($rule['graded'])<div><small>{{ $rule['name'] }} · {{ $rule['level'] }}/10 · {{ $rule['count'] }} fő</small></div>@endif
                        @endforeach
                    </th>
                    @if($replan)
                        <td>{{ $names($item['before']) ?: '–' }}
                            @if($item['locked'])<div class="muted">Rögzítve: {{ $names($item['locked']) }}</div>@endif
                        </td>
                        <td>
                            @if($item['add'])<div class="covered">Hozzáadás: {{ $names($item['add']) }}</div>@endif
                            @if($item['remove'])<div class="warning">Levétel: {{ $names($item['remove']) }}</div>@endif
                            @if(!$item['add'] && !$item['remove']) – @endif
                        </td>
                    @endif
                    <td>{{ $names($replan ? $item['after'] : $item['add']) ?: '–' }}</td>
                    <td>@forelse($item['gaps'] as $gap)<div class="critical">{{ $gap }}</div>@empty <span class="covered">Lefedett a javaslattal</span>@endforelse
                        @foreach($item['warnings'] as $warning)<div class="warning">{{ $warning }}</div>@endforeach
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@if($newCount || $removedCount)
    <form method="post" action="{{ route('roster.suggestion.apply') }}">
        @csrf
        <input type="hidden" name="view" value="{{ $mode }}">
        <input type="hidden" name="date" value="{{ $date }}">
        @if($replan)<input type="hidden" name="strategy" value="replan">@endif
        <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
        <button class="primary">{{ $replan ? 'Újratervezett hónap mentése tervezetként' : $newCount.' kiosztás mentése tervezetként' }}</button>
    </form>
@endif
@endsection
