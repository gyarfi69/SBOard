<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PairingRules
{
    public function __construct(private DepartmentContext $context) {}

    public function active(Time $start, Time $end): array
    {
        $rows = DB::table('pairing_rules')->where('department_id', $this->context->id())->where('active', true)
            ->where('starts_on', '<=', $end->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $start->toDateString()))
            ->get(['first_person_id', 'second_person_id', 'kind', 'starts_on', 'ends_on']);
        $rules = [];
        foreach ($rows as $row) {
            $row->start = Time::parse($row->starts_on, RosterRules::ZONE)->utc()->toDateTimeString();
            $row->end = $row->ends_on === null ? null : Time::parse($row->ends_on, RosterRules::ZONE)->addDay()->utc()->toDateTimeString();
            $rules[$row->first_person_id][$row->second_person_id][] = $row;
        }
        return $rules;
    }

    public function blocked(int $person, object $shift, array $team, array $bookings, array $rules): bool
    {
        foreach ($team as $other) {
            if ($person !== (int) $other && $this->matches($person, $other, 'ban', $shift->starts_at, $shift->ends_at, $rules)) {
                return true;
            }
        }
        foreach ($bookings as $other => $slots) {
            if ($person === (int) $other || (! isset($rules[$person][$other]) && ! isset($rules[$other][$person]))) {
                continue;
            }
            foreach ($slots as $slot) {
                if (($slot->external ?? false) || $slot->id === $shift->id
                    || mb_strtolower($slot->area) !== mb_strtolower($shift->area)) {
                    continue;
                }
                $from = max($shift->starts_at, $slot->starts_at);
                $until = min($shift->ends_at, $slot->ends_at);
                if ($from < $until && $this->matches($person, $other, 'ban', $from, $until, $rules)) {
                    return true;
                }
            }
        }
        return false;
    }

    public function preferredWith(int $person, object $shift, Collection $team, array $rules): int
    {
        return $team->filter(fn ($other) => $this->matches($person, $other->id, 'prefer', $shift->starts_at, $shift->ends_at, $rules))->count();
    }

    public function storedBookings(Time $start, Time $end): array
    {
        return DB::table('assignments')->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
            ->where('shifts.department_id', $this->context->id())
            ->where('shifts.starts_at', '<', $end->utc())->where('shifts.ends_at', '>', $start->utc())
            ->get(['person_id', 'shifts.id', 'shifts.area', 'shifts.starts_at', 'shifts.ends_at'])
            ->groupBy('person_id')->map(fn ($rows) => $rows->all())->all();
    }

    public function conflictsWithStored(object $shift, array $people): bool
    {
        $start = Time::parse($shift->starts_at, 'UTC');
        $end = Time::parse($shift->ends_at, 'UTC');
        $rules = $this->active($start->setTimezone(RosterRules::ZONE), $end->setTimezone(RosterRules::ZONE));
        if ($rules === []) {
            return false;
        }
        $bookings = $this->storedBookings($start, $end);
        foreach ($people as $person) {
            if ($this->blocked($person, $shift, $people, $bookings, $rules)) {
                return true;
            }
        }
        return false;
    }

    private function matches(int $first, int $second, string $kind, string $from, string $until, array $rules): bool
    {
        foreach ($rules[min($first, $second)][max($first, $second)] ?? [] as $rule) {
            if ($rule->kind === $kind && $rule->start < $until && ($rule->end === null || $rule->end > $from)) {
                return true;
            }
        }
        return false;
    }
}
