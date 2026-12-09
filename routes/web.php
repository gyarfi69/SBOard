<?php

use App\Http\Controllers\RosterController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\WorkTimeController;
use App\Http\Controllers\AutomaticRosterController;
use App\Http\Controllers\ShiftTemplateController;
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
    Route::post('/admin/osztalyok', [DepartmentController::class, 'create'])->name('departments.create');
    Route::post('/admin/felhasznalok', [DepartmentController::class, 'createUser'])->name('departments.users.create');
    Route::put('/admin/osztalyok/{id}/felhasznalok', [DepartmentController::class, 'userMembership'])->whereNumber('id')->name('departments.users');
    Route::put('/admin/osztalyok/{id}/munkatarsak', [DepartmentController::class, 'staffMembership'])->whereNumber('id')->name('departments.staff');
    Route::prefix('osztalyok/{department}')->middleware(UseDepartment::class)->group(function () {
    Route::get('/', [RosterController::class, 'index'])->name('roster');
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
    Route::put('/shifts/{shift}/assignments/{person}/segments', [WorkTimeController::class, 'segments'])
        ->whereNumber(['shift', 'person'])->name('shifts.segments');
    Route::get('/work-time', [WorkTimeController::class, 'index'])->name('work-time');
    Route::post('/work-time/periods', [WorkTimeController::class, 'period'])->name('work-time.period');
    Route::put('/work-time/periods/{period}', [WorkTimeController::class, 'period'])->whereNumber('period')->name('work-time.period.update');
    Route::get('/people', [RosterController::class, 'people'])->name('people');
    Route::post('/people', [RosterController::class, 'person'])->name('people.create');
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
