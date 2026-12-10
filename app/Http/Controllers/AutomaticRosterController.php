<?php

namespace App\Http\Controllers;

use App\Services\AutomaticRoster;
use App\Services\RosterRules;
use App\Services\ShiftRequests;
use Carbon\CarbonImmutable as Time;
use App\Services\DepartmentContext;
use App\Services\DepartmentAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AutomaticRosterController
{
    public function __construct(private DepartmentContext $context, private DepartmentAvailability $availability) {}

    public function preview(Request $request, AutomaticRoster $planner, ShiftRequests $requests)
    {
        [$mode, $date, $start, $end, $replan, $group] = $this->range($request);
        $requestRows = $replan ? $requests->planningRows($start, $end, $group) : collect();
        $plan = $planner->propose($start, $end, $replan, $group, $requestRows);
        $requestOutcomes = $requests->outcomes($plan, $requestRows);
        $people = $this->context->people()->pluck('name', 'id');
        $fingerprint = $planner->fingerprint($plan, $group);
        return view('automatic-roster', compact('mode', 'date', 'start', 'end', 'plan', 'people', 'fingerprint', 'replan', 'group', 'requestOutcomes'));
    }

    public function apply(Request $request, AutomaticRoster $planner)
    {
        [$mode, $date, $start, $end, $replan, $group] = $this->range($request);
        $review = $request->validate(['fingerprint' => 'required|string|size:64']);
        [$added, $removed] = DB::transaction(function () use ($planner, $start, $end, $replan, $group, $review) {
            $this->availability->lockAssignments();
            $this->context->people()->orderBy('id')->lockForUpdate()->pluck('id');
            $this->context->shifts()->orderBy('id')->lockForUpdate()->pluck('id');
            $plan = $planner->propose($start, $end, $replan, $group);
            if (! hash_equals($planner->fingerprint($plan, $group), $review['fingerprint'])) {
                throw ValidationException::withMessages(['fingerprint' => 'A beosztás vagy a keretadatok változtak. Ellenőrizd az új javaslatot mentés előtt.']);
            }
            $added = 0;
            $removed = 0;
            foreach ($plan as $id => $item) {
                if ($item['add'] === [] && $item['remove'] === []) {
                    continue;
                }
                if ($item['remove'] !== []) {
                    $deleted = DB::table('assignments')->where('shift_id', $id)->whereIn('person_id', $item['remove'])
                        ->where('is_locked', false)->whereNull('time_segments')->whereNull('presence_from')->whereNull('position_label')->delete();
                    if ($deleted !== count($item['remove'])) {
                        throw ValidationException::withMessages(['fingerprint' => 'Egy kijelölés időközben változott. Kérj új előnézetet.']);
                    }
                    $removed += $deleted;
                }
                if ($item['add'] !== []) {
                    DB::table('assignments')->insert(array_map(fn ($person) => ['shift_id' => $id, 'person_id' => $person], $item['add']));
                    $added += count($item['add']);
                }
                $this->context->shifts()->where('id', $id)->increment('version');
            }
            return [$added, $removed];
        });
        return redirect()->route('roster', ['view' => $mode, 'date' => $date])
            ->with('status', 'Tervezet mentve. Új kiosztás: '.$added.', levett kiosztás: '.$removed.'.');
    }

    private function range(Request $request): array
    {
        $input = $request->validate([
            'view' => 'required|in:week,month', 'date' => 'required|date_format:Y-m-d',
            'group' => 'nullable|in:medical,nursing',
            'strategy' => 'nullable|in:fill,replan|exclude_if:view,week',
        ]);
        $assignedGroup = $this->context->rosterGroup();
        abort_if($assignedGroup !== null && isset($input['group']) && $input['group'] !== $assignedGroup, 403);
        $group = $assignedGroup ?? $input['group'] ?? null;
        $date = Time::parse($input['date'], RosterRules::ZONE);
        $weekly = $input['view'] === 'week';
        $start = $weekly ? $date->startOfWeek() : $date->startOfMonth();
        return [$input['view'], $input['date'], $start, $weekly ? $start->addWeek() : $start->addMonth(),
            ($input['strategy'] ?? 'fill') === 'replan', $group];
    }
}
