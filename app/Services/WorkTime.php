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

    public function intervals(object $assignment): array
    {
        $start = Time::parse($assignment->starts_at, 'UTC')->timestamp;
        $end = Time::parse($assignment->ends_at, 'UTC')->timestamp;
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
            ->select('person_id', 'time_segments', 'shifts.starts_at', 'shifts.ends_at', 'shifts.id');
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
}
