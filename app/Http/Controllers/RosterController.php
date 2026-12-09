<?php

namespace App\Http\Controllers;

use App\Services\RosterRules;
use App\Services\WorkTime;
use App\Services\Competencies;
use Carbon\CarbonImmutable as Time;
use App\Services\DepartmentContext;
use App\Services\DepartmentAvailability;
use App\Services\PairingRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RosterController
{
    public function __construct(private DepartmentContext $context, private DepartmentAvailability $availability, private PairingRules $pairings) {}

    public function index(Request $request, RosterRules $rules, WorkTime $clock)
    {
        $input = $request->validate(['date' => 'nullable|date_format:Y-m-d', 'view' => 'nullable|in:week,month']);
        $date = Time::parse($input['date'] ?? 'today', RosterRules::ZONE);
        $mode = $input['view'] ?? 'week';
        $start = $mode === 'week' ? $date->startOfWeek() : $date->startOfMonth();
        $end = $mode === 'week' ? $start->addWeek() : $start->addMonth();
        $previous = $mode === 'week' ? $start->subWeek() : $start->subMonth();
        $people = $this->context->people()->orderBy('name')->get()->keyBy('id');
        [$shifts, $assignments, $issues, $coverageMissing] = $rules->inspect($start, $end, $people);
        $hours = [];
        for ($month = $start->startOfMonth(); $month < $end; $month = $month->addMonth()) {
            $hours[$month->format('Y-m')] = $clock->summarize($month, $month->addMonth());
        }

        return view('roster', compact('date', 'start', 'end', 'previous', 'mode', 'people', 'shifts', 'assignments', 'issues', 'coverageMissing', 'hours'));
    }

    public function shift(Request $request)
    {
        $data = $request->validate([
            'label' => 'required|string|max:120', 'area' => 'required|string|max:120',
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
            'doctor_minimum' => 'required|integer|min:0|max:100',
            'nurse_minimum' => 'required|integer|min:0|max:100', 'skills' => 'nullable',
        ]);
        $this->convertTimes($data, 24);
        $data['night'] = $request->boolean('night');
        $data['supervisor_required'] = $request->boolean('supervisor_required');
        $data['required_skills'] = Competencies::encode($data['skills'] ?? null, 'skills', true);
        unset($data['skills']);
        $this->context->shifts()->insert($data + ['department_id' => $this->context->id()]);
        return back()->with('status', 'Műszak létrehozva.');
    }

    public function assign(Request $request, int $shift)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'people' => 'nullable|array|max:200', 'people.*' => ['integer', 'distinct', $this->context->ruleForPerson()],
        ]);

        DB::transaction(function () use ($data, $shift) {
            $this->availability->lockAssignments();
            $record = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            $updated = $this->context->shifts()->where('id', $shift)->where('version', $data['version'])->increment('version');
            if (! $updated) {
                throw ValidationException::withMessages(['version' => 'A műszak időközben változott. Ellenőrizd az aktuális kijelölést.']);
            }
            $existing = DB::table('assignments')->where('shift_id', $shift);
            $people = $data['people'] ?? [];
            $previous = (clone $existing)->pluck('person_id')->all();
            $additions = array_diff($people, $previous);
            if ($this->context->people()->whereIn('id', $additions)->where('active', false)->exists()) {
                throw ValidationException::withMessages(['people' => 'Inaktív munkatárs nem osztható be.']);
            }
            if ($this->availability->overlaps($record, $additions)) {
                throw ValidationException::withMessages(['people' => 'A munkatárs az adott időben másik osztályon foglalt.']);
            }
            if ($this->pairings->conflictsWithStored($record, $people)) {
                throw ValidationException::withMessages(['people' => 'A kiosztás osztályszintű párosítási tiltásba ütközik.']);
            }
            $existing->whereNotIn('person_id', $people)->delete();
            foreach ($additions as $person) {
                DB::table('assignments')->insert(['shift_id' => $shift, 'person_id' => $person]);
            }
        });

        return back()->with('status', 'Kiosztás mentve. A szabályjelzések frissültek.')->with('active_shift', $shift);
    }

    public function assignmentLock(Request $request, int $shift, int $person)
    {
        $data = $request->validate(['version' => 'required|integer|min:0', 'locked' => 'required|boolean']);
        DB::transaction(function () use ($data, $shift, $person) {
            $record = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            $assignment = DB::table('assignments')->where('shift_id', $shift)->where('person_id', $person);
            $current = $assignment->first();
            if ($current === null || (int) $record->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'A kiosztás időközben megváltozott. Ellenőrizd a friss adatokat.']);
            }
            $assignment->update(['is_locked' => (bool) $data['locked']]);
            $this->context->shifts()->where('id', $shift)->increment('version');
        });
        return back()->with('active_shift', $shift)
            ->with('status', $data['locked'] ? 'Kiosztás rögzítve az újratervezéshez.' : 'Kiosztás rögzítése feloldva.');
    }

    public function move(Request $request, int $shift)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'version' => 'required|integer|min:0',
            'view' => 'required|in:week,month',
        ]);
        $record = $this->context->shifts()->find($shift);
        abort_unless($record, 404);
        $start = Time::parse($record->starts_at, 'UTC')->setTimezone(RosterRules::ZONE);
        $end = Time::parse($record->ends_at, 'UTC')->setTimezone(RosterRules::ZONE);
        $target = Time::parse($data['date'], RosterRules::ZONE);
        $days = (int) $start->startOfDay()->diffInDays($end->startOfDay());
        $times = [
            'starts_at' => $target->toDateString().'T'.$start->format('H:i'),
            'ends_at' => $target->addDays($days)->toDateString().'T'.$end->format('H:i'),
        ];
        $this->convertTimes($times, 24);
        if ($end->timestamp - $start->timestamp !== $times['ends_at']->timestamp - $times['starts_at']->timestamp
            && DB::table('assignments')->where('shift_id', $shift)->whereNotNull('time_segments')->exists()) {
            throw ValidationException::withMessages(['date' => 'Az óraátállítás változtatná a műszak hosszát. A jogcímbontás miatt válassz azonos időtartamú napot.']);
        }
        $updated = DB::transaction(function () use ($shift, $times, $data) {
            $this->availability->lockAssignments();
            $current = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            if ((int) $current->version !== (int) $data['version']) {
                return 0;
            }
            $people = DB::table('assignments')->where('shift_id', $shift)->pluck('person_id')->all();
            $slot = (object) [
                'id' => $current->id, 'area' => $current->area,
                'starts_at' => $times['starts_at']->toDateTimeString(),
                'ends_at' => $times['ends_at']->toDateTimeString(),
            ];
            if ($this->availability->overlaps($slot, $people)) {
                throw ValidationException::withMessages(['date' => 'Az új időpontban egy munkatárs másik osztályon foglalt.']);
            }
            if ($this->pairings->conflictsWithStored($slot, $people)) {
                throw ValidationException::withMessages(['date' => 'Az áthelyezés osztályszintű párosítási tiltásba ütközik.']);
            }
            return $this->context->shifts()->where('id', $shift)->update($times + ['version' => $data['version'] + 1]);
        });
        if (! $updated) {
            throw ValidationException::withMessages(['version' => 'A műszak időközben változott. Ellenőrizd az aktuális időpontot.']);
        }

        return redirect()->route('roster', ['view' => $data['view'], 'date' => $target->toDateString()])
            ->with('status', 'A műszak átkerült erre a napra: '.$target->format('Y. m. d.'))
            ->with('active_shift', $shift);
    }

    public function people()
    {
        return view('people', [
            'people' => $this->context->people()->orderBy('name')->get()->keyBy('id'),
            'absences' => $this->context->personRows('absences')->orderByDesc('starts_at')->paginate(20),
        ]);
    }

    public function person(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'role' => 'required|in:doctor,resident,nurse,other',
            'skills' => 'nullable', 'minimum_hours' => 'nullable|integer|between:0,744',
            'maximum_hours' => 'nullable|integer|between:0,744',
        ]);
        if (isset($data['minimum_hours'], $data['maximum_hours']) && $data['minimum_hours'] > $data['maximum_hours']) {
            throw ValidationException::withMessages(['maximum_hours' => 'A maximum legalább a minimum legyen.']);
        }
        $data['supervisor'] = $data['role'] === 'doctor' && $request->boolean('supervisor');
        $data['skills'] = Competencies::encode($data['skills'] ?? null, 'skills');
        DB::transaction(function () use ($data) {
            $identity = DB::table('staff_identities')->insertGetId(['id' => null]);
            $this->context->people()->insert($data + ['department_id' => $this->context->id(), 'staff_identity_id' => $identity]);
        });
        return back()->with('status', 'Munkatárs hozzáadva.');
    }

    public function personSkills(Request $request, int $person)
    {
        $data = $request->validate([
            'skills' => 'nullable', 'role' => 'sometimes|required|in:doctor,resident,nurse,other',
            'supervisor' => 'sometimes|required|boolean', 'minimum_hours' => 'sometimes|nullable|integer|between:0,744',
            'maximum_hours' => 'sometimes|nullable|integer|between:0,744',
        ]);
        $query = $this->context->people()->where('id', $person);
        $profile = $query->first() ?? abort(404);
        $minimum = array_key_exists('minimum_hours', $data) ? $data['minimum_hours'] : $profile->minimum_hours;
        $maximum = array_key_exists('maximum_hours', $data) ? $data['maximum_hours'] : $profile->maximum_hours;
        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            throw ValidationException::withMessages(['maximum_hours' => 'A maximum legalább a minimum legyen.']);
        }
        $role = $data['role'] ?? $profile->role;
        $query->update([
            'skills' => Competencies::encode($data['skills'] ?? null, 'skills'),
            'role' => $role,
            'supervisor' => $role === 'doctor' && ($data['supervisor'] ?? $profile->supervisor),
            'minimum_hours' => $minimum,
            'maximum_hours' => $maximum,
        ]);
        return back()->with('status', 'Osztályprofil mentve.');
    }

    public function shiftSkills(Request $request, int $shift)
    {
        $data = $request->validate(['skills' => 'nullable', 'version' => 'required|integer|min:0']);
        $updated = $this->context->shifts()->where('id', $shift)->where('version', $data['version'])->update([
            'required_skills' => Competencies::encode($data['skills'] ?? null, 'skills', true),
            'version' => $data['version'] + 1,
        ]);
        if (! $updated) {
            throw ValidationException::withMessages(['version' => 'A műszak időközben változott. Ellenőrizd a friss követelményeket.']);
        }
        return back()->with('active_shift', $shift)->with('status', 'Kompetenciaminimumok mentve.');
    }

    public function absence(Request $request)
    {
        $data = $request->validate([
            'person_id' => ['required', 'integer', $this->context->ruleForPerson()],
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
            'credit_code' => ['nullable', Rule::in(array_keys(WorkTime::ABSENCE_CODES))],
            'credit_minutes' => 'nullable|integer|between:0,1440',
        ]);
        $this->convertTimes($data, 24 * 366);
        $data['credit_minutes'] = (int) ($data['credit_minutes'] ?? 0);
        $day = $data['starts_at']->setTimezone(RosterRules::ZONE)->startOfDay();
        if ($data['credit_minutes'] > 0 && (empty($data['credit_code']) || $data['ends_at'] > $day->addDay()
            || $data['credit_minutes'] * 60 > $data['ends_at']->timestamp - $data['starts_at']->timestamp)) {
            throw ValidationException::withMessages(['credit_minutes' => 'Beszámításhoz adj meg jogcímet és egyetlen napra, a távollét hosszán belüli percértéket.']);
        }
        DB::transaction(function () use ($data, $day) {
            $this->context->people()->lockForUpdate()->find($data['person_id']) ?? abort(404);
            $absences = $this->context->personRows('absences')->where('person_id', $data['person_id']);
            if ((clone $absences)->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'Erre az időszakra már van távollét.']);
            }
            if ($data['credit_minutes'] > 0 && $absences->where('credit_minutes', '>', 0)
                ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())->exists()) {
                throw ValidationException::withMessages(['credit_minutes' => 'Ehhez a naphoz már tartozik beszámított távollét.']);
            }
            $this->context->personRows('absences')->insert($data);
        });
        return back()->with('status', 'Jóváhagyott távollét rögzítve.');
    }

    private function convertTimes(array &$data, int $maximumHours): void
    {
        foreach (['starts_at', 'ends_at'] as $field) {
            $local = Time::parse($data[$field], RosterRules::ZONE);
            $ambiguous = collect([$local->addRealHour(), $local->subRealHour()])
                ->contains(fn ($other) => $other->format('Y-m-d\TH:i') === $data[$field]);
            if ($local->format('Y-m-d\TH:i') !== $data[$field] || $ambiguous) {
                throw ValidationException::withMessages([$field => 'Az óraátállítás miatt válassz egyértelmű helyi időpontot.']);
            }
            $data[$field] = $local->utc();
        }
        if ($data['ends_at'] <= $data['starts_at'] || $data['ends_at'] > $data['starts_at']->addHours($maximumHours)) {
            throw ValidationException::withMessages(['ends_at' => 'Az időszak meghaladja a rögzíthető időtartamot.']);
        }
    }

}
