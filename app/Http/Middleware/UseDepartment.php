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
        abort_unless(in_array($role, ['manager', 'planner', 'viewer'], true), 404);
        if ($role === 'viewer') {
            abort_unless($request->isMethodSafe() && $route->named('roster'), 403);
        }

        $context = app(DepartmentContext::class);
        $context->department = $department;
        $context->role = $role;
        URL::defaults(['department' => $department->slug]);
        $route->forgetParameter('department');
        try {
            return $next($request);
        } finally {
            $context->department = null;
            $context->role = null;
            URL::defaults(['department' => null]);
        }
    }
}
