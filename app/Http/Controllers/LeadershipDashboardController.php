<?php

namespace App\Http\Controllers;

use App\Services\DepartmentContext;
use App\Services\RosterRules;
use App\Services\ShiftRequests;
use App\Services\StaffTablePage;
use App\Services\WorkTime;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeadershipDashboardController
{
    public function __invoke(Request $request, DepartmentContext $context, RosterRules $rules, WorkTime $clock, ShiftRequests $requests)
    {
        $group = $context->rosterGroup();
        abort_unless($context->canPlan() || $group !== null, 403);
        $input = $request->validate(['coverage_month' => 'nullable|date_format:Y-m', 'tab' => 'nullable|in:overview,coverage,workload,requests']);
        $selected = $input['coverage_month'] ?? null;
        $tab = $input['tab'] ?? 'overview';
        $now = Time::now(RosterRules::ZONE);
        $currentMonth = $now->startOfMonth();
        $nextMonth = $currentMonth->addMonth();
        $month = $selected ? Time::parse($selected.'-01', RosterRules::ZONE) : $nextMonth;
        $coverageMonth = $month->format('Y-m');

        $people = $context->people()->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $scoped = $group === null ? $people : $people->whereIn('role', DepartmentContext::ROSTER_GROUPS[$group]);
        $planned = $clock->summarize($currentMonth, $nextMonth);
        $toDate = $clock->summarize($currentMonth, $now);
        $workers = $scoped->filter(fn ($person) => $person->active || isset($planned[$person->id]));
        $overMaximum = $workers->filter(fn ($person) => $person->maximum_hours !== null
            && ($planned[$person->id]['work'] ?? 0) > $person->maximum_hours * 60)->count();
        $filters = StaffTablePage::filters($request, 'load', ['role', 'elapsed', 'planned']);
        $metrics = ['elapsed' => $toDate, 'planned' => $planned];
        foreach ($metrics as $column => $totals) {
            $from = 'load_'.$column.'_from';
            $until = 'load_'.$column.'_until';
            $input = $request->validate([
                $from => 'nullable|numeric|min:0|max:10000',
                $until => 'nullable|numeric|min:0|max:10000'.($request->filled($from) ? '|gte:'.$from : ''),
            ], [$until.'.gte' => 'Az óratartomány felső határa legalább az alsó határ legyen.']);
            $filters += array_filter($input, fn ($value) => $value !== null);
            $workers = $workers->filter(function ($person) use ($totals, $input, $from, $until) {
                $hours = ($totals[$person->id]['work'] ?? 0) / 60;
                return $hours >= ($input[$from] ?? 0) && $hours <= ($input[$until] ?? INF);
            });
        }
        $loadClassification = $workers->map(function ($person) use ($planned) {
            $minutes = $planned[$person->id]['work'] ?? 0;
            $maximumMinutes = $person->maximum_hours * 60;
            return match (WorkTime::monthlyTargetStatus($person, $minutes)[2]) {
                0 => 'over', 1 => 'under', 4 => 'unrated',
                default => match (true) {
                    $maximumMinutes > 0 && $minutes < $maximumMinutes * 0.5 => 'under',
                    $maximumMinutes > 0 && $minutes >= $maximumMinutes * 0.9 => 'near',
                    default => 'normal',
                },
            };
        });
        $loadGroups = $loadClassification->countBy();
        $loadGroup = $request->validate(['load_group' => 'nullable|in:under,normal,near,over'])['load_group'] ?? null;
        if ($loadGroup !== null) {
            $filters['load_group'] = $loadGroup;
            $workers = $workers->intersectByKeys($loadClassification->filter(fn ($category) => $category === $loadGroup));
        }
        $sortValues = array_map(fn ($totals) => fn ($person) => $totals[$person->id]['work'] ?? 0, $metrics);
        $workload = StaffTablePage::for($request, StaffTablePage::ordered($workers, 'load', $filters, $sortValues),
            'load', 'vezetoi-terheles', ['coverage_month' => $coverageMonth, 'tab' => 'workload'] + $filters);

        $nextRequests = $requests->planningRows($nextMonth, $nextMonth->addMonth(), $group);
        $eligible = $scoped->where('active', true)->whereIn('role', ShiftRequests::MEDICAL_AND_NURSING);
        $submitted = $nextRequests->pluck('person_id')->unique();
        $missingRequests = $eligible->except($submitted->all());
        $missingPage = StaffTablePage::for($request, $missingRequests, 'missing', 'vezetoi-igenyek',
            ['coverage_month' => $coverageMonth, 'tab' => 'requests']);
        $linkedAccounts = DB::table('staff_identities')->join('department_users', 'department_users.user_id', '=', 'staff_identities.user_id')
            ->where('department_users.department_id', $context->id())
            ->whereIn('staff_identities.id', collect($missingPage->items())->pluck('staff_identity_id')->filter())
            ->pluck('staff_identities.id')->flip();
        $pending = $nextRequests->where('kind', 'unavailable')->whereNull('decision')->count();

        $end = $month->addMonth();
        [, , $issues, , , $staffing] = $rules->inspect($month, $end, $people, true);
        $days = [];
        for ($day = $month; $day < $end; $day = $day->addDay()) {
            $days[$day->toDateString()] = ['shifts' => [], 'required' => 0, 'missing' => 0, 'professional' => false];
        }
        $groups = $group === null ? ['medical', 'nursing'] : [$group];
        foreach ($staffing as $shift => $segments) {
            foreach ($segments as $segment) {
                if (! isset($days[$segment['day']])) continue;
                $row = &$days[$segment['day']];
                $row['shifts'][$shift] = true;
                $row['professional'] = $row['professional'] || $segment['professional'];
                foreach ($groups as $team) {
                    $row['required'] += $segment[$team]['required'];
                    $row['missing'] += $segment[$team]['missing'];
                }
                unset($row);
            }
        }
        $gapDays = collect($days)->where('missing', '>', 0)->count();
        $emptyDays = collect($days)->filter(fn ($day) => $day['shifts'] === [])->count();
        $flaggedShifts = count($issues);

        return response()->view('leadership-dashboard', compact('group', 'currentMonth', 'nextMonth', 'month', 'coverageMonth', 'tab',
            'planned', 'toDate', 'overMaximum', 'workload', 'loadGroups', 'loadClassification', 'loadGroup',
            'eligible', 'submitted', 'missingRequests', 'missingPage', 'linkedAccounts', 'pending',
            'days', 'gapDays', 'emptyDays', 'flaggedShifts'))->header('Cache-Control', 'private, no-store');
    }
}
