<?php

namespace App\Http\Controllers;

use App\Services\RosterRules;
use App\Services\WorkTime;
use App\Services\Competencies;
use App\Services\DepartmentAvailability;
use App\Services\ShiftPositions;
use Carbon\CarbonImmutable as Time;
use App\Services\DepartmentContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkTimeController
{
    public function __construct(private DepartmentContext $context) {}

    public function index(Request $request, WorkTime $clock)
    {
        $input = $request->validate([
            'person' => ['nullable', 'integer', $this->context->ruleForPerson()],
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        $date = Time::parse($input['date'] ?? 'today', RosterRules::ZONE);
        $start = $date->startOfMonth();
        $end = $start->addMonth();
        $people = $this->context->people()->orderBy('name')->get()->keyBy('id');
        $person = $input['person'] ?? null;
        $periods = $this->context->personRows('work_periods')->when($person, fn ($query) => $query->where('person_id', $person))
            ->where('starts_on', '<', $end->toDateString())->where('ends_on', '>=', $start->toDateString())
            ->orderBy('starts_on')->orderBy('person_id')->get();
        $month = $clock->summarize($start, $end, $person ? [(int) $person] : []);
        $periodTotals = $periods->mapWithKeys(function ($period) use ($clock) {
            $from = Time::parse($period->starts_on, RosterRules::ZONE);
            $to = Time::parse($period->ends_on, RosterRules::ZONE)->addDay();
            return [$period->id => $clock->summarize($from, $to, [$period->person_id])[$period->person_id] ?? []];
        });

        return view('work-time', compact('date', 'start', 'people', 'person', 'periods', 'month', 'periodTotals'));
    }

    public function period(Request $request, ?int $period = null)
    {
        $data = $request->validate([
            'person_id' => ['required', 'integer', $this->context->ruleForPerson()],
            'starts_on' => 'required|date_format:Y-m-d',
            'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
            'target_hours' => 'required|integer|between:0,17568',
            'target_minutes' => 'required|integer|between:0,59',
        ]);
        $start = Time::parse($data['starts_on'], RosterRules::ZONE);
        $end = Time::parse($data['ends_on'], RosterRules::ZONE);
        if ($end >= $start->addYears(2)) {
            throw ValidationException::withMessages(['ends_on' => 'A rögzíthető időszak legfeljebb két év.']);
        }

        DB::transaction(function () use ($data, $period) {
            $this->context->people()->lockForUpdate()->find($data['person_id']) ?? abort(404);
            $existing = $this->context->personRows('work_periods')->where('person_id', $data['person_id']);
            if ($period !== null && ! (clone $existing)->where('id', $period)->exists()) {
                abort(404);
            }
            if ($existing->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])
                ->when($period !== null, fn ($query) => $query->where('id', '!=', $period))->exists()) {
                throw ValidationException::withMessages(['starts_on' => 'A munkatárs munkaidőkeretei nem fedhetik egymást.']);
            }
            $record = [
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'target_minutes' => $data['target_hours'] * 60 + $data['target_minutes'],
            ];
            if ($period === null) {
                $this->context->personRows('work_periods')->insert($record + ['person_id' => $data['person_id']]);
            } else {
                $this->context->personRows('work_periods')->where('id', $period)->update($record);
            }
        });

        return redirect()->route('work-time', ['date' => $data['starts_on'], 'person' => $data['person_id']])
            ->with('status', 'Munkaidőkeret mentve.');
    }

    public function presence(Request $request, int $shift, int $person, WorkTime $clock, DepartmentAvailability $availability)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'presence_from' => 'required|date_format:Y-m-d\TH:i',
            'presence_until' => 'required|date_format:Y-m-d\TH:i',
            'position_label' => 'nullable|string|max:80',
        ]);
        DB::transaction(function () use ($shift, $person, $data, $clock, $availability) {
            $availability->lockAssignments();
            $profile = $this->context->people()->lockForUpdate()->find($person) ?? abort(404);
            abort_unless($this->context->canAssign($profile->role), 403);
            $record = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            $assignment = DB::table('assignments')->where('shift_id', $shift)->where('person_id', $person);
            $current = $assignment->first();
            if ($current === null || (int) $record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['presence_from' => 'A kiosztás időközben változott. Ellenőrizd a friss adatokat.']);
            }

            $shiftStart = Time::parse($record->starts_at, 'UTC');
            $shiftEnd = Time::parse($record->ends_at, 'UTC');
            $from = $this->presenceTime($data['presence_from']);
            $until = $this->presenceTime($data['presence_until']);
            if ($from < $shiftStart || $until > $shiftEnd || $from >= $until) {
                throw ValidationException::withMessages(['presence_until' => 'A jelenlét kezdete és vége legyen a műszakon belül, időrendben.']);
            }
            $position = $data['position_label'] ?? null;
            if ($position !== null) {
                $requirements = collect(ShiftPositions::read($record->required_positions))->keyBy('label');
                if (! $requirements->has($position) || ! ShiftPositions::eligible($requirements[$position], $profile, Competencies::levels($profile->skills))) {
                    throw ValidationException::withMessages(['position_label' => 'A munkatárs nem felel meg a kiválasztott hely követelményeinek.']);
                }
            }

            $bounds = (object) ['starts_at' => $from->utc()->toDateTimeString(), 'ends_at' => $until->utc()->toDateTimeString()];
            if ($availability->overlaps($bounds, [$person])) {
                throw ValidationException::withMessages(['presence_from' => 'A munkatárs a megadott időben másik osztályon foglalt.']);
            }

            [$oldFrom, $oldUntil] = $clock->window((object) ((array) $current + (array) $record));
            $duration = intdiv($until->timestamp - $from->timestamp, 60);
            $oldDuration = intdiv($oldUntil->timestamp - $oldFrom->timestamp, 60);
            $segments = $current->time_segments;
            if ($segments !== null && $duration !== $oldDuration) {
                $rows = $clock->segments($current, $oldDuration);
                if (count($rows) !== 1) {
                    throw ValidationException::withMessages(['presence_until' => 'A jelenlét hosszának módosítása előtt állíts be egy jogcímszakaszt a kiosztásnál.']);
                }
                $rows[0]['minutes'] = $duration;
                $segments = json_encode($rows, JSON_THROW_ON_ERROR);
            }

            $fullShift = $from->equalTo($shiftStart) && $until->equalTo($shiftEnd);
            $assignment->update([
                'presence_from' => $fullShift ? null : intdiv($from->timestamp - $shiftStart->timestamp, 60),
                'presence_until' => $fullShift ? null : intdiv($until->timestamp - $shiftStart->timestamp, 60),
                'position_label' => $position,
                'time_segments' => $segments,
            ]);
            $this->context->shifts()->where('id', $shift)->increment('version');
        });

        return back()->with('active_shift', $shift)->with('status', 'Műszakhely és jelenlét mentve.');
    }

    private function presenceTime(string $input): Time
    {
        $time = Time::parse($input, RosterRules::ZONE);
        $format = 'Y-m-d\TH:i';
        if ($time->format($format) !== $input || $time->addRealHour()->format($format) === $input
            || $time->subRealHour()->format($format) === $input) {
            throw ValidationException::withMessages(['presence_from' => 'Óraátállítás miatt az időpont nem egyértelmű. Válassz másik időpontot.']);
        }

        return $time;
    }

    public function segments(Request $request, int $shift, int $person, WorkTime $clock)
    {
        $profile = $this->context->people()->find($person) ?? abort(404);
        abort_unless($this->context->canAssign($profile->role), 403);
        $segments = $request->validate([
            'version' => 'required|integer|min:0',
            'segments' => 'required|array|min:1|max:24',
            'segments.*' => 'array:code,minutes',
            'segments.*.code' => ['required', Rule::in(array_keys(WorkTime::CODES))],
            'segments.*.minutes' => 'required|integer|between:1,1440',
        ]);

        DB::transaction(function () use ($shift, $person, $segments, $clock) {
            $record = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            $assignment = DB::table('assignments')->where('shift_id', $shift)->where('person_id', $person);
            $current = $assignment->first();
            if ((int) $record->version !== (int) $segments['version'] || $current === null) {
                throw ValidationException::withMessages(['segments' => 'A kiosztás időközben változott. Ellenőrizd a friss adatokat.']);
            }
            [$from, $until] = $clock->window((object) ((array) $current + (array) $record));
            $duration = intdiv($until->timestamp - $from->timestamp, 60);
            $rows = array_map(fn ($segment) => ['code' => $segment['code'], 'minutes' => (int) $segment['minutes']],
                array_values($segments['segments']));
            if (array_sum(array_column($rows, 'minutes')) !== $duration) {
                throw ValidationException::withMessages(['segments' => 'A szakaszok összege legyen pontosan '.$duration.' perc.']);
            }
            $assignment->update(['time_segments' => json_encode($rows, JSON_THROW_ON_ERROR)]);
            $this->context->shifts()->where('id', $shift)->increment('version');
        });

        return back()->with('active_shift', $shift)->with('status', 'Jogcímbontás mentve.');
    }
}
