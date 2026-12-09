<?php

namespace App\Http\Controllers;

use App\Services\RosterRules;
use App\Services\WorkTime;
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

    public function segments(Request $request, int $shift, int $person)
    {
        $segments = $request->validate([
            'version' => 'required|integer|min:0',
            'segments' => 'required|array|min:1|max:24',
            'segments.*' => 'array:code,minutes',
            'segments.*.code' => ['required', Rule::in(array_keys(WorkTime::CODES))],
            'segments.*.minutes' => 'required|integer|between:1,1440',
        ]);

        DB::transaction(function () use ($shift, $person, $segments) {
            $record = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            $assignment = DB::table('assignments')->where('shift_id', $shift)->where('person_id', $person);
            if ((int) $record->version !== (int) $segments['version'] || ! $assignment->exists()) {
                throw ValidationException::withMessages(['segments' => 'A kiosztás időközben változott. Ellenőrizd a friss adatokat.']);
            }
            $duration = intdiv(Time::parse($record->ends_at, 'UTC')->timestamp - Time::parse($record->starts_at, 'UTC')->timestamp, 60);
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
