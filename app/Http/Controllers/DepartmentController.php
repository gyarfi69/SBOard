<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DepartmentController
{
    public function home(Request $request)
    {
        $department = $this->accessible($request)->first();
        return $department
            ? redirect()->route('roster', ['department' => $department->slug] + $request->only(['view', 'date']))
            : redirect()->route('departments');
    }

    public function index(Request $request)
    {
        return view('departments', ['departments' => $this->accessible($request)->get()]);
    }

    public function legacy(Request $request)
    {
        $department = $this->accessible($request)->first();
        $target = $request->route()->defaults['workspace_route'];
        return $department
            ? redirect()->route($target, ['department' => $department->slug] + $request->only(['view', 'date', 'month', 'strategy']))
            : redirect()->route('departments');
    }

    private function accessible(Request $request)
    {
        return DB::table('departments')->orderBy('departments.id')->when(! $request->user()->is_superadmin, fn ($query) =>
            $query->whereIn('id', DB::table('department_users')->where('user_id', $request->user()->id)->pluck('department_id')));
    }

    public function admin(Request $request)
    {
        $this->authorizeAdmin($request);
        $departments = DB::table('departments')->orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name', 'email', 'is_superadmin']);
        $memberships = DB::table('department_users')->get()->groupBy('department_id');
        $profiles = DB::table('people')->orderBy('name')->get()->groupBy('department_id');
        $people = $profiles->flatten(1)->sortBy('name')->unique('staff_identity_id');
        return view('department-admin', compact('departments', 'users', 'memberships', 'profiles', 'people'));
    }

    public function create(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'slug' => 'required|string|max:80|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D|unique:departments,slug',
        ]);
        DB::table('departments')->insert($data);
        return back()->with('status', 'Osztály létrehozva.');
    }

    public function createUser(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users',
            'password' => 'required|string|min:12|max:72',
        ]);
        User::create($data);
        return back()->with('status', 'Felhasználó létrehozva. Adj neki osztálytagságot.');
    }

    public function userMembership(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        abort_unless(DB::table('departments')->where('id', $id)->exists(), 404);
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id', 'role' => 'required|in:manager,planner,viewer,revoke']);
        $key = ['department_id' => $id, 'user_id' => $data['user_id']];
        if ($data['role'] === 'revoke') {
            DB::table('department_users')->where($key)->delete();
        } else {
            DB::table('department_users')->upsert([$key + ['role' => $data['role']]], array_keys($key), ['role']);
        }
        return back()->with('status', 'Felhasználói tagság frissítve.');
    }

    public function staffMembership(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        abort_unless(DB::table('departments')->where('id', $id)->exists(), 404);
        $data = $request->validate(['person_id' => 'required|integer|exists:people,id', 'active' => 'required|boolean']);
        DB::transaction(function () use ($id, $data) {
            $source = DB::table('people')->find($data['person_id']) ?? abort(404);
            abort_unless($source->staff_identity_id !== null, 422);
            DB::table('staff_identities')->where('id', $source->staff_identity_id)->lockForUpdate()->first();
            $profile = DB::table('people')->where('department_id', $id)->where('staff_identity_id', $source->staff_identity_id);
            if ($profile->exists()) {
                $profile->update(['active' => $data['active']]);
            } elseif ($data['active']) {
                DB::table('people')->insert([
                    'department_id' => $id, 'staff_identity_id' => $source->staff_identity_id,
                    'name' => $source->name, 'role' => $source->role, 'skills' => '[]', 'supervisor' => false,
                ]);
            }
        });
        return back()->with('status', 'Munkatársi tagság frissítve.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->is_superadmin, 403);
    }
}
