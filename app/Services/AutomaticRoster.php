<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AutomaticRoster
{
    public function __construct(
        private RosterRules $rules,
        private WorkTime $clock,
        private DepartmentContext $context,
        private DepartmentAvailability $availability,
        private PairingRules $pairings,
        private ShiftRequests $shiftRequests,
    ) {}

    public function propose(Time $start, Time $end, bool $replan = false, ?string $group = null, ?Collection $requestRows = null, array $trial = []): array
    {
        $people = $this->context->people()->orderBy('id')->get()->keyBy('id');
        $people = $people->union(collect($trial['people'] ?? [])->keyBy('id'));
        $eligiblePeople = $group === null ? $people : $people->whereIn('role', DepartmentContext::ROSTER_GROUPS[$group]);
        $shifts = $this->context->shifts()->where('starts_at', '<', $end->addDays(2)->utc())
            ->where('ends_at', '>', $start->subDay()->utc())
            ->orderBy('starts_at')->orderBy('id')->get()->keyBy('id');
        $assignments = DB::table('assignments')->whereIn('shift_id', $shifts->keys())
            ->orderBy('shift_id')->orderBy('person_id')->get()->groupBy('shift_id');
        $absences = $this->context->personRows('absences')->where('starts_at', '<', $end->addDay()->utc())
            ->where('ends_at', '>', $start->utc())->get()->groupBy('person_id');
        $frames = $this->context->personRows('work_periods')->where('starts_on', '<=', $end->toDateString())
            ->where('ends_on', '>=', $start->toDateString())->get()->groupBy('person_id');
        $frameTotals = [];
        foreach ($frames->flatten(1) as $frame) {
            $from = Time::parse($frame->starts_on, RosterRules::ZONE);
            $to = Time::parse($frame->ends_on, RosterRules::ZONE)->addDay();
            $frameTotals[$frame->id] = $this->clock->summarize($from, $to, [$frame->person_id])[$frame->person_id]['credit'] ?? 0;
        }
        $monthly = [];
        for ($month = $start->startOfMonth(); $month <= $end; $month = $month->addMonth()) {
            $monthly[$month->format('Y-m')] = $this->clock->summarize($month, $month->addMonth());
        }
        foreach ($trial['shifts'] ?? [] as $id => $shift) {
            $shifts->put($id, $shift);
        }
        $shifts = $shifts->sortBy('starts_at');
        foreach ($trial['absences'] ?? [] as $person => $rows) {
            $absences->put($person, ($absences[$person] ?? collect())->concat($rows));
        }
        foreach ($trial['assignments'] ?? [] as $row) {
            $assignments->put($row->shift_id, ($assignments[$row->shift_id] ?? collect())->push($row));
            $shift = $shifts[$row->shift_id];
            $booking = $this->booking($shift, $this->clock->intervals((object) ((array) $row + (array) $shift)));
            foreach ($this->splitMonths($booking) as $month => $minutes) {
                $monthly[$month][$row->person_id]['work'] = ($monthly[$month][$row->person_id]['work'] ?? 0) + $minutes;
            }
            foreach ($frames[$row->person_id] ?? [] as $frame) {
                $from = Time::parse($frame->starts_on, RosterRules::ZONE);
                $to = Time::parse($frame->ends_on, RosterRules::ZONE)->addDay();
                $frameTotals[$frame->id] += $this->minutesIn($booking, $from, $to);
            }
        }
        $bookings = $this->availability->bookings($start->subDay(), $end->addDays(2));
        $intervals = [];
        $locked = [];
        $original = $assignments;
        if ($replan) {
            $assignments = $assignments->map(function ($rows, $id) use ($shifts, $start, $end, $frames, $eligiblePeople, &$locked, &$monthly, &$frameTotals) {
                $shift = $shifts[$id];
                if (! $this->startsWithin($shift, $start, $end)) {
                    return $rows;
                }
                return $rows->filter(function ($row) use ($shift, $frames, $eligiblePeople, &$locked, &$monthly, &$frameTotals) {
                    if (WorkTime::isFixed($row)) {
                        $locked[$row->shift_id][] = $row->person_id;
                        return true;
                    }
                    if (! $eligiblePeople->has($row->person_id)) {
                        return true;
                    }
                    $booking = $this->booking($shift, $this->clock->intervals((object) ((array) $row + (array) $shift)));
                    foreach ($this->splitMonths($booking) as $month => $minutes) {
                        $monthly[$month][$row->person_id]['work'] -= $minutes;
                    }
                    foreach ($frames[$row->person_id] ?? [] as $frame) {
                        $from = Time::parse($frame->starts_on, RosterRules::ZONE);
                        $to = Time::parse($frame->ends_on, RosterRules::ZONE)->addDay();
                        $frameTotals[$frame->id] -= $this->minutesIn($booking, $from, $to);
                    }
                    return false;
                });
            });
        }
        foreach ($assignments as $shiftId => $rows) {
            foreach ($rows as $row) {
                $shift = $shifts[$shiftId];
                $times = $this->clock->intervals((object) ((array) $row + (array) $shift));
                $intervals[$shiftId][$row->person_id] = $times;
                $bookings[$row->person_id][] = $this->booking($shift, $times);
            }
        }

        $targets = $shifts->filter(fn ($shift) => $this->startsWithin($shift, $start, $end));
        $requestEffects = $replan ? $this->shiftRequests->forTargets($targets,
            $requestRows ?? $this->shiftRequests->planningRows($start, $end, $group)) : [];
        $pairingRules = $this->pairings->active($start->subDay(), $end->addDay());
        $orders = [$targets];
        if ($replan) {
            $orders[] = $targets->reverse();
            $orders[] = $targets->sortBy(function ($shift) use ($people, $absences, $bookings, $requestEffects) {
                $booking = $this->booking($shift, $this->clock->intervals((object) ((array) $shift + ['time_segments' => null])));
                $eligible = $people->reject(function ($person) use ($shift, $absences, $bookings, $booking, $requestEffects) {
                    if (! $person->active || ($requestEffects[$shift->id][$person->id]['blocked'] ?? false)
                        || $this->isAbsent($person->id, $shift, $absences)) {
                        return true;
                    }
                    foreach ($bookings[$person->id] ?? [] as $other) {
                        if ($other->id !== $shift->id && $this->rules->conflict($booking, $other) !== null) {
                            return true;
                        }
                    }
                    return false;
                });
                $ratios = [];
                if ($shift->doctor_minimum) {
                    $ratios[] = $eligible->whereIn('role', ['doctor', 'resident'])->count() / $shift->doctor_minimum;
                }
                if ($shift->nurse_minimum) {
                    $ratios[] = $eligible->where('role', 'nurse')->count() / $shift->nurse_minimum;
                }
                if ($shift->supervisor_required) {
                    $ratios[] = $eligible->where('role', 'doctor')->filter(fn ($person) => $person->supervisor)->count();
                }
                foreach (Competencies::requirements($shift->required_skills) as $rule) {
                    $ratios[] = $eligible->filter(fn ($person) => (Competencies::levels($person->skills)[$rule['name']] ?? 0) >= $rule['level'])
                        ->count() / $rule['count'];
                }
                return $ratios === [] ? INF : min($ratios);
            });
        }
        $best = null;
        foreach ($orders as $order) {
            $result = $this->build($order, $people, $eligiblePeople, $assignments, $original, $locked, $absences, $frames, $bookings, $intervals, $monthly, $frameTotals, $pairingRules, $requestEffects, $replan);
            if ($best === null || $result['score'] < $best['score']) {
                $best = $result;
            }
        }
        return array_replace(array_intersect_key($targets->all(), $best['draft']), $best['draft']);
    }

    private function build(
        Collection $targets,
        Collection $people,
        Collection $eligiblePeople,
        Collection $assignments,
        Collection $original,
        array $locked,
        Collection $absences,
        Collection $frames,
        array $bookings,
        array $intervals,
        array $monthly,
        array $frameTotals,
        array $pairingRules,
        array $requestEffects,
        bool $replan,
    ): array {
        $draft = [];
        $missing = 0;
        $changes = 0;
        $balance = 0;
        $preferredPairs = 0;
        $requestScore = 0;
        foreach ($targets as $id => $shift) {
            $existing = ($assignments[$id] ?? collect())->pluck('person_id');
            $previous = ($original[$id] ?? collect())->pluck('person_id')->all();
            $effects = $requestEffects[$id] ?? [];
            $available = $people->reject(fn ($person) => ($effects[$person->id]['blocked'] ?? false)
                || $this->isAbsent($person->id, $shift, $absences));
            $times = $intervals[$id] ?? [];
            $team = $people->only($existing->all())->reject(fn ($person) => ($effects[$person->id]['blocked'] ?? false)
                || ($absences[$person->id] ?? collect())->contains(fn ($absence) => RosterRules::blocksAssignment($absence, $shift, $times[$person->id])));
            $warnings = [];
            foreach ($locked[$id] ?? [] as $personId) {
                if ($pairingRules && $this->pairings->blocked($personId, $shift, $existing->all(), $bookings, $pairingRules)) {
                    $warnings[] = 'A rögzített kiosztás párosítási tiltásba ütközik. A rögzítés megmaradt.';
                }
                if (! $team->has($personId)) {
                    $warnings[] = $people[$personId]->name.' – a rögzített kiosztás jóváhagyott elérhetetlenséggel vagy távolléttel ütközik. A rögzítés megmaradt.';
                    continue;
                }
                $fixed = $this->booking($shift, $times[$personId]);
                foreach ($bookings[$personId] ?? [] as $other) {
                    if ($id === $other->id || ! ($conflict = $this->rules->conflict($fixed, $other))) {
                        continue;
                    }
                    $warnings[] = $people[$personId]->name.' – rögzített kiosztás: '.(($other->external ?? false) ? 'másik osztály miatti ütközés' : $conflict).'.';
                }
            }
            $pinned = ($assignments[$id] ?? collect())->whereNotNull('position_label')->pluck('position_label', 'person_id')->all();
            $profile = $this->rules->coverageProfile($shift, $team, $times, $pinned);
            $gaps = $profile['gaps'];
            if (! $replan && $gaps === []) {
                continue;
            }
            $newTimes = $this->clock->intervals((object) ((array) $shift + ['time_segments' => null]));
            $booking = $this->booking($shift, $newTimes);
            $added = [];
            $byMonth = $this->splitMonths($booking);
            $candidates = $available->intersectByKeys($eligiblePeople)->except($existing->all())->filter(function ($person) use ($bookings, $booking, $monthly, $byMonth) {
                if (! $person->active) {
                    return false;
                }
                foreach ($bookings[$person->id] ?? [] as $other) {
                    if ($this->rules->conflict($booking, $other) !== null) {
                        return false;
                    }
                }
                foreach ($byMonth as $month => $minutes) {
                    if ($person->maximum_hours !== null && ($monthly[$month][$person->id]['work'] ?? 0) + $minutes > $person->maximum_hours * 60) {
                        return false;
                    }
                }
                return true;
            });
            $blocked = false;
            while ($gaps !== [] && $candidates->isNotEmpty()) {
                $best = null;
                $blocked = false;
                foreach ($candidates as $person) {
                    $candidateTimes = $times + [$person->id => $newTimes];
                    $candidateTeam = $team->union([$person->id => $person]);
                    $candidateProfile = $this->rules->coverageProfile($shift, $candidateTeam, $candidateTimes, $pinned);
                    $candidateGaps = $candidateProfile['gaps'];
                    if ($person->role === 'resident' && collect(array_keys($candidateGaps))->contains(
                        fn ($message) => str_contains($message, 'kijelölt felügyelő')
                    )) {
                        continue;
                    }
                    $gain = array_sum($gaps) - array_sum($candidateGaps);
                    if ($gain <= 0) {
                        continue;
                    }
                    if ($pairingRules && $this->pairings->blocked($person->id, $shift, $existing->merge($added)->all(), $bookings, $pairingRules)) {
                        $blocked = true;
                        continue;
                    }
                    $frameCredits = [];
                    $targetGain = 0;
                    foreach ($frames[$person->id] ?? [] as $frame) {
                        $from = Time::parse($frame->starts_on, RosterRules::ZONE);
                        $to = Time::parse($frame->ends_on, RosterRules::ZONE)->addDay();
                        $frameCredits[$frame->id] = $this->minutesIn($booking, $from, $to);
                        $targetGain += min($frameCredits[$frame->id], max(0, $frame->target_minutes - $frameTotals[$frame->id]));
                    }
                    $monthlyGain = 0;
                    $load = 0;
                    foreach ($byMonth as $month => $minutes) {
                        $worked = $monthly[$month][$person->id]['work'] ?? 0;
                        $monthlyGain += min($minutes, max(0, ($person->minimum_hours ?? 0) * 60 - $worked));
                        $load += $worked;
                    }
                    $preference = $pairingRules ? $this->pairings->preferredWith($person->id, $shift, $team, $pairingRules) : 0;
                    $score = [$gain, -$candidateProfile['balance'], $effects[$person->id]['priority'] ?? 0, $targetGain, $monthlyGain, $preference,
                        (int) in_array($person->id, $previous, true), -$load, -$person->id];
                    if ($best === null || $score > $best['score']) {
                        $best = ['id' => $person->id, 'score' => $score, 'profile' => $candidateProfile,
                            'credits' => $frameCredits, 'preference' => $preference];
                    }
                }
                if ($best === null) {
                    break;
                }
                $personId = $best['id'];
                $preferredPairs += $best['preference'];
                $added[] = $personId;
                $team->put($personId, $people[$personId]);
                $times[$personId] = $newTimes;
                $bookings[$personId][] = $booking;
                $candidates->forget($personId);
                $profile = $best['profile'];
                $gaps = $profile['gaps'];
                foreach ($byMonth as $month => $minutes) {
                    $monthly[$month][$personId]['work'] = ($monthly[$month][$personId]['work'] ?? 0) + $minutes;
                }
                foreach ($best['credits'] as $frameId => $minutes) {
                    $frameTotals[$frameId] += $minutes;
                }
            }
            $final = array_merge($existing->all(), $added);
            foreach ($final as $personId) {
                $requestScore += $effects[$personId]['priority'] ?? 0;
            }
            if ($blocked && $gaps !== []) {
                $warnings[] = 'A hiányhoz alkalmas jelöltet párosítási tiltás is kizárt.';
            }
            $removed = array_values(array_diff($previous, $final));
            $added = array_values(array_diff($final, $previous));
            sort($added);
            sort($removed);
            $changes += count($added) + count($removed);
            $missing += array_sum($gaps);
            $balance += $profile['balance'];
            $gaps = array_keys($gaps);
            sort($gaps);
            $draft[$id] = ['shift' => $shift, 'add' => $added, 'remove' => $removed, 'locked' => $locked[$id] ?? [],
                'before' => $previous, 'after' => $final, 'positions' => $profile['positions'], 'gaps' => $gaps,
                'warnings' => array_values(array_unique($warnings)), 'request_effects' => $effects];
        }
        $frameDeficit = 0;
        foreach ($frames->flatten(1) as $frame) {
            $deficit = abs($frame->target_minutes - $frameTotals[$frame->id]);
            $frameDeficit += $deficit;
        }
        return ['draft' => $draft, 'score' => [$missing, $balance, -$requestScore, $frameDeficit, -$preferredPairs, $changes]];
    }

    private function startsWithin(object $shift, Time $start, Time $end): bool
    {
        return $shift->starts_at >= $start->utc()->toDateTimeString() && $shift->starts_at < $end->utc()->toDateTimeString();
    }

    private function isAbsent(int $person, object $shift, Collection $absences): bool
    {
        return ($absences[$person] ?? collect())->contains(
            fn ($absence) => RosterRules::blocksShift($absence, $shift)
        );
    }

    private function splitMonths(object $booking): array
    {
        $months = [];
        for ($month = Time::createFromTimestamp($booking->work_start, RosterRules::ZONE)->startOfMonth();
            $month->timestamp < $booking->work_end; $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = $this->minutesIn($booking, $month, $month->addMonth());
        }
        return $months;
    }

    private function minutesIn(object $booking, Time $start, Time $end): int
    {
        return intdiv(max(0, min($booking->work_end, $end->timestamp) - max($booking->work_start, $start->timestamp)), 60);
    }

    private function booking(object $shift, array $times): object
    {
        $work = collect($times)->where('code', '!=', 'standby');
        return (object) array_replace((array) $shift, [
            'starts_at' => Time::createFromTimestamp($times[0]['start'], 'UTC')->toDateTimeString(),
            'ends_at' => Time::createFromTimestamp($times[array_key_last($times)]['end'], 'UTC')->toDateTimeString(),
            'work_start' => $work->min('start'), 'work_end' => $work->max('end'),
        ]);
    }

    public function fingerprint(array $plan, ?string $group = null): string
    {
        return hash('sha256', json_encode([$group, array_map(fn ($item) => [
            $item['shift']->id, $item['shift']->version, $item['add'], $item['remove'], $item['locked'], $item['positions'], $item['gaps'],
            $item['warnings'], $item['request_effects'],
        ], $plan)], JSON_THROW_ON_ERROR));
    }
}
