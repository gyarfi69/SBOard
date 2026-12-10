<?php

use App\Http\Controllers\RosterController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\RosterMatrixController;
use App\Http\Controllers\RosterImportController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\WorkTimeController;
use App\Http\Controllers\AutomaticRosterController;
use App\Http\Controllers\ShiftTemplateController;
use App\Http\Controllers\ShiftRequestController;
use App\Http\Controllers\LeadershipDashboardController;
use App\Http\Controllers\RosterReleaseController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PairingRuleController;
use App\Http\Middleware\UseDepartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', function (Request $request) {
        $credentials = $request->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:72']);
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'A belépési adatok nem egyeznek.']);
        }
        $request->session()->regenerate();
        return redirect()->intended(route('home'));
    })->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/', [DepartmentController::class, 'home'])->name('home');
    Route::get('/osztalyok', [DepartmentController::class, 'index'])->name('departments');
    foreach ([
        '/people' => 'people', '/shift-templates' => 'shift-templates', '/work-time' => 'work-time',
        '/roster/suggestion' => 'roster.suggestion', '/shift-templates/month' => 'shift-templates.preview',
        '/help' => 'help', '/assistant' => 'assistant',
    ] as $legacy => $target) {
        Route::get($legacy, [DepartmentController::class, 'legacy'])->defaults('workspace_route', $target);
    }
    Route::get('/admin/osztalyok', [DepartmentController::class, 'admin'])->name('departments.admin');
    Route::get('/admin/felhasznalok', [DepartmentController::class, 'adminUsers'])->name('admin.users');
    Route::get('/admin/szerepkorok', [DepartmentController::class, 'adminRoles'])->name('admin.roles');
    Route::post('/admin/tagsagok', [DepartmentController::class, 'manageMembership'])->name('admin.memberships');
    Route::post('/admin/osztalyok', [DepartmentController::class, 'create'])->name('departments.create');
    Route::post('/admin/felhasznalok', [DepartmentController::class, 'createUser'])->name('departments.users.create');
    Route::get('/admin/felhasznalok/{id}/edit', [DepartmentController::class, 'editUser'])->whereNumber('id')->name('admin.users.edit');
    Route::put('/admin/felhasznalok/{id}', [DepartmentController::class, 'updateUser'])->whereNumber('id')->name('admin.users.update');
    Route::put('/admin/osztalyok/{id}/felhasznalok', [DepartmentController::class, 'userMembership'])->whereNumber('id')->name('departments.users');
    Route::put('/admin/osztalyok/{id}/munkatarsak', [DepartmentController::class, 'staffMembership'])->whereNumber('id')->name('departments.staff');
    Route::prefix('osztalyok/{department}')->middleware(UseDepartment::class)->group(function () {
    Route::get('/', [RosterController::class, 'index'])->name('roster');
    Route::get('/vezetoi-attekintes', LeadershipDashboardController::class)->name('leadership');
    Route::get('/havi-jovahagyas', [RosterReleaseController::class, 'review'])->name('roster.release');
    Route::post('/havi-jovahagyas/piszkozat', [RosterReleaseController::class, 'prepare'])->name('roster.release.prepare');
    Route::post('/havi-jovahagyas/jovahagyas', [RosterReleaseController::class, 'approve'])->name('roster.release.approve');
    Route::post('/havi-jovahagyas/kozzetetel', [RosterReleaseController::class, 'publish'])->name('roster.release.publish');
    Route::get('/kozzetett-beosztas', [RosterReleaseController::class, 'published'])->name('roster.published');
    Route::get('/igenynaptar', [ShiftRequestController::class, 'index'])->name('shift-requests');
    Route::post('/igenynaptar', [ShiftRequestController::class, 'save'])->name('shift-requests.save');
    Route::delete('/igenynaptar/{entry}', [ShiftRequestController::class, 'withdraw'])->whereNumber('entry')->name('shift-requests.withdraw');
    Route::get('/igenynaptar/attekintes', [ShiftRequestController::class, 'overview'])->name('shift-requests.overview');
    Route::put('/igenynaptar/attekintes/{entry}', [ShiftRequestController::class, 'decide'])->whereNumber('entry')->name('shift-requests.decide');
    Route::get('/roster/matrix', RosterMatrixController::class)->name('roster.matrix');
    Route::get('/roster/import-transfer', [\App\Http\Controllers\RosterImportTransferController::class, 'review'])->name('roster.import.transfer');
    Route::post('/roster/import-transfer/check', [\App\Http\Controllers\RosterImportTransferController::class, 'review'])->name('roster.import.transfer.check');
    Route::post('/roster/import-transfer/commit', [\App\Http\Controllers\RosterImportTransferController::class, 'commit'])->name('roster.import.transfer.commit');
    Route::match(['get', 'post'], '/roster/import-preview', RosterImportController::class)->name('roster.import');
    Route::get('/roster/suggestion', [AutomaticRosterController::class, 'preview'])->name('roster.suggestion');
    Route::post('/roster/suggestion', [AutomaticRosterController::class, 'apply'])->name('roster.suggestion.apply');
    Route::post('/shifts', [RosterController::class, 'shift'])->name('shifts.create');
    Route::get('/shift-templates', [ShiftTemplateController::class, 'index'])->name('shift-templates');
    Route::post('/shift-templates', [ShiftTemplateController::class, 'save'])->name('shift-templates.create');
    Route::put('/shift-templates/{template}', [ShiftTemplateController::class, 'save'])->whereNumber('template')->name('shift-templates.update');
    Route::get('/shift-templates/month', [ShiftTemplateController::class, 'preview'])->name('shift-templates.preview');
    Route::post('/shift-templates/month', [ShiftTemplateController::class, 'apply'])->name('shift-templates.apply');
    Route::put('/shifts/{shift}/assignments', [RosterController::class, 'assign'])->whereNumber('shift')->name('shifts.assign');
    Route::put('/shifts/{shift}/assignments/{person}/lock', [RosterController::class, 'assignmentLock'])
        ->whereNumber(['shift', 'person'])->name('shifts.assignment.lock');
    Route::put('/shifts/{shift}/date', [RosterController::class, 'move'])->whereNumber('shift')->name('shifts.move');
    Route::put('/shifts/{shift}/skills', [RosterController::class, 'shiftSkills'])->whereNumber('shift')->name('shifts.skills');
    Route::put('/shifts/{shift}/assignments/{person}/presence', [WorkTimeController::class, 'presence'])
        ->whereNumber(['shift', 'person'])->name('shifts.presence');
    Route::put('/shifts/{shift}/assignments/{person}/segments', [WorkTimeController::class, 'segments'])
        ->whereNumber(['shift', 'person'])->name('shifts.segments');
    Route::get('/work-time', [WorkTimeController::class, 'index'])->name('work-time');
    Route::post('/work-time/periods', [WorkTimeController::class, 'period'])->name('work-time.period');
    Route::put('/work-time/periods/{period}', [WorkTimeController::class, 'period'])->whereNumber('period')->name('work-time.period.update');
    Route::get('/people', [RosterController::class, 'people'])->name('people');
    Route::post('/people', [RosterController::class, 'person'])->name('people.create');
    Route::get('/people/{person}/edit', [RosterController::class, 'editPerson'])->whereNumber('person')->name('people.edit');
    Route::put('/people/{person}/skills', [RosterController::class, 'personSkills'])->whereNumber('person')->name('people.skills');
    Route::post('/absences', [RosterController::class, 'absence'])->name('absences.create');
    Route::get('/parositasok', [PairingRuleController::class, 'index'])->name('pairing');
    Route::post('/parositasok', [PairingRuleController::class, 'store'])->name('pairing.store');
    Route::put('/parositasok/{rule}/inaktiv', [PairingRuleController::class, 'deactivate'])->whereNumber('rule')->name('pairing.deactivate');
    Route::get('/help', [SupportController::class, 'index'])->name('help');
    Route::get('/help/{slug}', [SupportController::class, 'article'])->name('help.article');
    Route::get('/assistant', [SupportController::class, 'assistant'])->name('assistant');
    Route::post('/assistant', [SupportController::class, 'ask'])->middleware('throttle:10,1')->name('assistant.ask');
    });
    Route::view('/account', 'account')->name('account');
    Route::put('/account/profile', [AccountController::class, 'profile'])->name('account.profile');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');
    Route::put('/account/theme', function (Request $request) {
        $request->user()->update($request->validate(['theme' => 'required|in:light,dark,system']));
        return back()->with('status', 'Megjelenés mentve.');
    })->name('account.theme');
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    })->name('logout');
});
