<?php

use App\Models\User;
use App\Services\AutomaticRoster;
use App\Services\Competencies;
use App\Services\DepartmentContext;
use App\Services\RosterRules;
use App\Services\ShiftTemplateCalendar;
use App\Services\WorkTime;
use Carbon\CarbonImmutable as Time;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http as ProviderHttp;

putenv('APP_ENV=testing');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('APP_KEY=base64:'.base64_encode(random_bytes(32)));
putenv('SESSION_SECURE_COOKIE=false');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$console = $app->make(Console::class);
$console->bootstrap();
if (DB::connection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
    || DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('An isolated in-memory test database is required.');
}
$console->call('migrate', ['--force' => true]);

$kernel = $app->make(Http::class);
$context = $app->make(DepartmentContext::class);
$sbo = DB::table('departments')->where('slug', 'sbo')->first();
$send = function (string $uri, string $method = 'GET', array $input = []) use ($kernel, $context, $sbo) {
    $context->department = null;
    $context->role = null;
    $result = $kernel->handle(Request::create(str_starts_with($uri, '/account') ? $uri : '/osztalyok/sbo'.$uri, $method, $input));
    $context->department = $sbo;
    return $result;
};
$check = function (bool $result, string $message): void {
    if (! $result) {
        throw new RuntimeException($message);
    }
};

$check($send('/')->getStatusCode() === 302, 'Roster should require authentication.');
$testUser = User::create(['name' => 'Teszt', 'email' => 'test@example.test', 'password' => 'test-password-123']);
DB::table('department_users')->insert(['department_id' => $sbo->id, 'user_id' => $testUser->id, 'role' => 'planner']);
Auth::login($testUser);
$check($send('/people', 'POST', ['name' => 'Minta rezidens', 'role' => 'resident', 'minimum_hours' => 80,
    'skills' => [['name' => 'Triázs', 'level' => 8]]])->getStatusCode() === 302, 'Person save failed.');
$check(DB::table('people')->count() === 1, 'Expected one person.');
$check(Competencies::levels(DB::table('people')->value('skills')) === ['triázs' => 8], 'Structured competency save failed.');
$skillsPerson = DB::table('people')->value('id');
$send('/people/'.$skillsPerson.'/skills', 'PUT', ['skills' => [['name' => 'Triázs', 'level' => 9], ['name' => 'Akut ellátás', 'level' => 7]]]);
$check(Competencies::levels(DB::table('people')->value('skills')) === ['akut ellátás' => 7, 'triázs' => 9], 'Competency profile edit failed.');
$send('/people/'.$skillsPerson.'/skills', 'PUT', ['skills' => [['name' => 'Triázs', 'level' => 9]]]);
$check(Competencies::levels(DB::table('people')->value('skills')) === ['triázs' => 9], 'Competency removal failed.');
$check($send('/shifts', 'POST', [
    'label' => 'Próbaműszak', 'area' => 'SBO', 'doctor_minimum' => 2, 'nurse_minimum' => 1,
    'starts_at' => '2026-12-31T19:00', 'ends_at' => '2027-01-01T07:00', 'night' => 1,
    'skills' => 'Műszakvezetés',
])->getStatusCode() === 302, 'Shift save failed.');
$shift = DB::table('shifts')->first();
$check($shift !== null, 'Expected one shift.');
$send('/shifts/'.$shift->id.'/assignments', 'PUT', ['version' => 0, 'people' => [DB::table('people')->value('id')]]);
$week = $send('/?view=week&date=2026-12-31');
$check($week->getStatusCode() === 200, 'Weekly view failed.');
foreach (['Próbaműszak', 'Hiányzó orvos', 'Hiányzó szakdolgozó', 'Hiányzó kompetencia', 'kijelölt felügyelő', '5:00', '7:00'] as $label) {
    $check(str_contains($week->getContent(), $label), 'Weekly view missing '.$label);
}
$send('/shifts/'.$shift->id.'/date', 'PUT', ['date' => '2027-01-02', 'version' => 1, 'view' => 'month']);
$check(DB::table('shifts')->value('starts_at') === '2027-01-02 18:00:00', 'Move must preserve local start time.');
$send('/shifts/'.$shift->id.'/date', 'PUT', ['date' => '2027-01-03', 'version' => 1, 'view' => 'month']);
$check(DB::table('shifts')->value('starts_at') === '2027-01-02 18:00:00', 'Stale move should be rejected.');
$personId = DB::table('people')->value('id');
$segmentsPath = '/shifts/'.$shift->id.'/assignments/'.$personId.'/segments';
$send($segmentsPath, 'PUT', ['version' => 2, 'segments' => [['code' => 'regular', 'minutes' => 719]]]);
$check(DB::table('assignments')->value('time_segments') === null, 'Incomplete breakdown should be rejected.');
$send($segmentsPath, 'PUT', ['version' => 2, 'segments' => [
    ['code' => 'regular', 'minutes' => 300], ['code' => 'standby', 'minutes' => 120], ['code' => 'ordered_duty', 'minutes' => 300],
]]);
$send('/shifts/'.$shift->id.'/assignments', 'PUT', ['version' => 3, 'people' => [$personId]]);
$check(DB::table('assignments')->value('time_segments') !== null, 'Assignment editing removed the breakdown.');
$send('/work-time/periods', 'POST', [
    'person_id' => $personId, 'starts_on' => '2026-12-01', 'ends_on' => '2027-01-31', 'target_hours' => 8, 'target_minutes' => 0,
]);
$send('/work-time/periods', 'POST', [
    'person_id' => $personId, 'starts_on' => '2027-01-31', 'ends_on' => '2027-02-20', 'target_hours' => 8, 'target_minutes' => 0,
]);
$check(DB::table('work_periods')->count() === 1, 'Overlapping work periods should be rejected.');
$send('/absences', 'POST', [
    'person_id' => $personId, 'starts_at' => '2027-01-04T08:00', 'ends_at' => '2027-01-04T10:00',
    'credit_code' => 'leave', 'credit_minutes' => 120,
]);
$clock = $app->make(WorkTime::class);
$zone = 'Europe/Budapest';
$total = $clock->summarize(Time::parse('2026-12-01', $zone), Time::parse('2027-02-01', $zone))[$personId];
$check($total['work'] === 600 && $total['credit'] === 420 && $total['codes']['standby'] === 120, 'Incorrect planned, credited, or standby minutes.');
$report = $send('/work-time?date=2027-01-02');
$check($report->getStatusCode() === 200 && str_contains($report->getContent(), '−1:00'), 'Work period balance is missing.');
$send('/absences', 'POST', ['person_id' => $personId, 'starts_at' => '2027-01-02T18:00', 'ends_at' => '2027-01-02T20:00']);
$check(str_contains($send('/?view=month&date=2027-01-02')->getContent(), 'jóváhagyott távollétben van'), 'Absence conflict is missing.');
$send('/shifts', 'POST', [
    'label' => 'Reggeli műszak', 'area' => 'SBO', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
    'starts_at' => '2027-01-03T08:00', 'ends_at' => '2027-01-03T16:00',
]);
$nextShift = DB::table('shifts')->max('id');
$send('/shifts/'.$nextShift.'/assignments', 'PUT', ['version' => 0, 'people' => [$personId]]);
$check(str_contains($send('/?view=month&date=2027-01-03')->getContent(), '11 óránál rövidebb pihenő'), 'Rest warning is missing.');
$send('/account/theme', 'PUT', ['theme' => 'dark']);
foreach (['/?view=month&date=2027-01-02', '/people', '/help', '/help/tervezo', '/assistant', '/account'] as $uri) {
    $response = $send($uri);
    $check($response->getStatusCode() === 200, 'Unable to render '.$uri);
    $check(str_contains($response->getContent(), 'data-theme="dark"'), 'Theme is missing from '.$uri);
}
config(['services.openai.key' => 'test-only', 'services.openai.model' => 'test-only']);
ProviderHttp::preventStrayRequests();
ProviderHttp::fake(['api.openai.com/*' => ProviderHttp::sequence()
    ->push(['choices' => [['message' => ['content' => '{"slug":"tervezo"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"munkaidokeret"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":null,"answer":"untrusted-provider-text"}']]]])]);
$send('/assistant', 'POST', ['question' => 'Hogyan mozgathatok egy műszakot?']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'Forráscikk megnyitása') && str_contains($answer, 'A műszak fogantyúját'), 'The documented answer is missing.');
$send('/assistant', 'POST', ['question' => 'Hogyan számolja a munkaidőkeretet az SBOard?']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'Munkaidőkeret és jogcímenkénti órák') && str_contains($answer, 'A zárónap is a keret része'), 'The updated work-time knowledge is missing.');
$send('/assistant', 'POST', ['question' => 'Írj egy receptet.']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'dokumentált működéséről tudok válaszolni') && ! str_contains($answer, 'untrusted-provider-text'), 'Out-of-scope answer leaked.');

$addDoctor = fn (string $name, ?int $max = null) => DB::table('people')->insertGetId([
    'name' => $name, 'role' => 'doctor', 'skills' => '["sürgősség"]', 'maximum_hours' => $max,
]);
$unavailable = $addDoctor('Távollévő jelölt');
$addDoctor('Óraplafonos jelölt', 0);
$addDoctor('Keret nélküli jelölt');
$preferred = $addDoctor('Kerethez hiányzó jelölt');
DB::table('absences')->insert([
    'person_id' => $unavailable, 'starts_at' => '2027-02-03 06:00:00', 'ends_at' => '2027-02-03 18:00:00',
]);
DB::table('work_periods')->insert([
    'person_id' => $preferred, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-28', 'target_minutes' => 720,
]);
$gap = DB::table('shifts')->insertGetId([
    'label' => 'Automatikus próba', 'area' => 'SBO', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
    'starts_at' => '2027-02-03 06:00:00', 'ends_at' => '2027-02-03 18:00:00', 'required_skills' => '["sürgősség"]',
]);
$planner = $app->make(AutomaticRoster::class);
$plan = $planner->propose(Time::parse('2027-02-01', $zone), Time::parse('2027-03-01', $zone));
$check($plan[$gap]['add'] === [$preferred] && $plan[$gap]['gaps'] === [], 'Planner should honor availability, cap, skills and frame priority.');
$review = $send('/roster/suggestion?view=month&date=2027-02-01');
$check($review->getStatusCode() === 200 && str_contains($review->getContent(), 'Kerethez hiányzó jelölt'), 'Automatic roster review failed.');
$check(! DB::table('assignments')->where('shift_id', $gap)->exists(), 'Preview wrote assignments.');
$input = ['view' => 'month', 'date' => '2027-02-01', 'fingerprint' => $planner->fingerprint($plan)];
$send('/roster/suggestion', 'POST', $input);
$check((int) DB::table('assignments')->where('shift_id', $gap)->value('person_id') === $preferred, 'Automatic apply failed.');
$send('/roster/suggestion', 'POST', $input);
$check(DB::table('assignments')->where('shift_id', $gap)->count() === 1, 'Stale suggestion changed the roster.');

$specialist = DB::table('people')->insertGetId(['name' => 'Ritka kompetenciájú', 'role' => 'doctor', 'skills' => '["újratervezési próba"]']);
$fixed = DB::table('people')->insertGetId(['name' => 'Rögzített szakdolgozó', 'role' => 'nurse', 'skills' => '[]']);
$common = ['area' => 'SBO', 'doctor_minimum' => 1, 'starts_at' => '2027-03-03 06:00:00', 'ends_at' => '2027-03-03 18:00:00'];
$general = DB::table('shifts')->insertGetId($common + ['label' => 'Általános műszak', 'nurse_minimum' => 1, 'required_skills' => '[]']);
$special = DB::table('shifts')->insertGetId($common + ['label' => 'Speciális műszak', 'nurse_minimum' => 0, 'required_skills' => '["újratervezési próba"]']);
DB::table('assignments')->insert([
    ['shift_id' => $general, 'person_id' => $specialist],
    ['shift_id' => $general, 'person_id' => $fixed],
]);
$send('/shifts/'.$general.'/assignments/'.$fixed.'/lock', 'PUT', ['version' => 0, 'locked' => 1]);
$check((bool) DB::table('assignments')->where('shift_id', $general)->where('person_id', $fixed)->value('is_locked'), 'Manual pin failed.');
$start = Time::parse('2027-03-01', $zone);
$replan = $planner->propose($start, $start->addMonth(), true);
$check($replan[$general]['remove'] === [$specialist] && $replan[$general]['locked'] === [$fixed]
    && $replan[$special]['add'] === [$specialist] && $replan[$special]['gaps'] === [], 'Monthly replan must free the specialist and preserve the pin.');
$review = $send('/roster/suggestion?view=month&strategy=replan&date=2027-03-01');
$check($review->getStatusCode() === 200 && str_contains($review->getContent(), 'Levétel: Ritka kompetenciájú')
    && str_contains($review->getContent(), 'Rögzítve: Rögzített szakdolgozó'), 'Monthly diff is missing.');
$check(DB::table('assignments')->where('shift_id', $special)->count() === 0, 'Monthly preview wrote data.');
$reviewInput = ['view' => 'month', 'strategy' => 'replan', 'date' => '2027-03-01', 'fingerprint' => $planner->fingerprint($replan)];
DB::table('shifts')->where('id', $general)->increment('version');
$send('/roster/suggestion', 'POST', $reviewInput);
$check(DB::table('assignments')->where('shift_id', $special)->count() === 0, 'Stale monthly preview changed data.');
$reviewInput['fingerprint'] = $planner->fingerprint($planner->propose($start, $start->addMonth(), true));
$send('/roster/suggestion', 'POST', $reviewInput);
$check((int) DB::table('assignments')->where('shift_id', $special)->value('person_id') === $specialist
    && DB::table('assignments')->where('shift_id', $general)->where('person_id', $fixed)->exists()
    && ! DB::table('assignments')->where('shift_id', $general)->where('person_id', $specialist)->exists(),
    'Monthly replan did not save its reviewed changes.');

$templateInput = [
    'month' => '2027-04', 'label' => 'Pénteki éjszakás sablon', 'area' => 'Megfigyelő', 'weekdays' => [5],
    'start_time' => '19:00', 'end_time' => '07:00', 'doctor_minimum' => 2, 'nurse_minimum' => 1,
    'required_skills' => 'triázs, Műszakvezetés', 'night' => 1, 'active' => 1, 'supervisor_required' => 1,
];
$send('/shift-templates', 'POST', $templateInput);
$template = DB::table('shift_templates')->first();
$check($template !== null && $send('/shift-templates?month=2027-04')->getStatusCode() === 200, 'Weekly template save or rendering failed.');
$editTemplate = $send('/shift-templates?month=2027-04&edit='.$template->id);
$check($editTemplate->getStatusCode() === 200 && str_contains($editTemplate->getContent(), 'id="sablon-szerkesztes"')
    && str_contains($editTemplate->getContent(), 'Pénteki éjszakás sablon szerkesztése'), 'Inline template editor failed.');
$check($send('/shift-templates?month=2027-04&edit=999999')->getStatusCode() === 404, 'Unknown template editor was accessible.');
$calendar = $app->make(ShiftTemplateCalendar::class);
$month = Time::parse('2027-04-01', $zone);
$rows = $calendar->preview($month);
$check(count($rows) === 5 && array_column($rows, 'state') === array_fill(0, 5, 'new'), 'Expected five Fridays.');
$check($rows[4]['shift']['ends_at'] === '2027-05-01 05:00:00' && $rows[4]['shift']['supervisor_required'],
    'Overnight month boundary or supervisor requirement failed.');
$html = $send('/shift-templates/month?month=2027-04');
$check($html->getStatusCode() === 200 && str_contains($html->getContent(), '5 műszak létrehozása')
    && ! DB::table('shifts')->where('template_id', $template->id)->exists(), 'Demand preview wrote data or failed.');
$fingerprint = $calendar->fingerprint($rows);
$send('/shift-templates/month', 'POST', ['month' => '2027-04', 'fingerprint' => $fingerprint]);
$check(DB::table('shifts')->where('template_id', $template->id)->count() === 5, 'Demand save failed.');
$send('/shift-templates/month', 'POST', ['month' => '2027-04', 'fingerprint' => $fingerprint]);
$check(DB::table('shifts')->where('template_id', $template->id)->count() === 5, 'Repeated generation duplicated shifts.');
$send('/shift-templates/'.$template->id, 'PUT', array_replace($templateInput, ['version' => 0, 'doctor_minimum' => 3]));
$check($calendar->preview($month)[0]['state'] === 'different'
    && (int) DB::table('shifts')->where('template_id', $template->id)->value('doctor_minimum') === 2, 'Editing a template overwrote a saved shift.');
$send('/shift-templates', 'POST', array_replace($templateInput, [
    'label' => 'Óraátállítási próba', 'weekdays' => [7], 'start_time' => '02:30', 'end_time' => '07:00',
]));
$march = collect($calendar->preview(Time::parse('2027-03-01', $zone)));
$check($march->contains(fn ($row) => $row['day'] === '2027-03-28' && $row['state'] === 'clock'), 'DST gap was not flagged.');

$rated = collect([
    21 => (object) ['id' => 21, 'role' => 'doctor', 'supervisor' => 1, 'skills' => Competencies::encode('akut | 8', 'skills')],
    22 => (object) ['id' => 22, 'role' => 'doctor', 'supervisor' => 1, 'skills' => Competencies::encode('akut | 6', 'skills')],
    23 => (object) ['id' => 23, 'role' => 'doctor', 'supervisor' => 1, 'skills' => Competencies::encode('akut | 7', 'skills')],
]);
$typedShift = (object) [
    'starts_at' => '2027-04-04 06:00:00', 'ends_at' => '2027-04-04 18:00:00',
    'doctor_minimum' => 2, 'nurse_minimum' => 0, 'supervisor_required' => false,
    'required_skills' => Competencies::encode('akut | 7 | 2', 'skills', true), 'time_segments' => null,
];
$times = array_fill_keys($rated->keys()->all(), $clock->intervals($typedShift));
$rules = $app->make(RosterRules::class);
$missing = $rules->coverageGaps($typedShift, $rated->only([21, 22]), $times);
$check(isset($missing['Hiányzó kompetencia: akut (legalább 7/10, hiányzik 1/2 fő).']), 'Insufficient level should not count toward the grade quota.');
$check($rules->coverageGaps($typedShift, $rated->only([21, 23]), $times) === [], 'Two qualified people should meet the grade quota.');
$mixed = clone $typedShift;
$mixed->required_skills = Competencies::encode("akut | 6 | 2\nakut | 8 | 1", 'skills', true);
$check($rules->coverageGaps($mixed, $rated->only([21, 22]), $times) === []
    && isset($rules->coverageGaps($mixed, $rated->only([22, 23]), $times)['Hiányzó kompetencia: akut (legalább 8/10, hiányzik 1/1 fő).']),
    'Cumulative grade thresholds should allow one senior and one independently qualified colleague.');
$grade = DB::table('shifts')->insertGetId([
    'label' => 'Szintezett beosztás', 'area' => 'Próba', 'starts_at' => $typedShift->starts_at,
    'ends_at' => $typedShift->ends_at, 'doctor_minimum' => 2, 'nurse_minimum' => 0, 'required_skills' => $typedShift->required_skills,
]);
$ids = [];
foreach ($rated as $id => $doctor) {
    $ids[$id] = DB::table('people')->insertGetId(['name' => 'Szintezett próba '.$id, 'role' => 'doctor', 'skills' => $doctor->skills]);
}
$gradePlan = $planner->propose(Time::parse('2027-04-01', $zone), Time::parse('2027-05-01', $zone), true);
$check($gradePlan[$grade]['add'] === [$ids[21], $ids[23]] && $gradePlan[$grade]['gaps'] === [], 'The planner must prefer qualified levels.');
$check(Competencies::encode([['name' => 'Akut', 'level' => '8', 'count' => '2']], 'skills', true)
    === Competencies::encode('akut | 8 | 2', 'skills', true), 'Structured requirements changed stored values.');
try {
    Competencies::encode('akut | 11 | 2', 'skills', true);
    throw new RuntimeException('Out-of-range level was accepted.');
} catch (\Illuminate\Validation\ValidationException) {}

$context->department = null;
$context->role = null;
$http = fn (string $uri, string $method = 'GET', array $input = []) => $kernel->handle(Request::create($uri, $method, $input));
$admin = User::create(['name' => 'Admin QA', 'email' => 'admin@example.test', 'password' => 'test-password-123']);
$admin->forceFill(['is_superadmin' => true])->save();
Auth::setUser($admin);
foreach (['proba-a' => 'Próba A', 'proba-b' => 'Próba B'] as $slug => $name) {
    $http('/admin/osztalyok', 'POST', compact('slug', 'name'));
}
$a = DB::table('departments')->where('slug', 'proba-a')->first();
$b = DB::table('departments')->where('slug', 'proba-b')->first();
$check($a !== null && $b !== null && $http('/admin/osztalyok')->getStatusCode() === 200, 'Superadmin department management failed.');
$multi = User::create(['name' => 'Közös QA', 'email' => 'multi@example.test', 'password' => 'test-password-123']);
foreach ([$a->id => 'planner', $b->id => 'viewer'] as $id => $role) {
    $http('/admin/osztalyok/'.$id.'/felhasznalok', 'PUT', ['user_id' => $multi->id, 'role' => $role]);
}
$http('/admin/osztalyok/'.$a->id.'/felhasznalok', 'PUT', ['user_id' => $testUser->id, 'role' => 'planner']);
Auth::setUser($multi);
$check($http('/osztalyok/proba-a/people')->getStatusCode() === 200
    && $http('/osztalyok/proba-b/')->getStatusCode() === 200
    && $http('/osztalyok/proba-b/people')->getStatusCode() === 403
    && $http('/admin/osztalyok')->getStatusCode() === 403, 'Membership or viewer privileges failed.');
$http('/osztalyok/proba-a/people', 'POST', ['name' => 'Közös orvos QA', 'role' => 'doctor', 'skills' => 'qa-akut | 8']);
$doctorA = DB::table('people')->where('department_id', $a->id)->first();
$check($doctorA !== null && $doctorA->staff_identity_id !== null, 'Department-scoped person did not receive a shared identity.');
Auth::setUser($admin);
$http('/admin/osztalyok/'.$b->id.'/munkatarsak', 'PUT', ['person_id' => $doctorA->id, 'active' => 1]);
$doctorB = DB::table('people')->where('department_id', $b->id)->first();
$check($doctorB !== null && $doctorB->staff_identity_id === $doctorA->staff_identity_id && $doctorB->skills === '[]', 'Shared doctor must have independent profiles.');
$http('/admin/osztalyok/'.$b->id.'/felhasznalok', 'PUT', ['user_id' => $multi->id, 'role' => 'planner']);
Auth::setUser($multi);
$http('/osztalyok/proba-b/people/'.$doctorB->id.'/skills', 'PUT', ['skills' => 'qa-akut | 8']);
$shiftInput = [
    'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
    'starts_at' => '2027-07-07T08:00', 'ends_at' => '2027-07-07T20:00',
    'skills' => [['name' => 'qa-akut', 'level' => 7, 'count' => 1]],
];
$http('/osztalyok/proba-a/shifts', 'POST', $shiftInput + ['label' => 'Csak A osztály láthatja']);
$http('/osztalyok/proba-b/shifts', 'POST', $shiftInput + ['label' => 'Csak B osztály láthatja']);
$shiftA = DB::table('shifts')->where('department_id', $a->id)->first();
$shiftB = DB::table('shifts')->where('department_id', $b->id)->first();
$check($shiftA !== null && $shiftB !== null, 'Shifts were not stored under their respective departments.');
$http('/osztalyok/proba-a/shifts/'.$shiftA->id.'/assignments', 'PUT', ['version' => 0, 'people' => [$doctorA->id]]);
$check(DB::table('assignments')->where('shift_id', $shiftA->id)->where('person_id', $doctorA->id)->exists(), 'First assignment did not save.');
$http('/osztalyok/proba-b/shifts/'.$shiftB->id.'/assignments', 'PUT', ['version' => 0, 'people' => [$doctorB->id]]);
$check(! DB::table('assignments')->where('shift_id', $shiftB->id)->exists()
    && (int) DB::table('shifts')->where('id', $shiftB->id)->value('version') === 0, 'Cross-department overlap was accepted.');
$previewB = $http('/osztalyok/proba-b/roster/suggestion?view=month&strategy=replan&date=2027-07-07');
$check($previewB->getStatusCode() === 200 && str_contains($previewB->getContent(), 'Hiányzó orvos')
    && ! str_contains($previewB->getContent(), 'Csak A osztály láthatja')
    && ! str_contains($previewB->getContent(), 'Újratervezett hónap mentése tervezetként'), 'Automatic replan exposed or reused a busy shared doctor.');
$check($http('/osztalyok/proba-b/shifts/'.$shiftA->id.'/assignments', 'PUT', ['version' => 1, 'people' => [$doctorB->id]])->getStatusCode() === 404,
    'A foreign shift ID was accepted.');
$onlyA = $http('/osztalyok/proba-a/?view=month&date=2027-07-07');
$check($onlyA->getStatusCode() === 200 && ! str_contains($onlyA->getContent(), 'Csak B osztály láthatja')
    && str_contains($onlyA->getContent(), '/osztalyok/proba-a/shifts/'.$shiftA->id.'/assignments'), 'Roster rendering leaked data or generated an unscoped link.');
Auth::setUser($testUser);
$check($http('/osztalyok/proba-b/')->getStatusCode() === 404
    && $http('/osztalyok/proba-a/')->getStatusCode() === 200
    && ! str_contains($http('/osztalyok')->getContent(), 'Próba B'), 'A non-member could discover another department.');
Auth::setUser($admin);
$http('/admin/osztalyok/'.$b->id.'/felhasznalok', 'PUT', ['user_id' => $multi->id, 'role' => 'revoke']);
Auth::setUser($multi);
$check($http('/osztalyok/proba-b/')->getStatusCode() === 404, 'Revoked membership was still active.');

$manager = User::create(['name' => 'Vezető QA', 'email' => 'manager@example.test', 'password' => 'test-password-123']);
DB::table('department_users')->insert(['department_id' => $sbo->id, 'user_id' => $manager->id, 'role' => 'manager']);
$anchor = DB::table('people')->insertGetId(['name' => 'Rögzített párosítási orvos', 'role' => 'doctor', 'skills' => '[]']);
$workers = [];
foreach (['Sorrendi jelölt', 'Preferált jelölt'] as $name) {
    $workers[] = DB::table('people')->insertGetId(['name' => $name, 'role' => 'nurse', 'skills' => '["qa-párosítás"]']);
}
[$ordinary, $preferredPair] = $workers;
$pairShift = DB::table('shifts')->insertGetId([
    'label' => 'Januári párosítási próba', 'area' => 'Párosítás QA',
    'starts_at' => '2027-01-21 07:00:00', 'ends_at' => '2027-01-21 19:00:00',
    'doctor_minimum' => 1, 'nurse_minimum' => 1, 'required_skills' => '["qa-párosítás"]',
]);
DB::table('assignments')->insert(['shift_id' => $pairShift, 'person_id' => $anchor, 'is_locked' => true]);
Auth::setUser($manager);
$pairPlace = '/osztalyok/sbo/parositasok';
$commonRule = ['first_person_id' => $preferredPair, 'second_person_id' => $anchor, 'starts_on' => '2027-01-21', 'ends_on' => '2027-01-21'];
$secret = 'Bizalmas QA indok';
$http($pairPlace, 'POST', $commonRule + ['kind' => 'prefer', 'reason' => $secret]);
$private = $http($pairPlace);
$check($private->getStatusCode() === 200 && str_contains($private->getContent(), $secret)
    && str_contains($private->headers->get('Cache-Control'), 'no-store'), 'Manager cannot securely read the reason.');
$check(DB::table('pairing_rules')->value('reason') !== $secret, 'Reason stored in plaintext.');
Auth::setUser($admin);
$check($http($pairPlace)->getStatusCode() === 403, 'Superadmin without department manager membership can read pairing reasons.');
Auth::setUser($manager);
$context->department = $sbo;
$january = Time::parse('2027-01-01', $zone);
$preferredPlan = $planner->propose($january, $january->addMonth(), true);
$check(in_array($preferredPair, $preferredPlan[$pairShift]['add'], true)
    && ! in_array($ordinary, $preferredPlan[$pairShift]['add'], true), 'Preference did not break a candidate tie.');
$http($pairPlace, 'POST', $commonRule + ['kind' => 'ban', 'reason' => $secret]);
$context->department = $sbo;
$bannedPlan = $planner->propose($january, $january->addMonth(), true);
$check($bannedPlan[$pairShift]['locked'] === [$anchor] && $bannedPlan[$pairShift]['add'] === [$ordinary], 'Ban did not supersede preference.');
Auth::setUser($testUser);
$check($http($pairPlace)->getStatusCode() === 403, 'Ordinary planner can read confidential rules.');
$plannerView = $http('/osztalyok/sbo/roster/suggestion?view=month&strategy=replan&date=2027-01-21');
$check($plannerView->getStatusCode() === 200 && ! str_contains($plannerView->getContent(), $secret), 'Preview leaked a confidential reason.');
$http('/osztalyok/sbo/shifts/'.$pairShift.'/assignments', 'PUT', ['version' => 0, 'people' => [$anchor, $preferredPair]]);
$check(DB::table('assignments')->where('shift_id', $pairShift)->count() === 1, 'Manual assignment accepted a banned pair or preview saved data.');
$overlapShift = DB::table('shifts')->insertGetId([
    'label' => 'Átfedő párosítási próba', 'area' => 'Párosítás QA',
    'starts_at' => '2027-01-21 10:00:00', 'ends_at' => '2027-01-21 22:00:00',
    'doctor_minimum' => 0, 'nurse_minimum' => 1, 'required_skills' => '[]',
]);
$http('/osztalyok/sbo/shifts/'.$overlapShift.'/assignments', 'PUT', ['version' => 0, 'people' => [$preferredPair]]);
$check(! DB::table('assignments')->where('shift_id', $overlapShift)->exists(), 'Ban failed across overlapping shifts in the same area.');
echo "SBOard smoke OK\n";
