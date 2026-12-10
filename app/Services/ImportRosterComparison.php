<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class ImportRosterComparison
{
    public function __construct(
        private DepartmentContext $context,
        private WorkTime $clock,
        private RosterRules $rules,
        private DepartmentAvailability $availability,
        private PairingRules $pairings,
    ) {}

    public function compare(Time $month, array $preview, array $virtualShifts = []): array
    {
        $start = $month->startOfMonth()->subDays(2);
        $end = $month->startOfMonth()->addMonth()->addDays(2);
        $utc = fn ($value) => Time::parse($value, RosterRules::ZONE)->utc()->toDateTimeString();
        $period = fn ($from, $until) => $from.'|'.$until;
        $shifts = $this->context->shifts()->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->get()->keyBy('id');
        $shifts = $shifts->union(collect($virtualShifts)->keyBy('id'));
        $byPeriod = $shifts->groupBy(fn ($shift) => $period($shift->starts_at, $shift->ends_at));
        $names = $this->context->people()->pluck('name', 'id');
        $assigned = DB::table('assignments')->whereIn('shift_id', $shifts->keys())->get()->map(function ($row) use ($shifts, $names) {
            $shift = $shifts[$row->shift_id];
            $record = (object) ((array) $row + (array) $shift);
            [$from, $until] = $this->clock->window($record);
            $work = collect($this->clock->intervals($record))->where('code', '!=', 'standby');
            return (object) [
                'id' => $shift->id, 'person' => $row->person_id, 'name' => $names[$row->person_id], 'area' => $shift->area,
                'position' => $row->position_label, 'fixed' => WorkTime::isFixed($row), 'night' => $shift->night,
                'starts_at' => $from->toDateTimeString(), 'ends_at' => $until->toDateTimeString(),
                'work_start' => $work->min('start'), 'work_end' => $work->max('end'),
            ];
        });
        $byShift = $assigned->groupBy('id');
        $bookings = $assigned->groupBy('person');
        $external = $this->availability->bookings($start, $end);
        $pairingRules = $this->pairings->active($start, $end);
        $pairingBookings = $pairingRules === [] ? [] : $bookings->map(fn ($slots) => $slots->all())->all();
        $absences = $this->context->personRows('absences')->where('starts_at', '<', $end->utc())
            ->where('ends_at', '>', $start->utc())->get()->groupBy('person_id');

        $rows = [];
        $proposed = [];
        foreach ($preview['assignments'] as $entry) {
            [$shiftFrom, $shiftUntil] = array_map($utc, $preview['splitCandidates'][$entry['cell']]['bounds']);
            [$from, $until] = isset($entry['bounds']) ? array_map($utc, $entry['bounds']) : [$shiftFrom, $shiftUntil];
            $candidates = $byPeriod[$period($shiftFrom, $shiftUntil)] ?? collect();
            $source = (object) [
                'id' => $candidates->count() === 1 ? $candidates->first()->id : null,
                'starts_at' => $from, 'ends_at' => $until, 'area' => $candidates->count() === 1 ? $candidates->first()->area : null,
                'work_start' => Time::parse($from, 'UTC')->timestamp, 'work_end' => Time::parse($until, 'UTC')->timestamp,
                'night' => str_starts_with($entry['time'], '20:00'), 'window' => $period($shiftFrom, $shiftUntil),
            ];
            $index = count($rows);
            if ($entry['person'] !== null) {
                $proposed[$entry['person']][$index] = $source;
            }

            $row = $entry + ['proposal_bounds' => [$source->starts_at, $source->ends_at], 'state' => 'pending', 'current' => [], 'notes' => [], 'conflicts' => [], 'shift' => null];
            if ($entry['person'] === null) {
                $row['notes'][] = 'Előbb rendelj hozzá SBOard-munkatársat.';
            }
            if ($source->id === null) {
                $row['notes'][] = $candidates->isEmpty() ? 'Nincs azonos időpontú SBOard-műszak.'
                    : 'Több SBOard-műszak van ebben az idősávban.';
            } else {
                $row['shift'] = $source->id;
                if ($entry['person'] !== null) {
                    $row = $this->matchAssignment($row, $source, $byShift[$source->id] ?? collect());
                }
            }

            $messages = $preview['questions'][$entry['cell']] ?? [];
            foreach ($messages as $message) {
                if (str_contains($message, 'Távol jelölésbe ütközik') || str_starts_with($message, 'Átfedés a váltásnál')) {
                    $row['conflicts'][] = $message;
                } elseif (str_starts_with($message, 'Rés a váltásnál') || str_starts_with($message, 'Fedezetlen műszak')) {
                    $row['notes'][] = $message;
                }
            }

            if ($entry['person'] !== null) {
                $person = $entry['person'];
                if ($source->area !== null && $pairingRules !== []) {
                    $replaced = array_column($row['current'], 'person');
                    $team = ($byShift[$source->id] ?? collect())->reject(fn ($current) => in_array($current->person, $replaced, true))
                        ->filter(fn ($current) => $current->starts_at < $source->ends_at && $current->ends_at > $source->starts_at)
                        ->pluck('person')->all();
                    if ($this->pairings->blocked($person, $source, $team, $pairingBookings, $pairingRules)) {
                        $row['conflicts'][] = 'Osztályszintű párosítási tiltásba ütközik.';
                    }
                }
                $nominal = (object) ['starts_at' => $shiftFrom, 'ends_at' => $shiftUntil, 'night' => $source->night];
                $actual = [['start' => $source->work_start, 'end' => $source->work_end]];
                if (($absences[$person] ?? collect())->contains(fn ($absence) => RosterRules::blocksAssignment($absence, $nominal, $actual))) {
                    $row['conflicts'][] = 'Rögzített SBOard-távolléttel ütközik.';
                }
                foreach ($bookings[$person] ?? [] as $other) {
                    if ($other->id !== $source->id && ($issue = $this->rules->conflict($source, $other)) !== null) {
                        $row['conflicts'][] = 'Másik SBOard-kiosztás: '.$issue.'.';
                    }
                }
                foreach ($external[$person] ?? [] as $other) {
                    if ($this->rules->conflict($source, $other) !== null) {
                        $row['conflicts'][] = 'Másik osztály miatti műszak- vagy pihenőidő-ütközés.';
                    }
                }
            }
            $rows[] = $row;
        }

        foreach ($proposed as $personRows) {
            foreach ($personRows as $index => $source) {
                foreach ($personRows as $otherIndex => $other) {
                    if ($otherIndex <= $index || $rows[$index]['cell'] === $rows[$otherIndex]['cell']) continue;
                    $issue = $this->rules->conflict($source, $other);
                    if ($issue !== null && ($source->window !== $other->window || $issue === 'átfedő műszakok')) {
                        $rows[$index]['conflicts'][] = 'Excel '.$rows[$otherIndex]['cell'].': '.$issue.'.';
                        $rows[$otherIndex]['conflicts'][] = 'Excel '.$rows[$index]['cell'].': '.$issue.'.';
                    }
                }
            }
        }

        $represented = array_fill_keys(array_column($rows, 'cell'), true);
        foreach (array_diff_key($preview['splitCandidates'], $represented) as $cell => $candidate) {
            $rows[] = $candidate + [
                'cell' => $cell, 'profile' => null, 'state' => 'pending', 'current' => [], 'conflicts' => [], 'shift' => null,
                'notes' => $preview['questions'][$cell] ?? ['A forráscellát előbb egyeztesd.'],
            ];
        }

        foreach ($rows as &$row) {
            $row['conflicts'] = array_values(array_unique($row['conflicts']));
            $row['review_key'] = in_array($row['state'], ['new', 'change'], true)
                ? hash('sha256', json_encode([
                    $row['cell'], $row['shift'], $row['position'], $row['state'], $row['person'], $row['proposal_bounds'],
                    array_map(fn ($current) => [$current->person, $current->position, $current->starts_at, $current->ends_at, $current->fixed], $row['current']),
                ], JSON_THROW_ON_ERROR))
                : null;
        }
        unset($row);
        return $rows;
    }

    public function review(array $rows, array $requested): array
    {
        $allowed = array_fill_keys(array_filter(array_column($rows, 'review_key')), true);
        $requested = array_values(array_unique($requested));
        $selected = array_values(array_filter($requested, fn ($key) => isset($allowed[$key])));

        return ['selected' => $selected, 'removed' => count($requested) - count($selected)];
    }

    private function matchAssignment(array $row, object $source, \Illuminate\Support\Collection $existing): array
    {
        $samePerson = $existing->firstWhere('person', $row['person']);
        $positionKey = fn ($label) => mb_strtolower(trim($label ?? ''));
        $sameSeat = $existing->filter(fn ($current) => $positionKey($current->position) === $positionKey($row['position'])
            && $current->starts_at < $source->ends_at && $current->ends_at > $source->starts_at);
        if ($samePerson !== null) {
            $row['current'][] = $samePerson;
            $sameTime = $samePerson->starts_at === $source->starts_at && $samePerson->ends_at === $source->ends_at;
            $samePosition = $samePerson->position === null || $positionKey($samePerson->position) === $positionKey($row['position']);
            $row['state'] = $sameTime && $samePosition ? 'same' : 'change';
            if ($samePerson->position === null) $row['notes'][] = 'A meglévő műszakhely nincs külön megnevezve.';
            if ($row['state'] === 'change' && $samePerson->fixed) $row['conflicts'][] = 'A meglévő kiosztás védett az újratervezésnél.';
            if ($sameSeat->contains(fn ($current) => $current->person !== $samePerson->person)) {
                $row['conflicts'][] = 'A megnevezett helyre már másik munkatárs is ki van jelölve ebben az időben.';
            }
        } elseif ($sameSeat->count() === 1) {
            $row['state'] = 'change';
            $row['current'] = $sameSeat->values()->all();
            if ($sameSeat->first()->fixed) $row['conflicts'][] = 'A hely jelenlegi kiosztása védett az újratervezésnél.';
        } elseif ($sameSeat->count() > 1) {
            $row['current'] = $sameSeat->values()->all();
            $row['notes'][] = 'A helyhez több jelenlegi kiosztás tartozik, ezért a változás nem azonosítható egyértelműen.';
        } else {
            $row['state'] = 'new';
            if ($existing->isNotEmpty()) $row['notes'][] = 'Új munkatárs a műszakban. A meglévő csapathoz ebből a cellából nem következik levétel.';
        }
        return $row;
    }
}
