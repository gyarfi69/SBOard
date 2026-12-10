<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class WorkTime
{
    public function __construct(private DepartmentContext $context) {}
    public const CODES = [
        'regular' => 'Rendes munkaidő',
        'regular_duty' => 'Ügyelet rendes munkaidő terhére',
        'ordered_duty' => 'Egyoldalúan elrendelt ügyelet',
        'voluntary_extra' => 'Önként vállalt többletmunka',
        'overtime' => 'Rendkívüli munkaidő',
        'standby' => 'Készenlét',
        'call_in' => 'Készenlét alatti munkavégzés',
    ];

    public const ABSENCE_CODES = [
        'leave' => 'Szabadság',
        'sick_leave' => 'Keresőképtelenség',
        'other_absence' => 'Egyéb igazolt távollét',
    ];

    public function segments(object $assignment, int $duration): array
    {
        return $assignment->time_segments === null
            ? [['code' => 'regular', 'minutes' => $duration]]
            : json_decode($assignment->time_segments, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function isFixed(object $assignment): bool
    {
        return $assignment->is_locked || $assignment->time_segments !== null
            || $assignment->presence_from !== null || $assignment->position_label !== null;
    }

    public function window(object $assignment): array
    {
        $start = Time::parse($assignment->starts_at, 'UTC');
        $end = Time::parse($assignment->ends_at, 'UTC');
        return [
            $start->addRealMinutes($assignment->presence_from ?? 0),
            isset($assignment->presence_until) ? $start->addRealMinutes($assignment->presence_until) : $end,
        ];
    }

    public function intervals(object $assignment): array
    {
        [$from, $until] = $this->window($assignment);
        $start = $from->timestamp;
        $end = $until->timestamp;
        $intervals = [];
        foreach ($this->segments($assignment, intdiv($end - $start, 60)) as $segment) {
            $next = $start + $segment['minutes'] * 60;
            $intervals[] = ['start' => $start, 'end' => $next, 'code' => $segment['code']];
            $start = $next;
        }
        return $intervals;
    }

    public function summarize(Time $start, Time $end, array $personIds = []): array
    {
        $assignments = DB::table('assignments')->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
            ->where('shifts.department_id', $this->context->id())
            ->where('shifts.starts_at', '<', $end->utc())->where('shifts.ends_at', '>', $start->utc())
            ->select('person_id', 'time_segments', 'presence_from', 'presence_until', 'shifts.starts_at', 'shifts.ends_at', 'shifts.id');
        $absences = $this->context->personRows('absences')->where('credit_minutes', '>', 0)
            ->where('starts_at', '>=', $start->utc())->where('starts_at', '<', $end->utc());
        if ($personIds !== []) {
            $assignments->whereIn('person_id', $personIds);
            $absences->whereIn('person_id', $personIds);
        }

        $totals = [];
        foreach ($assignments->get() as $assignment) {
            foreach ($this->intervals($assignment) as $interval) {
                $minutes = intdiv(max(0, min($interval['end'], $end->timestamp) - max($interval['start'], $start->timestamp)), 60);
                if ($minutes > 0) {
                    $this->add($totals[$assignment->person_id], $interval['code'], $minutes);
                }
            }
        }
        foreach ($absences->get() as $absence) {
            $this->add($totals[$absence->person_id], $absence->credit_code, $absence->credit_minutes);
        }
        return $totals;
    }

    private function add(?array &$total, string $code, int $minutes): void
    {
        $total ??= ['codes' => [], 'work' => 0, 'credit' => 0];
        $total['codes'][$code] = ($total['codes'][$code] ?? 0) + $minutes;
        if (isset(self::CODES[$code]) && $code !== 'standby') {
            $total['work'] += $minutes;
        }
        if (in_array($code, ['regular', 'regular_duty'], true) || isset(self::ABSENCE_CODES[$code])) {
            $total['credit'] += $minutes;
        }
    }

    public static function format(int $minutes): string
    {
        $absolute = abs($minutes);
        return ($minutes < 0 ? '−' : '').intdiv($absolute, 60).':'.str_pad((string) ($absolute % 60), 2, '0', STR_PAD_LEFT);
    }

    public static function monthlyTargetStatus(object $person, int $minutes): array
    {
        return match (true) {
            $person->maximum_hours !== null && $minutes > $person->maximum_hours * 60 => ['warning', 'Maximum felett', 0],
            $person->minimum_hours !== null && $minutes < $person->minimum_hours * 60 => ['critical', 'Minimum alatt', 1],
            $person->minimum_hours !== null => ['covered', 'Minimum elérve', 2],
            $person->maximum_hours !== null => ['covered', 'Maximumon belül', 3],
            default => ['neutral', 'Nincs óracél', 4],
        };
    }
}
