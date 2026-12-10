<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ImportFinalReview
{
    public function __construct(
        private DepartmentContext $context,
        private WorkTime $clock,
        private RosterRules $rules,
        private DepartmentAvailability $availability,
        private PairingRules $pairings,
    ) {}

    public function inspect(Time $month, array $preview, array $virtualShifts = [], bool $strictSupervision = false): array
    {
        $selected = array_fill_keys($preview['review']['selected'], true);
        if ($selected === []) return [];

        $rows = collect($preview['comparison'])->filter(fn ($row) => isset($selected[$row['review_key']]))
            ->keyBy('review_key');
        $start = $month->startOfMonth()->subDays(2);
        $end = $month->startOfMonth()->addMonth()->addDays(2);
        $shifts = $this->context->shifts()->where('starts_at', '<', $end->utc())->where('ends_at', '>', $start->utc())->get()->keyBy('id');
        $shifts = $shifts->union(collect($virtualShifts)->keyBy('id'));
        $staff = $this->context->people()->get()->keyBy('id');
        $absences = $this->context->personRows('absences')->where('starts_at', '<', $end->utc())
            ->where('ends_at', '>', $start->utc())->get()->groupBy('person_id');
        $external = $this->availability->bookings($start, $end);
        $pairingRules = $this->pairings->active($start, $end);
        $baseline = [];
        foreach (DB::table('assignments')->whereIn('shift_id', $shifts->keys())->get() as $assignment) {
            $shift = $shifts[$assignment->shift_id];
            $record = (object) ((array) $assignment + (array) $shift);
            [$from, $until] = $this->clock->window($record);
            $baseline[$shift->id][$assignment->person_id] = $this->booking(
                $shift, $assignment->person_id, $from->toDateTimeString(), $until->toDateTimeString(),
                $this->clock->intervals($record), $assignment->position_label,
            );
        }

        $excelBlocks = collect($preview['absences'])->groupBy('person');
        $changes = [];
        $blocked = [];
        $splitRows = collect($preview['comparison'])->groupBy('cell');
        foreach ($rows as $key => $row) {
            $shift = $shifts[$row['shift']] ?? null;
            $person = $staff[$row['person']] ?? null;
            if ($shift === null || ! ($person->active ?? false)) {
                $blocked[$key][] = 'A műszak vagy az aktív munkatárs időközben változott.';
                continue;
            }

            $position = $this->position($shift, $row['position']);
            if ($position !== null && ! ShiftPositions::eligible($position, $person, Competencies::levels($person->skills))) {
                $blocked[$key][] = 'A munkatárs nem felel meg a műszakhely követelményeinek.';
            } elseif ($position === null && ! $this->fitsExcelRole($row['cell'][0], $person)) {
                $blocked[$key][] = 'A munkatárs szerepköre nem felel meg az Excelben jelölt műszakhelynek.';
            }
            [$from, $until] = $row['proposal_bounds'];
            $intervals = [['start' => Time::parse($from, 'UTC')->timestamp, 'end' => Time::parse($until, 'UTC')->timestamp, 'code' => 'regular']];
            $booking = $this->booking($shift, $person->id, $from, $until, $intervals, $position['label'] ?? null);
            if (($absences[$person->id] ?? collect())->contains(fn ($absence) => RosterRules::blocksAssignment($absence, $shift, $intervals))) {
                $blocked[$key][] = 'Rögzített SBOard-távolléttel ütközik.';
            }
            if (($excelBlocks[$person->id] ?? collect())->contains(fn ($absence) => $absence['date'] === $row['date']
                && ($absence['scope'] === 'all' || ($absence['scope'] === 'night') === (bool) $shift->night))) {
                $blocked[$key][] = 'Az Excel-lap Távol jelölése kizárja a kiosztást.';
            }
            $remove = array_column($row['current'], 'person');
            foreach ($row['current'] as $current) {
                if ($current->fixed) $blocked[$key][] = 'A jelenlegi kiosztás védett.';
            }
            foreach ($row['notes'] as $note) {
                if (str_starts_with($note, 'Rés a váltásnál') || str_starts_with($note, 'Fedezetlen műszak')) $blocked[$key][] = $note;
            }
            foreach ($row['conflicts'] as $message) {
                if (str_starts_with($message, 'Átfedés a váltásnál')) $blocked[$key][] = $message;
            }
            $changes[$key] = compact('booking', 'remove');
        }

        $limits = [];
        if ($staff->whereNotNull('maximum_hours')->isNotEmpty()) {
            foreach ([$month->startOfMonth(), $month->startOfMonth()->addMonth()] as $period) {
                $limits[] = [$period->timestamp, $period->addMonth()->timestamp, $this->clock->summarize($period, $period->addMonth())];
            }
        }

        // A kieső módosítások régi kiosztásai visszakerülnek a következő ellenőrzésbe.
        do {
            $before = count($blocked);
            foreach ($rows as $key => $row) {
                if (isset($blocked[$key]) || ! isset($preview['appliedSplits'][$row['cell']])) continue;
                if ($splitRows[$row['cell']]->contains(fn ($part) => $part['state'] !== 'same'
                    && (! isset($selected[$part['review_key']]) || isset($blocked[$part['review_key']])))) {
                    $blocked[$key][] = 'A váltás másik idősávja nincs kijelölve vagy nem vehető át.';
                }
            }

            $active = array_diff_key($changes, $blocked);
            $byShift = collect($active)->groupBy('booking.id', true);
            $projected = $baseline;
            foreach ($byShift as $shiftId => $items) {
                $removed = [];
                $added = [];
                foreach ($items as $key => $item) {
                    $person = $item['booking']->person;
                    if (isset($added[$person])) {
                        $message = 'Ugyanaz a munkatárs több sorral szerepel ugyanabban a műszakban.';
                        $blocked[$key][] = $message;
                        $blocked[$added[$person]][] = $message;
                    }
                    $added[$person] = $key;
                    foreach ($item['remove'] as $other) {
                        if (isset($removed[$other])) {
                            $message = 'Két változás is ugyanazt a meglévő kiosztást módosítaná.';
                            $blocked[$key][] = $message;
                            $blocked[$removed[$other]][] = $message;
                        }
                        $removed[$other] = $key;
                        unset($projected[$shiftId][$other]);
                    }
                }
                foreach ($items as $item) {
                    $projected[$shiftId][$item['booking']->person] = $item['booking'];
                }
            }
            $projectedBookings = collect($projected)->flatMap(fn ($items) => array_values($items))->groupBy('person')->all();
            $pairingBookings = array_map(fn ($items) => $items->all(), $projectedBookings);
            foreach (array_diff_key($active, $blocked) as $key => $item) {
                $booking = $item['booking'];
                foreach ($projectedBookings[$booking->person] ?? [] as $other) {
                    if ($other->id !== $booking->id && ($issue = $this->rules->conflict($booking, $other)) !== null) {
                        $blocked[$key][] = $issue.' ('.$other->label.', '.Time::parse($other->starts_at, 'UTC')->setTimezone(RosterRules::ZONE)->format('m.d. H:i').').';
                    }
                }
                foreach ($external[$booking->person] ?? [] as $other) {
                    if ($this->rules->conflict($booking, $other) !== null) $blocked[$key][] = 'Másik osztály miatti műszak- vagy pihenőidő-ütközés.';
                }
                $team = collect($projected[$booking->id])->filter(fn ($other) => $other->starts_at < $booking->ends_at
                    && $other->ends_at > $booking->starts_at)->keys()->all();
                if ($pairingRules !== [] && $this->pairings->blocked($booking->person, $booking, $team, $pairingBookings, $pairingRules)) {
                    $blocked[$key][] = 'Osztályszintű párosítási tiltásba ütközik.';
                }
                $person = $staff[$booking->person];
                if (($strictSupervision || $virtualShifts !== []) && $person->role === 'resident' && ! $this->hasSupervisor($booking, $projected[$booking->id], $staff, $shifts[$booking->id], $absences)) {
                    $blocked[$key][] = 'A teljes jelenléti idősávban kijelölt felügyelő szükséges a rezidens mellé.';
                }
                if ($person->maximum_hours !== null && $this->overLimit($person, $limits, $byShift->keys(), $baseline, $projected)) {
                    $blocked[$key][] = 'A kijelölt sorok együtt túllépnék a munkatárs havi órakeretét.';
                }
            }
            foreach ($byShift as $shiftId => $items) {
                if ($items->keys()->contains(fn ($key) => isset($blocked[$key]))) continue;
                $gaps = $this->newCoverageGaps($shifts[$shiftId], $baseline[$shiftId] ?? [], $projected[$shiftId], $staff, $absences);
                if ($gaps !== []) {
                    foreach ($items as $key => $item) {
                        $blocked[$key] = array_merge($blocked[$key] ?? [], $gaps);
                    }
                }
            }
        } while (count($blocked) > $before);

        return $rows->map(fn ($row, $key) => array_replace($row, [
            'blockers' => array_values(array_unique($blocked[$key] ?? [])),
        ]))->values()->all();
    }

    private function hasSupervisor(object $resident, array $team, Collection $staff, object $shift, Collection $absences): bool
    {
        $intervals = collect($team)->filter(fn ($person) => $staff[$person->person]->role === 'doctor' && $staff[$person->person]->supervisor
            && ! ($absences[$person->person] ?? collect())->contains(fn ($absence) => RosterRules::blocksAssignment($absence, $shift, $person->intervals)))
            ->flatMap(fn ($person) => $person->intervals)->where('code', '!=', 'standby')->sortBy('start');
        $cursor = $resident->work_start;
        foreach ($intervals as $interval) {
            if ($interval['start'] > $cursor) return false;
            $cursor = max($cursor, $interval['end']);
            if ($cursor >= $resident->work_end) return true;
        }

        return false;
    }

    private function fitsExcelRole(string $column, object $person): bool
    {
        return match ($column) {
            'C', 'J' => $person->role === 'doctor' && $person->supervisor,
            'D', 'G' => $person->role === 'doctor',
            'E', 'H', 'K', 'L' => in_array($person->role, ['doctor', 'resident'], true),
            default => true,
        };
    }

    public function position(object $shift, string $label): ?array
    {
        $label = mb_strtolower($label);
        foreach (ShiftPositions::read($shift->required_positions) as $requirement) {
            $name = mb_strtolower($requirement['label']);
            if ($name === $label || ($requirement['count'] > 1 && $name === preg_replace('/ [0-9]+$/D', '', $label))) {
                return $requirement;
            }
        }
        return null;
    }

    private function booking(object $shift, int $person, string $from, string $until, array $intervals, ?string $position): object
    {
        $work = collect($intervals)->where('code', '!=', 'standby');
        return (object) [
            'id' => $shift->id, 'label' => $shift->label, 'area' => $shift->area, 'night' => $shift->night,
            'person' => $person, 'starts_at' => $from, 'ends_at' => $until,
            'work_start' => $work->min('start'), 'work_end' => $work->max('end'),
            'intervals' => $intervals, 'position' => $position,
        ];
    }

    private function overLimit(object $person, array $limits, Collection $shiftIds, array $baseline, array $projected): bool
    {
        $minutes = function (?object $booking, int $from, int $until): int {
            return collect($booking->intervals ?? [])->where('code', '!=', 'standby')->sum(
                fn ($interval) => intdiv(max(0, min($until, $interval['end']) - max($from, $interval['start'])), 60)
            );
        };
        foreach ($limits as [$from, $until, $totals]) {
            $difference = $shiftIds->sum(fn ($id) => $minutes($projected[$id][$person->id] ?? null, $from, $until)
                - $minutes($baseline[$id][$person->id] ?? null, $from, $until));
            if ($difference > 0 && ($totals[$person->id]['work'] ?? 0) + $difference > $person->maximum_hours * 60) return true;
        }
        return false;
    }

    private function newCoverageGaps(object $shift, array $baseline, array $projected, Collection $staff, Collection $absences): array
    {
        $available = fn ($team) => collect($team)->reject(fn ($booking) => ($absences[$booking->person] ?? collect())
            ->contains(fn ($absence) => RosterRules::blocksAssignment($absence, $shift, $booking->intervals)));
        $baseline = $available($baseline);
        $projected = $available($projected);
        if ($baseline->all() === $projected->all()) return [];
        $cuts = $baseline->values()->concat($projected->values())->flatMap(fn ($booking) => $booking->intervals)
            ->flatMap(fn ($interval) => [$interval['start'], $interval['end']])->all();
        $gaps = fn ($team) => $this->rules->coverageProfile($shift, $staff->only($team->keys()->all()), $team->pluck('intervals', 'person')->all(),
            $team->whereNotNull('position')->pluck('position', 'person')->all(), $cuts)['gaps'];
        $key = fn ($message) => preg_replace(['/hiányzik [0-9]+\//u', '/: [0-9]+ fő\.$/u', '/ \([0-9]+ fő\)\.$/u',
            '/A rezidens mellől hiányzik a kijelölt felügyelő\./u'], ['hiányzik */', '.', '.', 'Hiányzó kijelölt felügyelő.'], $message);
        $previous = [];
        foreach ($gaps($baseline) as $message => $missing) $previous[$key($message)] = $missing;
        $new = [];
        foreach ($gaps($projected) as $message => $missing) {
            if ($missing > ($previous[$key($message)] ?? 0)) $new[] = 'Romlana a műszak lefedettsége: '.$message;
        }
        return $new;
    }
}
