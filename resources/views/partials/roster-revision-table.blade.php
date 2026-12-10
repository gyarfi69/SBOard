@php
    $local = fn ($value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->tz(\App\Services\RosterRules::ZONE);
    $teams = ['Orvosi kiosztás' => ['doctor', 'resident'], 'Ápolói kiosztás' => ['nurse']];
    if (collect($snapshot['shifts'])->flatMap(fn ($shift) => $shift['members'])->contains('role', 'other')) {
        $teams['Egyéb munkatársak'] = ['other'];
    }
@endphp
<div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-label="Havi műszakok és kiosztások">
    <table class="data-table">
        <thead><tr><th scope="col">Műszak és időpont</th>@foreach(array_keys($teams) as $team)<th scope="col">{{ $team }}</th>@endforeach @if($review)<th scope="col">Fedezeti jelzések</th>@endif</tr></thead>
        <tbody>
            @foreach($snapshot['shifts'] as $shift)
                <tr>
                    <th scope="row">{{ $shift['label'] }}<br><small>{{ $local($shift['starts'])->format('m.d. H:i') }} – {{ $local($shift['ends'])->format('m.d. H:i') }} · {{ $shift['area'] }}</small></th>
                    @foreach($teams as $groupRoles)
                        <td>
                            @forelse(collect($shift['members'])->whereIn('role', $groupRoles) as $member)
                                <div>{{ $member['name'] }}@if($member['position']) · {{ $member['position'] }}@endif
                                    @if($member['from'] !== $shift['starts'] || $member['until'] !== $shift['ends'])
                                        <small> · {{ $local($member['from'])->format('m.d. H:i') }} – {{ $local($member['until'])->format('m.d. H:i') }}</small>
                                    @endif
                                </div>
                            @empty –
                            @endforelse
                        </td>
                    @endforeach
                    @if($review)<td>@forelse($shift['gaps'] as $gap)<div class="warning">{{ $gap }}</div>@empty – @endforelse</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
