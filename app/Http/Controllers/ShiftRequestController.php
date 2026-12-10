<?php

namespace App\Http\Controllers;

use App\Services\DepartmentAvailability;
use App\Services\DepartmentContext;
use App\Services\RosterRules;
use App\Services\ShiftRequests;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShiftRequestController
{
    public function __construct(
        private DepartmentContext $context,
        private ShiftRequests $requests,
        private DepartmentAvailability $availability,
    ) {}

    public function index(Request $request)
    {
        $month = $this->month($request);
        $profile = $this->requests->ownProfile($request->user()->id);
        $showOverview = $this->context->canPlan() || $this->context->rosterGroup() !== null;
        $open = $month->isAfter(Time::now(RosterRules::ZONE)->startOfMonth());
        $shifts = $this->shifts($month)->groupBy(fn ($shift) => ShiftRequests::day($shift));
        $requests = $profile ? $this->requests->rows($month, $month->addMonth())->where('person_id', $profile->id)
            ->orderBy('scope')->get()->groupBy('day') : collect();
        return view('shift-requests', compact('month', 'profile', 'open', 'shifts', 'requests', 'showOverview'));
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'day' => 'required|date_format:Y-m-d',
            'scope' => ['required', 'string', 'regex:/^(all|day|night|shift:[1-9][0-9]{0,17})$/D'],
            'kind' => ['required', Rule::in(array_keys(ShiftRequests::KINDS))],
        ]);
        $day = Time::parse($data['day'], RosterRules::ZONE);
        DB::transaction(function () use ($request, $data, $day) {
            $this->availability->lockAssignments();
            $profile = $this->requests->ownProfile($request->user()->id) ?? abort(403);
            $this->ensureOpen($day);
            if (str_starts_with($data['scope'], 'shift:')) {
                $shift = $this->context->shifts()->lockForUpdate()->find(substr($data['scope'], 6));
                if (! $shift || ShiftRequests::day($shift) !== $data['day']) {
                    throw ValidationException::withMessages(['scope' => 'Válassz az adott napon kezdődő osztályos műszakot.']);
                }
            }
            $key = ['person_id' => $profile->id, 'day' => $data['day'], 'scope' => $data['scope']];
            $entry = DB::table('shift_requests')->where($key);
            $old = $entry->first();
            if ($old?->kind === $data['kind']) return;
            $values = ['kind' => $data['kind'], 'decision' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'updated_at' => now()];
            if ($old) {
                $entry->update($values + ['version' => $old->version + 1]);
            } else {
                DB::table('shift_requests')->insert($key + $values + ['created_at' => now()]);
            }
        });
        return to_route('shift-requests', ['month' => $day->format('Y-m')])
            ->with(['status' => 'Műszakigény leadva.', 'shift_request_day' => $day->toDateString()]);
    }

    public function withdraw(Request $request, int $entry)
    {
        $month = $this->month($request);
        DB::transaction(function () use ($request, $entry, $month) {
            $this->availability->lockAssignments();
            $profile = $this->requests->ownProfile($request->user()->id) ?? abort(403);
            $this->ensureOpen($month);
            $deleted = $this->requests->rows($month, $month->addMonth())->where('person_id', $profile->id)->where('id', $entry)->delete();
            abort_unless($deleted, 404);
        });
        return to_route('shift-requests', ['month' => $month->format('Y-m')])->with('status', 'Műszakigény visszavonva.');
    }

    public function overview(Request $request)
    {
        $month = $this->month($request);
        $group = $this->context->rosterGroup();
        abort_unless($this->context->canPlan() || $group !== null, 403);
        $staff = $this->requests->staff()->orderBy('name');
        if ($group) $staff->whereIn('role', DepartmentContext::ROSTER_GROUPS[$group]);
        $people = $staff->get()->keyBy('id');
        $requests = $this->requests->rows($month, $month->addMonth())->whereIn('person_id', $people->keys())
            ->orderBy('day')->orderBy('id')->get();
        $shifts = $this->shifts($month)->keyBy('id');
        $canReview = $this->canReview();
        return view('shift-request-overview', compact('month', 'people', 'requests', 'shifts', 'group', 'canReview'));
    }

    public function decide(Request $request, int $entry)
    {
        $month = $this->month($request);
        abort_unless($this->canReview(), 403);
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'version' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $entry, $month, $data) {
            $this->availability->lockAssignments();
            $query = $this->requests->rows($month, $month->addMonth())->where('id', $entry)->where('kind', 'unavailable');
            $row = $query->first() ?? abort(404);
            $person = $this->requests->staff()->find($row->person_id) ?? abort(404);
            abort_unless($this->context->canAssign($person->role), 403);
            if (! $query->where('version', $data['version'])->update([
                'decision' => $data['decision'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
                'updated_at' => now(), 'version' => $row->version + 1,
            ])) {
                throw ValidationException::withMessages(['decision' => 'Az igény időközben változott. Ellenőrizd az aktuális sort.']);
            }
        });
        return to_route('shift-requests.overview', ['month' => $month->format('Y-m')])->with('status', 'Döntés rögzítve.');
    }

    private function canReview(): bool
    {
        return $this->context->role === 'manager' || $this->context->rosterGroup() !== null;
    }

    private function ensureOpen(Time $day): void
    {
        if (! $day->startOfMonth()->isAfter(Time::now(RosterRules::ZONE)->startOfMonth())) {
            throw ValidationException::withMessages(['day' => 'Az igényleadás a tervezett hónap első napján lezárult.']);
        }
    }

    private function month(Request $request): Time
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m']);
        return isset($data['month']) ? Time::parse($data['month'].'-01', RosterRules::ZONE)
            : Time::now(RosterRules::ZONE)->startOfMonth()->addMonth();
    }

    private function shifts(Time $month)
    {
        return $this->context->shifts()->where('starts_at', '>=', $month->utc())
            ->where('starts_at', '<', $month->addMonth()->utc())->orderBy('starts_at')->get();
    }
}
