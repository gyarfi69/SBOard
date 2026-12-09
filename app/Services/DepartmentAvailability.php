<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class DepartmentAvailability
{
    public function __construct(private DepartmentContext $context, private WorkTime $clock) {}

    public function lockAssignments(): void
    {
        DB::table('staff_identities')->orderBy('id')->lockForUpdate()->pluck('id');
    }

    public function bookings(Time $start, Time $end): array
    {
        $rows = DB::table('people as local_profile')
            ->join('people as other_profile', 'other_profile.staff_identity_id', '=', 'local_profile.staff_identity_id')
            ->join('assignments', 'assignments.person_id', '=', 'other_profile.id')
            ->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
            ->where('local_profile.department_id', $this->context->id())
            ->where('shifts.department_id', '!=', $this->context->id())
            ->where('shifts.starts_at', '<', $end->utc())->where('shifts.ends_at', '>', $start->utc())
            ->select('local_profile.id as local_id', 'shifts.starts_at', 'shifts.ends_at', 'shifts.night', 'assignments.time_segments')
            ->get();
        $bookings = [];
        foreach ($rows as $row) {
            $work = collect($this->clock->intervals($row))->where('code', '!=', 'standby');
            $bookings[$row->local_id][] = (object) [
                'id' => null, 'external' => true, 'starts_at' => $row->starts_at, 'ends_at' => $row->ends_at,
                'night' => $row->night, 'work_start' => $work->min('start'), 'work_end' => $work->max('end'),
            ];
        }
        return $bookings;
    }

    public function overlaps(object $shift, array $personIds): bool
    {
        if ($personIds === []) {
            return false;
        }
        $bookings = $this->bookings(Time::parse($shift->starts_at, 'UTC'), Time::parse($shift->ends_at, 'UTC'));
        return array_intersect($personIds, array_keys($bookings)) !== [];
    }
}
