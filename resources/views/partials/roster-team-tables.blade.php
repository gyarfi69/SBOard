    <section class="panel" aria-labelledby="roster-{{ $group }}">
        <div class="page-heading">
            <h2 id="roster-{{ $group }}" tabindex="-1">{{ $title }}</h2>
            @if($canPlan || $workspace->rosterGroup() === $group)
                <div class="toolbar">
                    <a class="button" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString(), 'group' => $group]) }}">Kiegészítés</a>
                    @if($mode === 'month')
                        <a class="button" href="{{ route('roster.suggestion', ['view' => $mode, 'date' => $date->toDateString(), 'group' => $group, 'strategy' => 'replan']) }}">Újratervezés</a>
                    @endif
                </div>
            @endif
        </div>
        <div class="data-table-wrap table-scroll" tabindex="0" role="region" aria-labelledby="roster-{{ $group }}">
            <table class="data-table">
                <thead><tr><th scope="col">Dátum</th><th scope="col">Műszak</th><th scope="col">Beosztott munkatársak</th><th scope="col">Létszámminimum</th></tr></thead>
                <tbody>
                @forelse($shifts as $shift)
                    @php
                        $minimum = $group === 'medical' ? $shift->doctor_minimum : $shift->nurse_minimum;
                        $members = $people->only(($assignments[$shift->id] ?? collect())->pluck('person_id')->all())
                            ->whereIn('role', \App\Services\DepartmentContext::ROSTER_GROUPS[$group]);
                    @endphp
                    @php
                        $qualifications = $group === 'medical' ? ['doctor', 'medical', 'resident', 'supervisor'] : ['nurse'];
                        $hasPositions = collect(\App\Services\ShiftPositions::read($shift->required_positions))
                            ->contains(fn ($position) => in_array($position['qualification'], $qualifications, true));
                    @endphp
                    @continue($members->isEmpty() && !$minimum && !$hasPositions)
                    <tr>
                        <th scope="row">{{ $local($shift->starts_at)->format('m.d.') }}</th>
                        <td><a href="#muszak-{{ $shift->id }}">{{ $shift->label }}</a><br><small>{{ $local($shift->starts_at)->format('H:i') }}–{{ $local($shift->ends_at)->format('H:i') }}</small></td>
                        <td>{{ $members->pluck('name')->join(', ') ?: 'Nincs kiosztás' }}
                            @include('partials.shift-position-coverage', [
                                'positionCoverage' => $positions[$shift->id] ?? [],
                                'positionNames' => fn ($ids) => $people->only($ids)->pluck('name')->join(', '),
                                'positionQualifications' => $qualifications,
                            ])
                        </td>
                        <td>{{ $minimum }} fő @isset($issues[$shift->id]) · <a href="#muszak-{{ $shift->id }}">Szabályjelzések</a> @endisset</td>
                    </tr>
                @empty
                    <tr><td colspan="4">Ebben az időszakban nincs műszak.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
