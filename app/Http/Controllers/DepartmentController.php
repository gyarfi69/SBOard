<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DepartmentRoles;
use App\Services\StaffTablePage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $selection = $request->validate([
            'department' => 'required_with:access|nullable|integer|min:1',
            'access' => ['required_with:department', 'nullable', 'regex:/^(?:add|[1-9][0-9]*)$/D'],
        ]);
        $departments = DB::table('departments')->orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name', 'email', 'is_superadmin'])->keyBy('id');
        $memberships = DB::table('department_users')->get()->groupBy('department_id');
        $profiles = DB::table('people')->orderBy('name')->orderBy('id')->get()->groupBy('department_id');
        $people = $profiles->flatten(1)->sortBy('name')->unique('staff_identity_id');
        $roles = DepartmentRoles::LABELS;
        $selectedDepartment = (int) ($selection['department'] ?? 0);
        $access = $selection['access'] ?? null;
        if ($selectedDepartment) {
            abort_unless($departments->contains('id', $selectedDepartment), 404);
            abort_unless($access === 'add' || ($memberships[$selectedDepartment] ?? collect())->contains('user_id', $access), 404);
        }
        $staffPages = [];
        $staffTerms = [];
        foreach ($departments as $department) {
            $table = 'dept_staff_'.$department->id;
            $term = StaffTablePage::term($request, $table);
            $staffTerms[$department->id] = $term;
            $filters = StaffTablePage::filters($request, $table, ['name', 'role']);
            $query = $request->only(['department', 'access']) + $filters + ($term === '' ? [] : [$table.'_q' => $term]);
            $staffPages[$department->id] = StaffTablePage::for($request,
                StaffTablePage::ordered(StaffTablePage::matching($profiles[$department->id] ?? collect(), $term), $table, $filters),
                $table, 'osztaly-munkatarsak-'.$department->id, $query);
        }
        return view('department-admin', compact('departments', 'users', 'memberships', 'profiles', 'people', 'roles',
            'selectedDepartment', 'access', 'staffPages', 'staffTerms')
            + $this->adminNavigation($request));
    }

    public function adminUsers(Request $request)
    {
        $this->authorizeAdmin($request);
        $users = User::orderBy('name')->get(['id', 'name', 'email', 'is_superadmin'])->keyBy('id');
        $departments = DB::table('departments')->orderBy('name')->get()->keyBy('id');
        $memberships = DB::table('department_users')->get()->groupBy('user_id');
        $roles = DepartmentRoles::LABELS;
        return view('admin-users', compact('users', 'departments', 'memberships', 'roles') + $this->adminNavigation($request));
    }

    public function editUser(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $profile = User::findOrFail($id);
        $memberships = DB::table('department_users')->join('departments', 'departments.id', '=', 'department_users.department_id')
            ->where('user_id', $id)->orderBy('departments.name')->get(['departments.name', 'department_users.role']);

        $staffIdentity = DB::table('staff_identities')->where('user_id', $id)->value('id');
        $staffOptions = DB::table('people')->join('departments', 'departments.id', '=', 'people.department_id')
            ->join('staff_identities', 'staff_identities.id', '=', 'people.staff_identity_id')
            ->where('people.active', true)->whereIn('people.role', \App\Services\ShiftRequests::MEDICAL_AND_NURSING)
            ->where(fn ($query) => $query->whereNull('staff_identities.user_id')->orWhere('staff_identities.user_id', $id))
            ->orderBy('people.name')->get(['people.staff_identity_id', 'people.name', 'departments.name as department'])
            ->groupBy('staff_identity_id');
        return view('admin-user-edit', compact('profile', 'memberships', 'staffIdentity', 'staffOptions')
            + ['roles' => DepartmentRoles::LABELS] + $this->adminNavigation($request));
    }

    public function updateUser(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $profile = User::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($profile->id)],
            'password' => 'nullable|string|min:12|max:72|confirmed',
            'staff_identity' => 'sometimes|nullable|integer|exists:staff_identities,id',
        ]);
        if (! isset($data['password'])) unset($data['password']);
        try {
            DB::transaction(function () use ($profile, $data) {
                if (array_key_exists('staff_identity', $data)) {
                    app(\App\Services\DepartmentAvailability::class)->lockAssignments();
                    $current = DB::table('staff_identities')->where('user_id', $profile->id);
                    $id = $data['staff_identity'];
                    if ($id !== null) {
                        $identity = DB::table('staff_identities')->find($id);
                        if ($identity->user_id !== null && (int) $identity->user_id !== (int) $profile->id) {
                            throw ValidationException::withMessages(['staff_identity' => 'Ehhez a munkatárshoz már másik fiók tartozik.']);
                        }
                    }
                    $current->update(['user_id' => null]);
                    if ($id !== null) DB::table('staff_identities')->where('id', $id)->update(['user_id' => $profile->id]);
                }
                unset($data['staff_identity']);
                $profile->update($data);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Ez az e-mail-cím már használatban van.']);
        }

        return redirect()->route('admin.users.edit', $profile->id)->with('status', 'Felhasználói profil mentve.');
    }

    public function adminRoles(Request $request)
    {
        $this->authorizeAdmin($request);
        return view('admin-roles', ['roles' => DepartmentRoles::LABELS] + $this->adminNavigation($request));
    }

    private function adminNavigation(Request $request): array
    {
        $lastId = (int) $request->session()->get('last_department_id');
        $navigationDepartment = DB::table('departments')->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$lastId])->orderBy('id')->first();
        $membership = $navigationDepartment ? DB::table('department_users')->where('department_id', $navigationDepartment->id)
            ->where('user_id', $request->user()->id)->value('role') : null;
        return ['navigationDepartment' => $navigationDepartment, 'navigationRole' => $membership === 'manager' ? 'manager' : 'planner'];
    }

    public function manageMembership(Request $request)
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['department_id' => 'required|integer|exists:departments,id']);
        return $this->userMembership($request, (int) $data['department_id']);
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
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role' => ['required', \Illuminate\Validation\Rule::in([...array_keys(DepartmentRoles::LABELS), 'revoke'])],
        ]);
        $key = ['department_id' => $id, 'user_id' => $data['user_id']];
        if ($data['role'] === 'revoke') {
            DB::table('department_users')->where($key)->delete();
        } else {
            DB::table('department_users')->upsert([$key + ['role' => $data['role']]], array_keys($key), ['role']);
        }
        return ($request->boolean('from_department')
            ? redirect()->to(route('departments.admin').'#osztaly-'.$id)
            : back())->with('status', 'Felhasználói tagság frissítve.');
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
