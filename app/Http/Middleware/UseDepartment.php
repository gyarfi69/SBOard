<?php

namespace App\Http\Middleware;

use App\Services\DepartmentContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class UseDepartment
{
    public function handle(Request $request, Closure $next)
    {
        $route = $request->route();
        $department = DB::table('departments')->where('slug', $route->parameter('department'))->first() ?? abort(404);
        $user = $request->user();
        $membership = DB::table('department_users')
            ->where('user_id', $user->id)->where('department_id', $department->id)->value('role');
        $role = $user->is_superadmin && $membership !== 'manager' ? 'planner' : $membership;
        abort_unless(in_array($role, array_keys(\App\Services\DepartmentRoles::LABELS), true), 404);
        if ($role === 'viewer') {
            if ($request->isMethodSafe() && $route->named('roster', 'roster.matrix')) {
                $input = $request->validate(['date' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m']);
                $month = $input['month'] ?? (isset($input['date']) ? substr($input['date'], 0, 7) : null);
                return to_route('roster.published', ['department' => $department->slug, 'month' => $month]);
            }
            abort_unless(($request->isMethodSafe() && $route->named('roster.published', 'help.article'))
                || $route->named('shift-requests', 'shift-requests.save', 'shift-requests.withdraw'), 403);
        }

        $context = app(DepartmentContext::class);
        $context->department = $department;
        $context->role = $role;
        try {
            if ($context->rosterGroup() !== null) {
                abort_unless($route->named('roster', 'roster.matrix', 'roster.suggestion', 'roster.suggestion.apply',
                    'shifts.assign', 'shifts.assignment.lock', 'shifts.segments', 'shifts.presence', 'absences.create',
                    'help', 'help.article', 'assistant', 'assistant.ask', 'shift-requests', 'shift-requests.*', 'leadership',
                    'roster.release', 'roster.release.*', 'roster.published'), 403);
            }
            $request->session()->put('last_department_id', $department->id);
            URL::defaults(['department' => $department->slug]);
            $route->forgetParameter('department');
            return $next($request);
        } finally {
            $context->department = null;
            $context->role = null;
            URL::defaults(['department' => null]);
        }
    }
}
