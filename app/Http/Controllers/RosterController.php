<?php

namespace App\Http\Controllers;

use App\Services\RosterRules;
use App\Services\WorkTime;
use App\Services\Competencies;
use App\Services\ShiftPositions;
use App\Services\StaffImportCode;
use App\Services\StaffTablePage;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $input = $request->validate([
            'date' => 'nullable|date_format:Y-m-d', 'view' => 'nullable|in:week,month',
            'section' => 'nullable|in:medical,nursing,absence,calendar,hours',
        ]);
        $date = Time::parse($input['date'] ?? 'today', RosterRules::ZONE);
        $mode = $input['view'] ?? 'week';
        $start = $mode === 'week' ? $date->startOfWeek() : $date->startOfMonth();
        $end = $mode === 'week' ? $start->addWeek() : $start->addMonth();
        $previous = $mode === 'week' ? $start->subWeek() : $start->subMonth();
        $people = $this->context->people()->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $sections = ['medical' => 'Orvosi beosztás', 'nursing' => 'Ápolói beosztás'];
        if ($people->contains(fn ($person) => $this->context->canAssign($person->role))) {
            $sections['absence'] = 'Napi beosztási tiltás rögzítése';
        }
        $sections['calendar'] = 'Műszakok';
        if ($this->context->canPlan()) $sections['hours'] = 'Havi órák';
        $section = $input['section'] ?? 'calendar';
        abort_unless(isset($sections[$section]), 403);

        [$shifts, $assignments, $issues, $coverageMissing, $positions] = in_array($section, ['medical', 'nursing', 'calendar'], true)
            ? $rules->inspect($start, $end, $people) : [collect(), collect(), [], [], []];
        $hours = [];
        $hoursPages = [];
        $hoursTerm = '';
        if ($section === 'hours') {
            $hoursTerm = StaffTablePage::term($request, 'hours');
            $filters = StaffTablePage::filters($request, 'hours', ['name', 'role', 'planned', 'status']);
            $staff = StaffTablePage::matching($people, $hoursTerm, nameOnly: true);
            $query = ['view' => $mode, 'date' => $date->toDateString(), 'section' => $section] + $filters
                + ($hoursTerm === '' ? [] : ['hours_q' => $hoursTerm]);
            for ($month = $start->startOfMonth(); $month < $end; $month = $month->addMonth()) {
                $key = $month->format('Y-m');
                $hours[$key] = $clock->summarize($month, $month->addMonth());
                $minutes = fn ($person) => $hours[$key][$person->id]['work'] ?? 0;
                $ordered = StaffTablePage::ordered($staff, 'hours', $filters, [
                    'planned' => $minutes,
                    'status' => fn ($person) => WorkTime::monthlyTargetStatus($person, $minutes($person))[2],
                ]);
                $hoursPages[$key] = StaffTablePage::for($request, $ordered, 'hours', 'hours-title', $query);
            }
        }

        return view('roster', compact('date', 'start', 'end', 'previous', 'mode', 'section', 'sections',
            'people', 'shifts', 'assignments', 'issues', 'coverageMissing', 'hours', 'positions', 'hoursPages', 'hoursTerm'));
    }

    public function shift(Request $request)
    {
        $data = $request->validate([
            'label' => 'required|string|max:120', 'area' => 'required|string|max:120',
            'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
            'doctor_minimum' => 'required|integer|min:0|max:100',
            'nurse_minimum' => 'required|integer|min:0|max:100', 'skills' => 'nullable',
            'positions' => 'sometimes|array',
        ]);
        $this->convertTimes($data, 24);
        $data['night'] = $request->boolean('night');
        $data['supervisor_required'] = $request->boolean('supervisor_required');
        $data['required_skills'] = Competencies::encode($data['skills'] ?? null, 'skills', true);
        $data['required_positions'] = ShiftPositions::encode($data['positions'] ?? []);
        unset($data['skills'], $data['positions']);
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
            if ($this->context->rosterGroup() !== null) {
                $editable = $this->context->people()->whereIn('role', DepartmentContext::ROSTER_GROUPS[$this->context->rosterGroup()])
                    ->pluck('id')->all();
                abort_if(array_diff($people, $editable) !== [], 403);
                $people = array_merge($people, array_diff($previous, $editable));
            }
            $additions = array_diff($people, $previous);
            if ($this->context->personRows('absences')->whereIn('person_id', $additions)->whereNotNull('shift_scope')
                ->where('starts_at', '<=', $record->starts_at)->where('ends_at', '>', $record->starts_at)
                ->get()->contains(fn ($absence) => RosterRules::blocksShift($absence, $record))) {
                throw ValidationException::withMessages(['people' => 'A munkatárs erre a műszakra nem osztható be.']);
            }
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
        $profile = $this->context->people()->find($person) ?? abort(404);
        abort_unless($this->context->canAssign($profile->role), 403);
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
            && DB::table('assignments')->where('shift_id', $shift)->where(fn ($query) => $query->whereNotNull('time_segments')->orWhereNotNull('presence_from'))->exists()) {
            throw ValidationException::withMessages(['date' => 'Az óraátállítás változtatná a műszak hosszát. A jogcímbontás vagy az egyedi jelenlét miatt válassz azonos időtartamú napot.']);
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

    public function people(Request $request)
    {
        $people = $this->context->people()->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $absences = $this->context->personRows('absences')->orderByDesc('starts_at')->paginate(20)->withQueryString();
        $staffTerm = StaffTablePage::term($request, 'staff');
        $filters = StaffTablePage::filters($request, 'staff', ['name', 'role']);
        $query = $request->only('page') + $filters + ($staffTerm === '' ? [] : ['staff_q' => $staffTerm]);
        $staffPage = StaffTablePage::for($request,
            StaffTablePage::ordered(StaffTablePage::matching($people, $staffTerm), 'staff', $filters), 'staff', 'staff-table-title', $query);

        return view('people', compact('people', 'absences', 'staffPage', 'staffTerm'));
    }

    public function editPerson(Request $request, int $person)
    {
        $profile = $this->context->people()->find($person) ?? abort(404);
        $returnContext = $this->personReturnContext($request);
        $backToAdmin = isset($returnContext['from_admin']);
        $fields = array_diff_key($returnContext, ['from_admin' => true]);
        if ($backToAdmin) {
            $id = $this->context->id();
            $query = [];
            foreach ($fields as $key => $value) $query['dept_'.$key.'_'.$id] = $value;
            $query = [];
            foreach ($fields as $key => $value) $query['dept_staff_'.$id.substr($key, 5)] = $value;
            $backUrl = route('departments.admin', $query + ['dept_staff_'.$id.'_page' => 1]).'#osztaly-munkatarsak-'.$id;
        } else {
            $backUrl = route('people', $fields).'#staff-table-title';
        }
        return view('person-edit', compact('profile', 'returnContext', 'backUrl', 'backToAdmin'));
    }

    public function person(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'role' => 'required|in:doctor,resident,nurse,other',
            'skills' => 'nullable', 'minimum_hours' => 'nullable|integer|between:0,744',
            'maximum_hours' => 'nullable|integer|between:0,744',
            'import_code' => ['nullable', 'regex:/^'.StaffImportCode::PATTERN.'$/uD'],
        ], ['import_code.regex' => 'A kód betűvel kezdődjön, és legfeljebb 40 betűt vagy számot tartalmazhat.']);
        if (isset($data['minimum_hours'], $data['maximum_hours']) && $data['minimum_hours'] > $data['maximum_hours']) {
            throw ValidationException::withMessages(['maximum_hours' => 'A maximum legalább a minimum legyen.']);
        }
        $data['supervisor'] = $data['role'] === 'doctor' && $request->boolean('supervisor');
        $data['skills'] = Competencies::encode($data['skills'] ?? null, 'skills');
        try {
            DB::transaction(function () use ($data) {
                $identity = DB::table('staff_identities')->insertGetId(['id' => null]);
                $this->context->people()->insert($data + StaffImportCode::fields($data)
                    + ['department_id' => $this->context->id(), 'staff_identity_id' => $identity]);
            });
        } catch (UniqueConstraintViolationException $failure) {
            $this->rejectDuplicateCode($data, $failure);
        }
        return back()->with('status', 'Munkatárs hozzáadva.');
    }

    public function personSkills(Request $request, int $person)
    {
        $returnContext = $this->personReturnContext($request);
        $data = $request->validate([
            'skills' => 'nullable', 'role' => 'sometimes|required|in:doctor,resident,nurse,other',
            'supervisor' => 'sometimes|required|boolean', 'minimum_hours' => 'sometimes|nullable|integer|between:0,744',
            'maximum_hours' => 'sometimes|nullable|integer|between:0,744',
            'name' => 'sometimes|required|string|max:120',
            'active' => $request->user()->is_superadmin ? 'sometimes|required|boolean' : 'prohibited',
            'import_code' => ['sometimes', 'nullable', 'regex:/^'.StaffImportCode::PATTERN.'$/uD'],
        ], ['import_code.regex' => 'A kód betűvel kezdődjön, és legfeljebb 40 betűt vagy számot tartalmazhat.']);
        $query = $this->context->people()->where('id', $person);
        $profile = $query->first() ?? abort(404);
        $minimum = array_key_exists('minimum_hours', $data) ? $data['minimum_hours'] : $profile->minimum_hours;
        $maximum = array_key_exists('maximum_hours', $data) ? $data['maximum_hours'] : $profile->maximum_hours;
        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            throw ValidationException::withMessages(['maximum_hours' => 'A maximum legalább a minimum legyen.']);
        }
        $role = $data['role'] ?? $profile->role;
        try {
            $query->update([
                'skills' => Competencies::encode($data['skills'] ?? null, 'skills'),
                'role' => $role,
                'supervisor' => $role === 'doctor' && ($data['supervisor'] ?? $profile->supervisor),
                'minimum_hours' => $minimum,
                'maximum_hours' => $maximum,
            ] + array_intersect_key($data, array_flip(['name', 'active'])) + StaffImportCode::fields($data));
        } catch (UniqueConstraintViolationException $failure) {
            $this->rejectDuplicateCode($data, $failure);
        }

        return redirect()->route('people.edit', ['person' => $person] + $returnContext)->with('status', 'Osztályprofil mentve.');
    }

    private function personReturnContext(Request $request): array
    {
        return StaffTablePage::filters($request, 'staff', ['name', 'role']) + array_filter($request->validate([
            'from_admin' => $request->user()->is_superadmin ? 'nullable|in:1' : 'prohibited',
            'staff_q' => 'nullable|string|max:120',
            'staff_size' => 'nullable|in:25,all',
            'staff_page' => 'nullable|integer|min:1',
        ]));
    }

    private function rejectDuplicateCode(array $data, UniqueConstraintViolationException $failure): never
    {
        if (isset($data['import_code']) && $this->context->people()
            ->where('import_code_key', StaffImportCode::lookupKey($data['import_code']))->exists()) {
            throw ValidationException::withMessages(['import_code' => 'Ez az Excel-kód már egy másik munkatárshoz tartozik az osztályon.']);
        }

        throw $failure;
    }

    public function shiftSkills(Request $request, int $shift)
    {
        $data = $request->validate([
            'skills' => 'nullable', 'version' => 'required|integer|min:0',
            'positions' => 'sometimes|array', 'edit_positions' => 'sometimes|accepted',
        ]);
        $positions = isset($data['edit_positions']) || isset($data['positions'])
            ? ['required_positions' => ShiftPositions::encode($data['positions'] ?? [])] : [];
        $updated = DB::transaction(function () use ($data, $shift, $positions) {
            $current = $this->context->shifts()->lockForUpdate()->find($shift) ?? abort(404);
            if ((int) $current->version !== (int) $data['version']) {
                return 0;
            }
            if ($positions !== []) {
                $labels = array_column(ShiftPositions::read($positions['required_positions']), 'label');
                if (DB::table('assignments')->where('shift_id', $shift)->whereNotNull('position_label')->whereNotIn('position_label', $labels)->exists()) {
                    throw ValidationException::withMessages(['positions' => 'Egy szerkesztett helyhez még van kijelölt munkatárs. Előbb módosítsd a kiosztás műszakhelyét.']);
                }
            }

            return $this->context->shifts()->where('id', $shift)->update([
                'required_skills' => Competencies::encode($data['skills'] ?? null, 'skills', true),
                'version' => $data['version'] + 1,
            ] + $positions);
        });
        if (! $updated) {
            throw ValidationException::withMessages(['version' => 'A műszak időközben változott. Ellenőrizd a friss követelményeket.']);
        }
        return back()->with('active_shift', $shift)->with('status', 'Műszakkövetelmények mentve.');
    }

    public function absence(Request $request)
    {
        $data = $request->validate([
            'person_id' => ['required', 'integer', $this->context->ruleForPerson()],
            'shift_scope' => ['nullable', Rule::in(array_keys(RosterRules::ABSENCE_SCOPES))],
            'blocked_on' => 'exclude_without:shift_scope|required|date_format:Y-m-d',
            'starts_at' => 'exclude_with:shift_scope|required|date_format:Y-m-d\TH:i',
            'ends_at' => 'exclude_with:shift_scope|required|date_format:Y-m-d\TH:i|after:starts_at',
            'credit_code' => ['nullable', Rule::in(array_keys(WorkTime::ABSENCE_CODES))],
            'credit_minutes' => 'nullable|integer|between:0,1440',
        ]);
        $person = $this->context->people()->find($data['person_id']) ?? abort(404);
        abort_unless($this->context->canAssign($person->role), 403);
        if (! empty($data['shift_scope'])) {
            $day = Time::parse($data['blocked_on'], RosterRules::ZONE);
            $data['starts_at'] = $day->utc();
            $data['ends_at'] = $day->addDay()->utc();
            unset($data['blocked_on'], $data['credit_code'], $data['credit_minutes']);
        } else {
            abort_unless($this->context->canPlan(), 403);
            $this->convertTimes($data, 24 * 366);
        }
        $data['credit_minutes'] = (int) ($data['credit_minutes'] ?? 0);
        $day = $data['starts_at']->setTimezone(RosterRules::ZONE)->startOfDay();
        if ($data['credit_minutes'] > 0 && (empty($data['credit_code']) || $data['ends_at'] > $day->addDay()
            || $data['credit_minutes'] * 60 > $data['ends_at']->timestamp - $data['starts_at']->timestamp)) {
            throw ValidationException::withMessages(['credit_minutes' => 'Beszámításhoz adj meg jogcímet és egyetlen napra, a távollét hosszán belüli percértéket.']);
        }
        DB::transaction(function () use ($data, $day) {
            $this->context->people()->lockForUpdate()->find($data['person_id']) ?? abort(404);
            $absences = $this->context->personRows('absences')->where('person_id', $data['person_id']);
            if ((clone $absences)->where(function ($query) use ($data) {
                if (empty($data['shift_scope'])) {
                    $query->whereNull('shift_scope');
                } else {
                    $query->whereIn('shift_scope', $data['shift_scope'] === 'all'
                        ? array_keys(RosterRules::ABSENCE_SCOPES) : [$data['shift_scope'], 'all']);
                }
            })->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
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
