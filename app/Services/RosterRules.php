<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RosterRules
{
    public const ZONE = 'Europe/Budapest';
    private const REST_HOURS = 11;

    public function __construct(
        private WorkTime $clock,
        private DepartmentContext $context,
        private DepartmentAvailability $availability,
        private PairingRules $pairings,
    ) {}

    public const ABSENCE_SCOPES = [
        'day' => 'Nappali műszakok (-n)',
        'night' => 'Éjszakai műszakok (-é)',
        'all' => 'A nap minden műszaka (jelöletlen monogram)',
    ];

    public static function blocksShift(object $absence, object $shift): bool
    {
        return match ($absence->shift_scope ?? null) {
            'day', 'night', 'all' => $absence->starts_at <= $shift->starts_at
                && $absence->ends_at > $shift->starts_at
                && ($absence->shift_scope === 'all' || ($absence->shift_scope === 'night') === (bool) $shift->night),
            default => $absence->starts_at < $shift->ends_at && $absence->ends_at > $shift->starts_at,
        };
    }

    public static function blocksAssignment(object $absence, object $shift, array $intervals): bool
    {
        if (isset($absence->shift_scope)) {
            return self::blocksShift($absence, $shift);
        }
        $from = Time::parse($absence->starts_at, 'UTC')->timestamp;
        $until = Time::parse($absence->ends_at, 'UTC')->timestamp;
        foreach ($intervals as $interval) {
            if ($interval['start'] < $until && $interval['end'] > $from) {
                return true;
            }
        }

        return false;
    }

    public function inspect(Time $start, Time $end, Collection $people, bool $dailyCoverage = false): array
    {
        $monthStart = $start->startOfMonth();
        $monthEnd = $end->subSecond()->startOfMonth()->addMonth();
        $shifts = $this->context->shifts()
            ->where('starts_at', '<', $monthEnd->addDay()->utc())
            ->where('ends_at', '>', $monthStart->subDay()->utc())
            ->orderBy('starts_at')->orderBy('id')->get()->keyBy('id');
        $assignments = DB::table('assignments')->whereIn('shift_id', $shifts->keys())->get();
        $visible = $shifts->filter(fn ($shift) => $shift->starts_at < $end->utc()->toDateTimeString()
            && $shift->ends_at > $start->utc()->toDateTimeString());
        $byShift = $assignments->groupBy('shift_id');
        $absences = $this->context->personRows('absences')->where('starts_at', '<', $end->addDay()->utc())
            ->where('ends_at', '>', $start->subDay()->utc())->get()->groupBy('person_id');
        $external = $this->availability->bookings($start->subDay(), $end->addDays(2));
        $pairingRules = $this->pairings->active($start->subDay(), $end->addDay());
        $pairingBookings = $pairingRules ? $this->pairings->storedBookings($start->subDay(), $end->addDay()) : [];
        $issues = [];
        $coverageMissing = [];
        $coverageMessages = [];
        $positions = [];
        $staffing = [];

        foreach ($visible as $shift) {
            $scheduled = ($byShift[$shift->id] ?? collect())->pluck('person_id')->all();
            if ($pairingRules && collect($scheduled)->contains(fn ($person) =>
                $this->pairings->blocked($person, $shift, $scheduled, $pairingBookings, $pairingRules))) {
                $issues[$shift->id][] = 'Osztályszintű párosítási tiltásba ütköző kiosztás.';
            }
            $team = ($byShift[$shift->id] ?? collect())->map(fn ($row) => $people[$row->person_id]);
            $intervals = ($byShift[$shift->id] ?? collect())->mapWithKeys(fn ($row) => [
                $row->person_id => $this->clock->intervals((object) ((array) $row + (array) $shift)),
            ]);
            $available = $team->reject(function ($person) use ($absences, $shift, $intervals, &$issues) {
                $absent = ($absences[$person->id] ?? collect())->contains(
                    fn ($absence) => self::blocksAssignment($absence, $shift, $intervals[$person->id])
                );
                if ($absent) {
                    $issues[$shift->id][] = $person->name.' jóváhagyott távollétben van.';
                }
                return $absent;
            });
            $pinned = ($byShift[$shift->id] ?? collect())->whereNotNull('position_label')->pluck('position_label', 'person_id')->all();
            $cuts = $dailyCoverage ? $this->midnightCuts($shift) : [];
            $profile = $this->coverageProfile($shift, $available, $intervals->all(), $pinned, $cuts, $dailyCoverage);
            if ($dailyCoverage) $staffing[$shift->id] = $profile['staffing'];
            $gaps = $profile['gaps'];
            $positions[$shift->id] = $profile['positions'];
            if ($gaps !== []) {
                $coverageMissing[$shift->id] = true;
                $coverageMessages[$shift->id] = array_keys($gaps);
                $issues[$shift->id] = array_merge($issues[$shift->id] ?? [], array_keys($gaps));
            }
        }

        foreach ($assignments->groupBy('person_id') as $personId => $rows) {
            $person = $people[$personId];
            $work = $rows->map(function ($row) use ($shifts) {
                $shift = clone $shifts[$row->shift_id];
                $assignment = (object) ((array) $row + (array) $shift);
                [$from, $until] = $this->clock->window($assignment);
                $shift->starts_at = $from->toDateTimeString();
                $shift->ends_at = $until->toDateTimeString();
                $intervals = collect($this->clock->intervals($assignment))->where('code', '!=', 'standby');
                $shift->work_start = $intervals->min('start');
                $shift->work_end = $intervals->max('end');
                return $shift;
            })->sortBy('starts_at')->values();
            foreach ($work as $index => $next) {
                if ($visible->has($next->id) && collect($external[$personId] ?? [])->contains(fn ($other) => $this->conflict($next, $other) !== null)) {
                    $issues[$next->id][] = $person->name.' – másik osztály miatti műszak- vagy pihenőidő-ütközés.';
                }
                for ($i = $index - 1; $i >= 0; $i--) {
                    $previous = $work[$i];
                    $message = $this->conflict($previous, $next);
                    if ($message) {
                        foreach ([$previous, $next] as $shift) {
                            if ($visible->has($shift->id)) {
                                $issues[$shift->id][] = $person->name.' – '.$message.'.';
                            }
                        }
                    }
                }
            }
        }

        return [$visible, $byShift, array_map(fn ($items) => array_unique($items), $issues), $coverageMissing, $positions, $staffing, $coverageMessages];
    }

    private function midnightCuts(object $shift): array
    {
        $start = Time::parse($shift->starts_at, 'UTC')->tz(self::ZONE);
        $end = Time::parse($shift->ends_at, 'UTC')->tz(self::ZONE);
        $cuts = [];
        for ($midnight = $start->startOfDay()->addDay(); $midnight < $end; $midnight = $midnight->addDay()) {
            $cuts[] = $midnight->timestamp;
        }
        return $cuts;
    }

    public function conflict(object $first, object $second): ?string
    {
        [$previous, $next] = $first->starts_at <= $second->starts_at ? [$first, $second] : [$second, $first];
        $finish = $previous->work_end;
        $begin = $next->work_start;
        $hasWork = $finish !== null && $begin !== null;
        return match (true) {
            $next->starts_at < $previous->ends_at => 'átfedő műszakok',
            $hasWork && $begin < $finish + self::REST_HOURS * 3600 => '11 óránál rövidebb pihenő',
            $hasWork && (bool) $previous->night && Time::createFromTimestamp($finish, self::ZONE)
                ->isSameDay(Time::createFromTimestamp($begin, self::ZONE))
                => 'új műszak az éjszakás műszak befejezésének napján',
            default => null,
        };
    }

    public function coverageGaps(object $shift, Collection $available, array $intervals): array
    {
        return $this->coverageProfile($shift, $available, $intervals)['gaps'];
    }

    public function coverageProfile(object $shift, Collection $available, array $intervals, array $pinned = [], array $extraCuts = [], bool $recordStaffing = false): array
    {
        $cuts = [Time::parse($shift->starts_at, 'UTC')->timestamp, Time::parse($shift->ends_at, 'UTC')->timestamp];
        foreach ($intervals as $personIntervals) {
            if ($personIntervals === []) {
                continue;
            }
            $cuts[] = $personIntervals[0]['start'];
            $cuts[] = $personIntervals[array_key_last($personIntervals)]['end'];
            foreach ($personIntervals as $interval) {
                if ($interval['code'] === 'standby') {
                    array_push($cuts, $interval['start'], $interval['end']);
                }
            }
        }
        $cuts = array_values(array_unique(array_merge($cuts, $extraCuts)));
        sort($cuts);
        $gaps = [];
        $balance = 0;
        $requirements = Competencies::requirements($shift->required_skills);
        $positionRequirements = ShiftPositions::read($shift->required_positions ?? null);
        $positions = [];
        $staffing = [];
        $levels = $available->map(fn ($person) => Competencies::levels($person->skills));
        for ($i = 0; $i + 1 < count($cuts); $i++) {
            $time = $cuts[$i];
            $duration = $cuts[$i + 1] - $time;
            $onsite = $available->filter(fn ($person) => collect($intervals[$person->id])->contains(
                fn ($interval) => $interval['code'] !== 'standby' && $interval['start'] <= $time && $interval['end'] > $time
            ));
            $messages = $this->coverage($shift, $onsite);
            foreach ($requirements as $requirement) {
                $name = $requirement['name'];
                $minimum = $requirement['level'];
                $count = $requirement['count'];
                $distances = [];
                foreach ($onsite as $person) {
                    $level = $levels[$person->id][$name] ?? 0;
                    if ($level >= $minimum) {
                        $distances[] = abs(min(10, $minimum + 1) - $level);
                    }
                }
                $missing = max(0, $count - count($distances));
                if ($missing > 0) {
                    $label = 'Hiányzó kompetencia: '.$name;
                    if ($requirement['graded']) {
                        $label .= ' (legalább '.$minimum.'/10, hiányzik '.$missing.'/'.$count.' fő)';
                    }
                    $messages[$label.'.'] = $missing;
                }
                if ($requirement['graded']) {
                    sort($distances);
                    $balance += array_sum(array_slice($distances, 0, $count)) * $duration;
                }
            }
            if ($positionRequirements !== []) {
                $matches = ShiftPositions::match($positionRequirements, $onsite, $levels, $pinned);
                foreach ($matches as $index => $match) {
                    $missing = $match['needed'] - count($match['people']);
                    if ($missing > 0) {
                        $messages['Betöltetlen műszakhely: '.$match['label'].' ('.$missing.' fő).'] = $missing;
                    }
                    $matches[$index]['qualification'] = $positionRequirements[$index]['qualification'];
                }
                $positions[] = [
                    'time' => count($cuts) === 2 ? null : Time::createFromTimestamp($time, self::ZONE)->format('m.d. H:i').'–'
                        .Time::createFromTimestamp($cuts[$i + 1], self::ZONE)->format('m.d. H:i'),
                    'matches' => $matches,
                ];
            }
            if ($recordStaffing) {
                $medical = max(0, $shift->doctor_minimum - $onsite->whereIn('role', DepartmentContext::ROSTER_GROUPS['medical'])->count());
                $nursing = max(0, $shift->nurse_minimum - $onsite->where('role', 'nurse')->count());
                $staffing[] = [
                    'day' => Time::createFromTimestamp($time, self::ZONE)->toDateString(),
                    'medical' => ['required' => $shift->doctor_minimum * $duration, 'missing' => $medical * $duration],
                    'nursing' => ['required' => $shift->nurse_minimum * $duration, 'missing' => $nursing * $duration],
                    'professional' => count($messages) > (int) ($medical > 0) + (int) ($nursing > 0),
                ];
            }
            foreach ($messages as $message => $missing) {
                $label = count($cuts) === 2 ? $message
                    : Time::createFromTimestamp($time, self::ZONE)->format('m.d. H:i').'–'
                    .Time::createFromTimestamp($cuts[$i + 1], self::ZONE)->format('m.d. H:i').' · '.$message;
                $gaps[$label] = $missing * $duration;
            }
        }
        return ['gaps' => $gaps, 'balance' => $balance, 'positions' => $positions, 'staffing' => $staffing];
    }

    private function coverage(object $shift, Collection $available): array
    {
        $messages = [];
        $doctors = $available->whereIn('role', ['doctor', 'resident']);
        if ($doctors->count() < $shift->doctor_minimum) {
            $missing = $shift->doctor_minimum - $doctors->count();
            $messages['Hiányzó orvos: '.$missing.' fő.'] = $missing;
        }
        $nurses = $available->where('role', 'nurse')->count();
        if ($nurses < $shift->nurse_minimum) {
            $missing = $shift->nurse_minimum - $nurses;
            $messages['Hiányzó szakdolgozó: '.$missing.' fő.'] = $missing;
        }
        $hasResident = $doctors->contains('role', 'resident');
        if (($hasResident || $shift->supervisor_required)
            && ! $doctors->contains(fn ($person) => $person->role === 'doctor' && $person->supervisor)) {
            $messages[$hasResident ? 'A rezidens mellől hiányzik a kijelölt felügyelő.' : 'Hiányzó kijelölt felügyelő.'] = 1;
        }
        return $messages;
    }
}
