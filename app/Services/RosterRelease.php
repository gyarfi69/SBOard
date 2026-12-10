<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RosterRelease
{
    public function __construct(
        private DepartmentContext $context,
        private DepartmentAvailability $availability,
        private RosterRules $rules,
        private ShiftRequests $requests,
        private WorkTime $clock,
    ) {}

    public function rows(Time $month): Builder
    {
        return DB::table('roster_revisions')->where('department_id', $this->context->id())->where('month', $month->toDateString());
    }

    public function snapshot(Time $month): array
    {
        $end = $month->addMonth();
        $people = $this->context->people()->orderBy('id')->get()->keyBy('id');
        [$shifts, $assignments, $issues, , , , $coverage] = $this->rules->inspect($month, $end, $people);
        $effects = $this->requests->forTargets($shifts, $this->requests->planningRows($month->subDay(), $end, null));
        $items = [];
        $blocks = [];
        $hasMonthShifts = false;
        foreach ($shifts as $id => $shift) {
            $day = ShiftRequests::day($shift);
            $hasMonthShifts = $hasMonthShifts || $day >= $month->toDateString();
            $members = [];
            $label = $day.' · '.$shift->label;
            foreach (array_diff($issues[$id] ?? [], $coverage[$id] ?? []) as $message) {
                $blocks[] = $label.' · '.$message;
            }
            foreach (($assignments[$id] ?? collect())->sortBy('person_id') as $row) {
                $person = $people[$row->person_id];
                if ($effects[$id][$person->id]['blocked'] ?? false) {
                    $blocks[] = $label.' · '.$person->name.' jóváhagyott elérhetetlenséggel ütközik.';
                }
                $assignment = (object) ((array) $row + (array) $shift);
                [$from, $until] = $this->clock->window($assignment);
                $members[] = ['id' => $person->id, 'name' => $person->name, 'role' => $person->role,
                    'from' => $from->toDateTimeString(), 'until' => $until->toDateTimeString(),
                    'position' => $row->position_label, 'time_segments' => $row->time_segments];
            }
            $gaps = array_values($coverage[$id] ?? []);
            sort($gaps, SORT_STRING);
            $items[] = ['id' => $id, 'version' => $shift->version, 'label' => $shift->label, 'area' => $shift->area,
                'starts' => $shift->starts_at, 'ends' => $shift->ends_at, 'requirements' => [
                    $shift->doctor_minimum, $shift->nurse_minimum, $shift->supervisor_required, $shift->required_skills, $shift->required_positions,
                ], 'members' => $members, 'gaps' => $gaps];
        }
        $totals = $this->clock->summarize($month, $end);
        foreach ($people as $person) {
            if ($person->maximum_hours !== null && ($totals[$person->id]['work'] ?? 0) > $person->maximum_hours * 60) {
                $blocks[] = $person->name.' túllépi a havi órakorlátját.';
            }
        }
        $blocks = array_values(array_unique($blocks));
        sort($blocks, SORT_STRING);
        return ['shifts' => $items, 'blocks' => $blocks, 'has_month_shifts' => $hasMonthShifts];
    }

    public function signature(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    public function prepare(Time $month, int $actor): int
    {
        return $this->locked(function () use ($month, $actor) {
            $snapshot = $this->snapshot($month);
            if (! $snapshot['has_month_shifts']) $this->reject('A kiválasztott hónapban nem kezdődik jóváhagyható műszak.');
            $signature = $this->signature($snapshot);
            $latest = $this->rows($month)->latest('id')->first();
            if ($latest?->signature === $signature && $latest->published_at === null) return $latest->id;
            if ($latest?->signature === $signature) $this->reject('Ez a munkapéldány már közzé van téve.');
            return DB::table('roster_revisions')->insertGetId([
                'department_id' => $this->context->id(), 'month' => $month->toDateString(),
                'signature' => $signature, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'prepared_by' => $actor, 'prepared_at' => now(),
            ]);
        });
    }

    public function approve(Time $month, int $id, int $actor, string $group): void
    {
        $this->locked(function () use ($month, $id, $actor, $group) {
            $draft = $this->checkedDraft($month, $id);
            if ($draft->{$group.'_at'} === null) {
                $this->rows($month)->where('id', $id)->update([$group.'_by' => $actor, $group.'_at' => now()]);
            }
        });
    }

    public function saveTrial(Time $month, int $actor, array $snapshot): int
    {
        return $this->locked(function () use ($month, $actor, $snapshot) {
            $latest = $this->rows($month)->latest('id')->first();
            if ($latest !== null && $latest->published_at === null && ! isset(json_decode($latest->snapshot, true)['trial'])) {
                $this->reject('A hónaphoz már van egy jóváhagyásra váró munkapéldány.');
            }
            $signature = $this->signature($snapshot);
            if ($latest?->signature === $signature) return $latest->id;
            return DB::table('roster_revisions')->insertGetId([
                'department_id' => $this->context->id(), 'month' => $month->toDateString(),
                'signature' => $signature, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'prepared_by' => $actor, 'prepared_at' => now(),
            ]);
        });
    }

    public function publish(Time $month, int $id, int $actor, bool $acknowledgeGaps): int
    {
        return $this->locked(function () use ($month, $id, $actor, $acknowledgeGaps) {
            $draft = $this->checkedDraft($month, $id);
            if ($draft->medical_at === null || $draft->nursing_at === null) $this->reject('Mindkét szakmai jóváhagyás szükséges.');
            $snapshot = json_decode($draft->snapshot, true, flags: JSON_THROW_ON_ERROR);
            if ($snapshot['blocks'] !== []) $this->reject('A közzététel előtt rendezd a beosztási ütközéseket.');
            if (! $acknowledgeGaps && collect($snapshot['shifts'])->contains(fn ($shift) => $shift['gaps'] !== [])) {
                $this->reject('A közzétételhez erősítsd meg a fennmaradó fedezeti hiányok ellenőrzését.');
            }
            $version = (int) $this->rows($month)->max('version') + 1;
            $this->rows($month)->where('id', $id)->update(['version' => $version, 'published_by' => $actor, 'published_at' => now()]);
            return $version;
        });
    }

    private function checkedDraft(Time $month, int $id): object
    {
        $draft = $this->rows($month)->latest('id')->lockForUpdate()->first();
        if ($draft !== null && isset(json_decode($draft->snapshot, true)['trial'])) {
            $this->reject('Az Excel-próbaterv megtekintésre készült. A jóváhagyáshoz a havi munkapéldányból indíts jóváhagyást.');
        }
        if ($draft === null || (int) $draft->id !== $id || $draft->published_at !== null
            || ! hash_equals($draft->signature, $this->signature($this->snapshot($month)))) {
            $this->reject('A havi munkapéldány megváltozott. Ellenőrizd a beosztást, és indíts új jóváhagyást.');
        }
        return $draft;
    }

    private function locked(callable $action): mixed
    {
        return DB::transaction(function () use ($action) {
            $this->availability->lockAssignments();
            DB::table('departments')->where('id', $this->context->id())->lockForUpdate()->first();
            $this->context->people()->orderBy('id')->lockForUpdate()->pluck('id');
            $this->context->shifts()->orderBy('id')->lockForUpdate()->pluck('id');
            return $action();
        }, 3);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['release' => $message]);
    }
}
