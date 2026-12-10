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
config(['cache.default' => 'array', 'cache.stores.array' => ['driver' => 'array']]);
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
$check(str_contains($send('/?view=week&date=2026-12-31')->getContent(), 'data-presence-empty'),
    'An empty shift must explain how to open the presence editor.');
$send('/shifts/'.$shift->id.'/assignments', 'PUT', ['version' => 0, 'people' => [DB::table('people')->value('id')]]);
$week = $send('/?view=week&date=2026-12-31');
$check($week->getStatusCode() === 200, 'Weekly view failed.');
$emptyAssignments = $send('/?view=month&date=2027-01-02');
$check(str_contains($emptyAssignments->getContent(), 'data-presence-form'), 'Presence editor missing from assigned shift.');

foreach (['Próbaműszak', 'Hiányzó orvos', 'Hiányzó szakdolgozó', 'Hiányzó kompetencia', 'kijelölt felügyelő'] as $label) {
    $check(str_contains($week->getContent(), $label), 'Weekly view missing '.$label);
}
$weeklyHours = $send('/?section=hours&view=week&date=2026-12-31');
foreach (['5:00', '7:00'] as $duration) {
    $check(str_contains($weeklyHours->getContent(), $duration), 'Hours view missing '.$duration);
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
    ->push(['choices' => [['message' => ['content' => '{"slug":"sablonlista-szerkesztese"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"adminisztracio"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"orvosi-apoloi-beosztas-es-napi-tiltas"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"muszakhelyek"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"havi-ugyeleti-matrix"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"excel-import-elonezet"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"muszakon-beluli-valtas"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":null,"answer":"untrusted-provider-text"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"szabalyok"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"profil-es-excel-kod"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"muszakigenyek"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"munkatarsak"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"vezetoi-iranyitopult"}']]]])
    ->push(['choices' => [['message' => ['content' => '{"slug":"havi-jovahagyas"}']]]])]);
$send('/assistant', 'POST', ['question' => 'Hogyan mozgathatok egy műszakot?']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'Forráscikk megnyitása') && str_contains($answer, 'A műszak fogantyúját') && str_contains($answer, 'az oldal újratöltése nélkül') && str_contains($answer, 'A Beosztás menü témái külön oldalon nyílnak meg') && str_contains($answer, 'a Műszakok cím alatt is elérhető') && str_contains($answer, 'a fókusz a használt vezérlőn marad') && str_contains($answer, 'A súgócikk felugró ablakban nyílik meg'), 'The documented answer is missing.');
$check(str_contains($send('/help/tervezo')->getContent(), 'a fókusz a használt vezérlőn marad'), 'Calendar focus guidance is missing from help.');
$send('/assistant', 'POST', ['question' => 'Hogyan számolja a munkaidőkeretet az SBOard?']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'Munkaidőkeret és jogcímenkénti órák') && str_contains($answer, 'A zárónap is a keret része'), 'The updated work-time knowledge is missing.');
$templateHelp = $send('/help/sablonlista-szerkesztese');
$check($templateHelp->getStatusCode() === 200 && str_contains($templateHelp->getContent(), 'Az űrlap közvetlenül a sor alatt nyílik meg.'), 'The template editor help is missing.');
$send('/assistant', 'POST', ['question' => 'Hogyan szerkeszthetek egy műszaksablont a táblázatból?']);
$answer = $send('/assistant')->getContent();
$check(str_contains($answer, 'Az űrlap közvetlenül a sor alatt nyílik meg.')
    && str_contains($answer, '/help/sablonlista-szerkesztese'), 'The assistant did not show the current template editor help.');
$check($send('/help/adminisztracio')->getStatusCode() === 200, 'Admin help failed.');
$send('/assistant', 'POST', ['question' => 'Hol oszthatok ki osztályszerepkört?']);
$adminAnswer = $send('/assistant')->getContent();
$check(str_contains($adminAnswer, '/help/adminisztracio') && str_contains($adminAnswer, 'azonos távolságra'), 'The assistant did not show the current admin help.');
$send('/assistant', 'POST', ['question' => 'Mit jelent a napi műszaktiltás és a jelöletlen monogram?']);
$check(str_contains($send('/assistant')->getContent(), 'jelöletlen monogram'), 'Shift restriction assistant answer is missing.');
$send('/assistant', 'POST', ['question' => 'Hogyan adjak meg műszakvezetői műszakhelyet?']);
$check(str_contains($send('/assistant')->getContent(), '/help/muszakhelyek'), 'Position guidance is missing from the assistant.');
$send('/assistant', 'POST', ['question' => 'Hogyan tölthetem le a havi ügyeleti mátrixot Excelhez?']);
$check(str_contains($send('/assistant')->getContent(), '/help/havi-ugyeleti-matrix'), 'Matrix guidance is missing from the assistant.');
$send('/assistant', 'POST', ['question' => 'Hogyan vehetem át a jóváhagyott Excel-csomagot?']);
$importAnswer = $send('/assistant')->getContent();
$check(str_contains($importAnswer, 'A Célműszakok előnézete ideiglenesen') && str_contains($importAnswer, 'Átvételi csomag ellenőrzése'),
    'Import transfer guidance is missing from the assistant.');
$send('/assistant', 'POST', ['question' => 'Hogyan adjak meg műszakon belüli váltást és jelenlétet?']);
$check(str_contains($send('/assistant')->getContent(), 'A Jelenlét és jogcím gomb felugró ablakot nyit.'), 'Handoff guidance is missing from the assistant.');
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
$templateInput['positions'] = [['label' => 'Pénteki műszakvezető', 'qualification' => 'supervisor', 'count' => 1, 'level' => 1]];
$send('/shift-templates', 'POST', $templateInput);
$template = DB::table('shift_templates')->first();
$check($template !== null && $send('/shift-templates?month=2027-04')->getStatusCode() === 200, 'Weekly template save or rendering failed.');
$check(str_contains($send('/shift-templates?month=2027-04')->getContent(), 'Pénteki műszakvezető'),
    'The template list does not show saved named positions.');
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
$generatedPositions = DB::table('shifts')->where('template_id', $template->id)->value('required_positions');
$check(\App\Services\ShiftPositions::read($generatedPositions)[0]['label'] === 'Pénteki műszakvezető', 'Generated shifts lost named positions.');
$send('/shift-templates/month', 'POST', ['month' => '2027-04', 'fingerprint' => $fingerprint]);
$check(DB::table('shifts')->where('template_id', $template->id)->count() === 5, 'Repeated generation duplicated shifts.');
$templateSave = $send('/shift-templates/'.$template->id, 'PUT', array_replace($templateInput, ['version' => 0, 'doctor_minimum' => 3]));
$check(str_ends_with($templateSave->headers->get('Location') ?? '', '/shift-templates?month=2027-04'), 'Template save lost the selected month.');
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
$check(str_contains($http('/admin/szerepkorok')->getContent(), 'Szerepkörök és műveletek')
    && $http('/admin/felhasznalok')->getStatusCode() === 200, 'Admin menu pages failed.');
$multi = User::create(['name' => 'Közös QA', 'email' => 'multi@example.test', 'password' => 'test-password-123']);
foreach ([$a->id => 'planner', $b->id => 'planner'] as $id => $role) {
    $http('/admin/osztalyok/'.$id.'/felhasznalok', 'PUT', ['user_id' => $multi->id, 'role' => $role]);
}
$http('/admin/osztalyok/'.$a->id.'/felhasznalok', 'PUT', ['user_id' => $testUser->id, 'role' => 'planner']);
$http('/admin/tagsagok', 'POST', ['department_id' => $b->id, 'user_id' => $multi->id, 'role' => 'viewer']);
$check(DB::table('department_users')->where('department_id', $b->id)->where('user_id', $multi->id)->value('role') === 'viewer', 'Admin membership form failed.');
$departmentEdit = $http('/admin/osztalyok?department='.$b->id.'&access='.$multi->id);
$check($departmentEdit->getStatusCode() === 200 && str_contains($departmentEdit->getContent(), 'Közös QA hozzáférésének módosítása'), 'Inline membership edit did not open.');
$check($http('/admin/osztalyok?department='.$b->id.'&access='.$testUser->id)->getStatusCode() === 404, 'Unrelated member was editable.');
$revokeResponse = $http('/admin/osztalyok/'.$b->id.'/felhasznalok', 'PUT', ['user_id' => $multi->id, 'role' => 'revoke', 'from_department' => 1]);
$check(str_ends_with($revokeResponse->headers->get('Location') ?? '', '#osztaly-'.$b->id)
    && ! DB::table('department_users')->where('department_id', $b->id)->where('user_id', $multi->id)->exists(),
    'Inline revoke did not return to the department.');
$http('/admin/tagsagok', 'POST', ['department_id' => $b->id, 'user_id' => $multi->id, 'role' => 'viewer']);
Auth::setUser($multi);
$check($http('/admin/felhasznalok')->getStatusCode() === 403 && $http('/admin/szerepkorok')->getStatusCode() === 403
    && $http('/admin/tagsagok', 'POST', ['department_id' => $b->id, 'user_id' => $multi->id, 'role' => 'manager'])->getStatusCode() === 403,
    'Non-admin reached restricted administration operations.');
$check($http('/osztalyok/proba-a/people')->getStatusCode() === 200
    && $http('/osztalyok/proba-b/')->isRedirect()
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
$scopeDate = '2027-06-15';
$targetDoctor = DB::table('people')->insertGetId(['name' => 'Tiltási próbaorvos', 'role' => 'doctor', 'skills' => '["qa-tiltás"]']);
$lead = User::create(['name' => 'Vezető orvos próba', 'email' => 'medical-lead@example.test', 'password' => 'test-password-123']);
DB::table('department_users')->insert(['department_id' => $sbo->id, 'user_id' => $lead->id, 'role' => 'medical_lead']);
Auth::setUser($lead);
$medicalPage = $send('/?section=medical&view=month&date='.$scopeDate);
$nursingPage = $send('/?section=nursing&view=month&date='.$scopeDate);
$check($medicalPage->getStatusCode() === 200 && str_contains($medicalPage->getContent(), 'id="roster-medical"')
    && ! str_contains($medicalPage->getContent(), 'id="roster-nursing"')
    && ! str_contains($medicalPage->getContent(), 'data-calendar-period-content')
    && str_contains($nursingPage->getContent(), 'id="roster-nursing"')
    && ! str_contains($nursingPage->getContent(), 'id="roster-medical"'), 'Team routes should render only their selected table.');
$check($send('/roster/suggestion?view=month&group=nursing&date='.$scopeDate)->getStatusCode() === 403, 'Medical lead can plan nursing.');
$check($send('/absences', 'POST', ['person_id' => $ordinary, 'blocked_on' => $scopeDate, 'shift_scope' => 'all'])->getStatusCode() === 403,
    'Medical lead can block nursing staff.');
$send('/absences', 'POST', ['person_id' => $targetDoctor, 'blocked_on' => $scopeDate, 'shift_scope' => 'day']);
$absence = DB::table('absences')->where('person_id', $targetDoctor)->first();
$check($absence !== null && $absence->shift_scope === 'day' && $absence->credit_minutes === 0, 'Daily block was not stored.');
$dayShift = DB::table('shifts')->insertGetId([
    'label' => 'Nappali tiltási próba', 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 1,
    'starts_at' => '2027-06-15 06:00:00', 'ends_at' => '2027-06-15 18:00:00', 'required_skills' => '["qa-tiltás"]',
]);
$nightShift = DB::table('shifts')->insertGetId([
    'label' => 'Éjszakai tiltási próba', 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 1, 'night' => true,
    'starts_at' => '2027-06-15 18:00:00', 'ends_at' => '2027-06-16 06:00:00', 'required_skills' => '["qa-tiltás"]',
]);
DB::table('assignments')->insert(['shift_id' => $dayShift, 'person_id' => $ordinary]);
$scopeStart = Time::parse('2027-06-01', $zone);
$scopedPlan = $planner->propose($scopeStart, $scopeStart->addMonth(), true, 'medical');
$check(! in_array($targetDoctor, $scopedPlan[$dayShift]['add'], true)
    && in_array($targetDoctor, $scopedPlan[$nightShift]['add'], true)
    && in_array($ordinary, $scopedPlan[$dayShift]['after'], true), 'Scoped replan ignored a daily block or changed nursing.');
$nightBlock = (object) ((array) $absence);
$nightBlock->shift_scope = 'night';
$dayRecord = DB::table('shifts')->find($dayShift);
$nightRecord = DB::table('shifts')->find($nightShift);
$check(! RosterRules::blocksShift($nightBlock, $dayRecord) && RosterRules::blocksShift($nightBlock, $nightRecord),
    'Night restriction did not use shift type.');
$nightBlock->shift_scope = 'all';
$check(RosterRules::blocksShift($nightBlock, $dayRecord) && RosterRules::blocksShift($nightBlock, $nightRecord),
    'Full-day restriction did not block both shift types.');
$nightRecord->starts_at = '2027-06-14 18:00:00';
$nightRecord->ends_at = '2027-06-15 06:00:00';
$check(! RosterRules::blocksShift($nightBlock, $nightRecord), 'Daily restriction covered a shift starting the previous night.');
$check($send('/shifts/'.$dayShift.'/assignments', 'PUT', ['version' => 0, 'people' => [$ordinary]])->getStatusCode() === 403,
    'Medical lead can manually assign nursing.');
$send('/shifts/'.$dayShift.'/assignments', 'PUT', ['version' => 0, 'people' => []]);
$check(DB::table('assignments')->where('shift_id', $dayShift)->where('person_id', $ordinary)->exists(),
    'Medical lead removed a nursing assignment by omission.');
$helpPage = $send('/help/orvosi-apoloi-beosztas-es-napi-tiltas');
$check($helpPage->getStatusCode() === 200 && str_contains($helpPage->getContent(), 'jelöletlen monogram'), 'Shift restriction help is missing.');
Auth::setUser($testUser);
$positionRules = [
    ['label' => 'QA Átvevős', 'qualification' => 'medical', 'count' => 1, 'skill' => 'QA átvétel', 'level' => 6],
    ['label' => 'QA Műszakvezető', 'qualification' => 'supervisor', 'count' => 1, 'skill' => 'QA átvétel', 'level' => 8],
];
$teamSkill = '[{"name":"qa átvétel","level":8}]';
$leadDoctor = DB::table('people')->insertGetId(['name' => 'QA felügyelő', 'role' => 'doctor', 'skills' => $teamSkill, 'supervisor' => true]);
$secondDoctor = DB::table('people')->insertGetId(['name' => 'QA átvevő', 'role' => 'doctor', 'skills' => $teamSkill]);
$positionShift = DB::table('shifts')->insertGetId([
    'label' => 'Műszakhely QA', 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
    'starts_at' => '2027-07-07 06:00:00', 'ends_at' => '2027-07-07 18:00:00', 'required_skills' => '[]',
    'required_positions' => \App\Services\ShiftPositions::encode($positionRules),
]);
DB::table('assignments')->insert(['shift_id' => $positionShift, 'person_id' => $leadDoctor, 'is_locked' => true]);
$positionPage = $send('/?view=month&date=2027-07-07');
$check($positionPage->getStatusCode() === 200 && str_contains($positionPage->getContent(), 'Betöltetlen műszakhely:'),
    'A single doctor incorrectly covered two named positions.');
$positionMonth = Time::parse('2027-07-01', $zone);
$positionPlan = $planner->propose($positionMonth, $positionMonth->addMonth(), true, 'medical')[$positionShift];
$check($positionPlan['locked'] === [$leadDoctor] && $positionPlan['add'] === [$secondDoctor] && $positionPlan['gaps'] === [],
    'Planner did not fill named positions with distinct qualified people.');
$positionMatch = $positionPlan['positions'][0]['matches'];
$check($positionMatch[0]['people'] === [$secondDoctor] && $positionMatch[1]['people'] === [$leadDoctor],
    'Matching did not free the supervisor for the more restrictive position.');
$check($send('/help/muszakhelyek')->getStatusCode() === 200, 'Named positions help is missing.');
DB::table('people')->where('id', $leadDoctor)->update(['name' => '=QA felügyelő']);
$matrix = $send('/roster/matrix?month=2027-07');
$check($matrix->getStatusCode() === 200 && substr_count($matrix->getContent(), '<time datetime=') === 31
    && str_contains($matrix->getContent(), 'QA Műszakvezető') && str_contains($matrix->getContent(), 'Üres hely')
    && str_contains($matrix->getContent(), 'Havi összesítés'), 'July matrix omitted named positions, gaps, or monthly totals.');
$csv = $send('/roster/matrix?month=2027-07&format=csv');
ob_start();
$csv->sendContent();
$csvText = ob_get_clean();
$check($csv->getStatusCode() === 200 && str_starts_with($csvText, "\xEF\xBB\xBF")
    && str_contains($csvText, "'=QA felügyelő") && substr_count($csvText, "\r\n") === 32,
    'CSV export lost rows or failed to escape spreadsheet formulas.');
$viewOnly = User::create(['name' => 'Mátrix olvasó', 'email' => 'matrix-viewer@example.test', 'password' => 'test-password-123']);
DB::table('department_users')->insert(['department_id' => $sbo->id, 'user_id' => $viewOnly->id, 'role' => 'viewer']);
Auth::setUser($viewOnly);
$readOnlyMatrix = $send('/roster/matrix?month=2027-06');
$check($readOnlyMatrix->isRedirect() && str_contains($readOnlyMatrix->headers->get('Location'), 'kozzetett-beosztas?month=2027-06'),
    'Read-only user could see the working matrix.');
$viewerRoster = $send('/?view=month&date=2027-01-01');
$check($viewerRoster->isRedirect() && str_contains($viewerRoster->headers->get('Location'), 'kozzetett-beosztas?month=2027-01')
    && str_contains($send('/kozzetett-beosztas?month=2027-01')->getContent(), 'még nincs közzétett beosztás'),
    'Viewer roster navigation did not lead to the published month.');
$check($http('/osztalyok/'.$b->slug.'/roster/matrix?month=2027-06&format=csv')->getStatusCode() === 404,
    'Matrix export bypassed department membership.');
Auth::setUser($testUser);
$check($send('/help/havi-ugyeleti-matrix')->getStatusCode() === 200, 'Matrix help is missing.');
if (class_exists(ZipArchive::class) && function_exists('simplexml_load_string')) {
    $fixture = tempnam(sys_get_temp_dir(), 'sboard-xlsx-');
    try {
        $xlsx = new ZipArchive;
        $check($xlsx->open($fixture, ZipArchive::OVERWRITE) === true, 'Unable to open temporary XLSX fixture.');
        $xlsx->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="2027. Január" r:id="rId1"/></sheets></workbook>');
        $xlsx->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $inline = fn ($address, $value) => '<c r="'.$address.'" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1).'</t></is></c>';
        $rows = '<row r="2">'.$inline('O2', 'QA').$inline('P2', 'QA átvevő').'</row>'
            .'<row r="3">'.$inline('C3', '08h - 20h').$inline('G3', '11h - 23h').$inline('I3', '16h - 20h').$inline('J3', 'Éjszaka 20h - 08h').'</row>'
            .'<row r="4">'.$inline('C4', 'Műszakvezető').$inline('D4', 'Szakorvos(átv)').$inline('J4', 'Műszakvezető').$inline('M4', 'Távol').'</row>';
        for ($day = 1; $day <= 31; $day++) {
            $r = $day + 4;
            $rows .= '<row r="'.$r.'">'.$inline('A'.$r, $day.'.0')
                .($day === 1 ? $inline('D5', 'QA').$inline('E5', 'NINCS').$inline('M5', 'qa-n') : '')
                .($day === 2 ? $inline('M6', 'QA-é').$inline('D6', 'QA/XX 08-16') : '').($day === 3 ? $inline('M7', 'QA') : '').'</row>';
        }
        $xlsx->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>');
        $xlsx->close();
        $context->department = $sbo;
        $before = [DB::table('assignments')->count(), DB::table('absences')->count(), DB::table('people')->count()];
        $importPreview = app(\App\Services\RosterImportPreview::class)->build($fixture, Time::parse('2027-01-01', $zone));
        $check(count($importPreview['assignments']) === 1 && $importPreview['assignments'][0]['person'] === $secondDoctor
            && array_column($importPreview['absences'], 'scope') === ['day', 'night', 'all']
            && isset($importPreview['questions']['D5'], $importPreview['questions']['E5']), 'Import missed assignments, absences or clarification cells.');
        $check(isset($importPreview['reconciliation']['nincs']['cells']['E5']), 'Unknown monogram not offered for reconciliation.');
        $previewWithMapping = app(\App\Services\RosterImportPreview::class)->build($fixture, Time::parse('2027-01-01', $zone), ['NINCS' => $secondDoctor]);
        $check(count($previewWithMapping['assignments']) === 2 && $previewWithMapping['assignments'][1]['manual']
            && $previewWithMapping['assignments'][1]['person'] === $secondDoctor
            && str_contains(implode(' ', $previewWithMapping['questions']['E5']), 'Távol jelölésbe ütközik')
            && $previewWithMapping['reconciliation']['nincs']['selected'] === $secondDoctor,
            'Mapped monogram did not update assignments or detect a block under a different monogram.');
        try {
            app(\App\Services\RosterImportPreview::class)->build($fixture, Time::parse('2027-01-01', $zone), ['NINCS' => PHP_INT_MAX]);
            throw new RuntimeException('An unavailable person was accepted as an Excel match.');
        } catch (UnexpectedValueException $failure) {
            $check(str_contains($failure->getMessage(), 'aktív munkatársat'), 'Unexpected rejection for invalid mapping.');
        }
        $check($importPreview['splitCandidates']['D6']['compound'] && isset($importPreview['questions']['D6']),
            'Complex input did not stay visible for handoff editing.');
        $importer = app(\App\Services\RosterImportPreview::class);
        $january = Time::parse('2027-01-01', $zone);
        $parts = [
            ['person' => $secondDoctor, 'from' => '2027-01-02T08:00', 'until' => '2027-01-02T16:00'],
            ['person' => $leadDoctor, 'from' => '2027-01-02T17:00', 'until' => '2027-01-02T20:00'],
        ];
        $split = $importer->build($fixture, $january, [], ['D6' => $parts]);
        $check(count($split['assignments']) === 3 && str_contains(implode(' ', $split['questions']['D6']), 'Rés a váltásnál: 01.02. 16:00–01.02. 17:00'),
            'Handoff preview omitted the gap or parsed the source cell a second time.');
        $parts[1]['from'] = '2027-01-02T15:00';
        $overlap = $importer->build($fixture, $january, [], ['D6' => $parts]);
        $check(str_contains(implode(' ', $overlap['questions']['D6']), 'Átfedés a váltásnál: 01.02. 15:00–01.02. 16:00'),
            'Handoff preview omitted the overlap.');
        $parts[1]['from'] = '2027-01-02T16:00';
        $joined = $importer->build($fixture, $january, [], ['D6' => $parts]);
        $check(! isset($joined['questions']['D6']), 'Adjacent periods should cover a full position without warnings.');
        $shiftsBeforePreview = DB::table('shifts')->count();
        $targetPreview = app(\App\Services\ImportTargetPreview::class)->build($january, $joined);
        $check(count($targetPreview['targets']) === 62 && collect($targetPreview['targets'])->every(fn ($target) =>
            in_array($target['label'], ['Nappali műszak', 'Éjszakai műszak'], true))
            && count($targetPreview['evaluation']) === 4 && DB::table('shifts')->count() === $shiftsBeforePreview,
            'Target preview generated incorrect daily shifts, missed rows, or wrote shifts.');
        $check(\App\Services\ImportShiftHandoff::bounds('2027-01-31', '20:00–08:00') === ['2027-01-31T20:00', '2027-02-01T08:00'],
            'Overnight handoff did not carry its end date into the next month.');
        DB::table('shifts')->insert([
            'label' => 'Import döntési próba', 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
            'starts_at' => '2027-01-02 07:00:00', 'ends_at' => '2027-01-02 19:00:00', 'required_skills' => '[]',
        ]);
        $reviewPreview = $importer->build($fixture, $january, ['nincs' => $secondDoctor], ['D6' => $parts]);
        $reviewComparison = collect(app(\App\Services\ImportRosterComparison::class)->compare($january, $reviewPreview));
        $reviewKey = $reviewComparison->firstWhere('cell', 'D6')['review_key'];
        $check(is_string($reviewKey) && $reviewComparison->firstWhere('cell', 'D5')['review_key'] === null,
            'Only new or changed comparison rows may be selected.');
        $draftInput = ['review_data' => json_encode([$reviewKey], JSON_THROW_ON_ERROR), 'month' => '2027-01', 'intent' => 'save', 'draft_version' => '0',
            'mapping' => ['nincs' => $secondDoctor], 'split_data' => json_encode(['D6' => $parts], JSON_THROW_ON_ERROR)];
        $draftResponse = $kernel->handle(Request::create('/osztalyok/sbo/roster/import-preview', 'POST', $draftInput, [],
            ['workbook' => new \Illuminate\Http\UploadedFile($fixture, 'januar.xlsx', null, null, true)]));
        $check($draftResponse->getStatusCode() === 200 && str_contains($draftResponse->getContent(), 'Piszkozat mentve.'),
            'The import endpoint could not save a draft.');
        $storedDraft = DB::table('roster_import_drafts')->first();
        $check($storedDraft !== null && !str_contains($storedDraft->payload, 'QA átvevő'), 'Draft source was stored as plaintext.');
        $restored = $send('/roster/import-preview?month=2027-01');
        $check($restored->getStatusCode() === 200 && str_contains($restored->getContent(), 'Mentett piszkozat megnyitva.')
            && str_contains($restored->getContent(), 'D6 · Felbontás szerkesztése') && str_contains($restored->getContent(), 'Kézzel hozzárendelve')
            && str_contains($restored->getContent(), 'Összevetés az SBOard-beosztással')
            && str_contains($restored->getContent(), 'Kijelölve: 1')
            && str_contains($restored->getContent(), 'Tisztázandó adatok'), 'Saved mappings, handoffs or review did not reopen.');
        $updatedDraft = $send('/roster/import-preview', 'POST', array_replace($draftInput, ['draft_source' => '1', 'draft_version' => '1', 'mapping' => []]));
        $check($updatedDraft->getStatusCode() === 200 && (int) DB::table('roster_import_drafts')->value('version') === 2,
            'Draft update required the workbook to be uploaded again.');
        $changedParts = $parts;
        $changedParts[0]['until'] = '2027-01-02T15:00';
        $changedReview = $send('/roster/import-preview', 'POST', array_replace($draftInput, [
            'intent' => null, 'draft_source' => '1', 'draft_version' => '2',
            'split_data' => json_encode(['D6' => $changedParts], JSON_THROW_ON_ERROR),
        ]));
        $check($changedReview->getStatusCode() === 200 && str_contains($changedReview->getContent(), 'Kijelölve: 0')
            && str_contains($changedReview->getContent(), '1 korábbi kijelölést újra ellenőrizni kell'),
            'A changed proposal retained a stale acceptance.');
        $staleDraft = $send('/roster/import-preview', 'POST', array_replace($draftInput, ['draft_source' => '1', 'draft_version' => '1']));
        $check($staleDraft->getStatusCode() === 422 && (int) DB::table('roster_import_drafts')->value('version') === 2,
            'An older draft revision overwrote the current one.');
        Auth::setUser($manager);
        $check(!str_contains($send('/roster/import-preview?month=2027-01')->getContent(), 'data-import-summary'),
            'A different planner could open the private draft.');
        Auth::setUser($testUser);
        $context->people()->where('id', $secondDoctor)->update(\App\Services\StaffImportCode::fields(['import_code' => 'NINCS']));
        $viaCode = $importer->build($fixture, $january);
        $check($viaCode['assignments'][1]['person'] === $secondDoctor && $viaCode['assignments'][1]['byCode']
            && ! isset($viaCode['reconciliation']['nincs']), 'Excel code did not match a worker without a legend entry.');
        $context->people()->where('id', $leadDoctor)->update(\App\Services\StaffImportCode::fields(['import_code' => 'qa']));
        $contradiction = $importer->build($fixture, $january);
        $check(isset($contradiction['questions']['D5']) && $contradiction['assignments'][0]['person'] === null
            && str_contains(implode(' ', $contradiction['questions']['D5']), 'névjegyzéke eltér'), 'Conflicting Excel code and name resolved automatically.');
        $check($before === [DB::table('assignments')->count(), DB::table('absences')->count(), DB::table('people')->count()],
            'Import preview or draft save wrote roster data.');
        DB::beginTransaction();
        try {
            $drafts = app(\App\Services\RosterImportDrafts::class);
            $payload = $drafts->read($drafts->query($testUser->id, '2027-01-01')->first());
            unset($payload['cells']['M5']);
            $payload['mapping']['qa'] = $secondDoctor;
            $drafts->save($testUser->id, '2027-01-01', 2, $payload);
            $transfer = app(\App\Services\RosterImportTransfer::class);
            $options = $transfer->prepare($testUser->id, $january, [])['options'];
            $key = array_search(true, array_map(fn ($label) => str_starts_with($label, 'D5 ·'), $options['assignments']), true);
            $check(is_string($key), 'The isolated import has no selectable D5 assignment.');
            $chosen = ['targets' => [-11], 'assignments' => [$key]];
            $checked = $send('/roster/import-transfer/check', 'POST', ['month' => '2027-01', 'chosen' => $chosen]);
            preg_match('/name="confirmation" value="([^"]+)"/', $checked->getContent(), $token);
            $check($checked->getStatusCode() === 200 && isset($token[1]) && DB::table('roster_import_transfers')->count() === 0,
                'Import approval preview did not issue confirmation without writing: '.json_encode($transfer->prepare($testUser->id, $january, $chosen)['blockers'], JSON_UNESCAPED_UNICODE));
            $confirmation = ['month' => '2027-01', 'confirmation' => html_entity_decode($token[1]), 'confirmed' => '1'];
            $drafts->save($testUser->id, '2027-01-01', 3, $payload);
            $send('/roster/import-transfer/commit', 'POST', $confirmation);
            $check(DB::table('roster_import_transfers')->count() === 0 && DB::table('assignments')->count() === $before[0], 'Stale approval wrote a transfer.');
            $checked = $send('/roster/import-transfer/check', 'POST', ['month' => '2027-01', 'chosen' => $chosen]);
            preg_match('/name="confirmation" value="([^"]+)"/', $checked->getContent(), $token);
            $check(isset($token[1]), 'Fresh selection did not issue a confirmation.');
            $confirmation['confirmation'] = html_entity_decode($token[1]);
            $send('/roster/import-transfer/commit', 'POST', $confirmation);
            $record = DB::table('roster_import_transfers')->first();
            $check($record !== null && (int) $record->user_id === (int) $testUser->id && (int) $record->draft_version === 4,
                'Confirmed isolated import did not produce an audit record.');
            $audit = json_decode($record->operations, true, flags: JSON_THROW_ON_ERROR);
            $check(DB::table('assignments')->where(['shift_id' => $audit['created_targets'][-11], 'person_id' => $secondDoctor, 'is_locked' => true])->exists(),
                'Confirmed import did not preserve the position assignment.');
            $send('/roster/import-transfer/commit', 'POST', $confirmation);
            $check(DB::table('roster_import_transfers')->count() === 1 && DB::table('assignments')->count() === $before[0] + 1,
                'An already used confirmation duplicated the import.');
        } finally {
            DB::rollBack();
        }
    } finally {
        unlink($fixture);
    }
}
$importHelp = $send('/help/excel-import-elonezet');
$check($importHelp->getStatusCode() === 200 && str_contains($importHelp->getContent(), 'Átvételi naplóban'),
    'Import transfer help is missing.');
$check($send('/roster/import-preview?month=2027-01')->getStatusCode() === 200, 'Import preview upload page is missing.');
$handoffShift = DB::table('shifts')->insertGetId([
    'label' => 'QA napközi váltás', 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
    'starts_at' => '2027-08-03 06:00:00', 'ends_at' => '2027-08-03 18:00:00',
    'required_skills' => '[]', 'required_positions' => \App\Services\ShiftPositions::encode([$positionRules[0]]),
]);
DB::table('assignments')->insert([
    ['shift_id' => $handoffShift, 'person_id' => $leadDoctor],
    ['shift_id' => $handoffShift, 'person_id' => $secondDoctor],
]);
$presence = fn ($person) => '/shifts/'.$handoffShift.'/assignments/'.$person.'/presence';
$send($presence($leadDoctor), 'PUT', [
    'version' => 0, 'position_label' => 'QA Átvevős', 'presence_from' => '2027-08-03T08:00', 'presence_until' => '2027-08-03T16:00',
]);
$send($presence($secondDoctor), 'PUT', [
    'version' => 1, 'position_label' => 'QA Átvevős', 'presence_from' => '2027-08-03T17:00', 'presence_until' => '2027-08-03T20:00',
]);
$august = Time::parse('2027-08-01', $zone);
$staff = $context->people()->get()->keyBy('id');
[, , $handoffIssues] = app(RosterRules::class)->inspect($august, $august->addMonth(), $staff);
$check(collect($handoffIssues[$handoffShift] ?? [])->contains(fn ($issue) => str_contains($issue, '16:00–08.03. 17:00') && str_contains($issue, 'Betöltetlen műszakhely')),
    'A gap between handoffs did not produce an exact coverage warning.');
$send($presence($secondDoctor), 'PUT', [
    'version' => 2, 'position_label' => 'QA Átvevős', 'presence_from' => '2027-08-03T16:00', 'presence_until' => '2027-08-03T20:00',
]);
$report = app(WorkTime::class)->summarize($august, $august->addMonth());
$check($report[$leadDoctor]['work'] === 480 && $report[$secondDoctor]['work'] === 240, 'Handoff did not use each individual presence window for hours.');
$handoffPlan = $planner->propose($august, $august->addMonth(), true)[$handoffShift];
$check(count($handoffPlan['locked']) === 2 && $handoffPlan['add'] === [] && $handoffPlan['remove'] === [] && $handoffPlan['gaps'] === [],
    'Planner changed fixed handoffs or failed to cover a continuous seat.');
$check($handoffPlan['positions'][0]['matches'][0]['people'] === [$leadDoctor]
    && $handoffPlan['positions'][1]['matches'][0]['people'] === [$secondDoctor], 'Assigned workers were not retained across handoff intervals.');
$send('/shifts/'.$handoffShift.'/assignments/'.$secondDoctor.'/segments', 'PUT', [
    'version' => 3, 'segments' => [['code' => 'regular_duty', 'minutes' => 240]],
]);
$check(DB::table('assignments')->where('shift_id', $handoffShift)->where('person_id', $secondDoctor)->value('time_segments') !== null,
    'Payroll segments still require the entire shift duration instead of presence.');
$augustMatrix = $send('/roster/matrix?month=2027-08');
$check($augustMatrix->getStatusCode() === 200 && str_contains($augustMatrix->getContent(), '16:00–08.03. 20:00'), 'Handoff missing from monthly matrix.');
$check($send('/help/muszakon-beluli-valtas')->getStatusCode() === 200, 'Handoff guide is missing.');
DB::table('people')->where('id', $leadDoctor)->update(['minimum_hours' => 8, 'maximum_hours' => 8]);
DB::table('people')->where('id', $secondDoctor)->update(['maximum_hours' => 3]);
$monthlyHours = $send('/?section=hours&view=month&date=2027-08-03')->getContent();
foreach ([
    'hours-badge--critical">Minimum alatt',
    'hours-badge--covered">Minimum elérve',
    'hours-badge--warning">Maximum felett',
    'hours-badge--neutral">Nincs óracél',
] as $expectedBadge) {
    $check(str_contains($monthlyHours, $expectedBadge), 'Missing monthly-hours badge: '.$expectedBadge);
}
$check(str_contains($send('/help/szabalyok')->getContent(), 'zöld Minimum elérve'), 'Monthly-hours help did not render.');
$rulesPopup = $kernel->handle(Request::create('/osztalyok/sbo/help/szabalyok', 'GET', server: ['HTTP_ACCEPT' => 'application/json']));
$rulesArticle = json_decode($rulesPopup->getContent(), true);
$check($rulesPopup->getStatusCode() === 200 && is_string($rulesArticle['title'] ?? null)
    && str_contains(implode(' ', $rulesArticle['paragraphs'] ?? []), 'zöld Minimum elérve')
    && $rulesPopup->headers->has('Vary'), 'The rules dialog did not receive the documented article.');
Auth::setUser($lead);
$send('/assistant', 'POST', ['question' => 'Mit jeleznek a havi órák színes címkéi?']);
$hoursAnswer = $send('/assistant')->getContent();
$check(str_contains($hoursAnswer, 'alapból 25 munkatársat mutat') && str_contains($hoursAnswer, 'zöld Minimum elérve'), 'Monthly-hours assistant guidance is missing.');
$compareBefore = [DB::table('assignments')->count(), DB::table('absences')->count()];
$source = ['date' => '2027-08-03', 'time' => '08:00–20:00', 'position' => 'QA Átvevős'];
$previewRows = [
    $source + ['cell' => 'C7', 'person' => $leadDoctor, 'profile' => 'QA felügyelő', 'bounds' => ['2027-08-03T08:00', '2027-08-03T16:00']],
    $source + ['cell' => 'D7', 'person' => $secondDoctor, 'profile' => 'QA átvevő', 'bounds' => ['2027-08-03T17:00', '2027-08-03T20:00']],
    ['position' => 'QA segítő'] + $source + ['cell' => 'E7', 'person' => $ordinary, 'profile' => 'QA segítő'],
    $source + ['cell' => 'F7', 'person' => null, 'profile' => null],
];
$splitCandidates = array_fill_keys(['C7', 'D7', 'E7', 'F7'], ['bounds' => ['2027-08-03T08:00', '2027-08-03T20:00']]);
$comparison = app(\App\Services\ImportRosterComparison::class)->compare($august, [
    'assignments' => $previewRows, 'splitCandidates' => $splitCandidates, 'questions' => [],
]);
$check(array_column($comparison, 'state') === ['same', 'change', 'new', 'pending']
    && str_contains(implode(' ', $comparison[1]['conflicts']), 'védett')
    && $comparison[0]['shift'] === $handoffShift, 'Import diff missed existing, changed, new or unresolved rows.');
$check($compareBefore === [DB::table('assignments')->count(), DB::table('absences')->count()], 'Import comparison changed roster data.');
Auth::setUser($testUser);
$september = Time::parse('2027-09-01', $zone);
$entries = [];
$candidates = [];
foreach ([
    ['D5', '2027-09-01', '08:00–20:00', 'Átvevős szakorvos', $leadDoctor],
    ['G5', '2027-09-01', '11:00–23:00', 'Szakorvos', $leadDoctor],
    ['D6', '2027-09-02', '08:00–20:00', 'Átvevős szakorvos', $secondDoctor],
] as [$cell, $date, $time, $position, $person]) {
    $bounds = \App\Services\ImportShiftHandoff::bounds($date, $time);
    $candidates[$cell] = compact('bounds');
    $entries[] = compact('cell', 'date', 'time', 'position', 'person') + ['profile' => 'Teszt'];
    DB::table('shifts')->insert([
        'label' => 'Végső ellenőrzés '.$cell, 'area' => 'QA', 'doctor_minimum' => 1, 'nurse_minimum' => 0,
        'starts_at' => Time::parse($bounds[0], $zone)->utc()->toDateTimeString(),
        'ends_at' => Time::parse($bounds[1], $zone)->utc()->toDateTimeString(), 'required_skills' => '[]',
    ]);
}
DB::table('people')->whereIn('id', [$leadDoctor, $secondDoctor])->update(['maximum_hours' => null]);
$finalPreview = ['assignments' => $entries, 'splitCandidates' => $candidates, 'questions' => [], 'absences' => [], 'appliedSplits' => []];
$finalPreview['comparison'] = app(\App\Services\ImportRosterComparison::class)->compare($september, $finalPreview);
$finalPreview['review']['selected'] = array_column($finalPreview['comparison'], 'review_key');
$final = app(\App\Services\ImportFinalReview::class);
$days = $final->inspect($september, $finalPreview);
$check(count($days) === 3 && str_contains(implode(' ', $days[0]['blockers']), 'átfedő műszakok')
    && str_contains(implode(' ', $days[1]['blockers']), 'átfedő műszakok')
    && $days[2]['blockers'] === [], 'Joint review failed to block colliding selections or blocked an unrelated selection.');
$finalPreview['review']['selected'] = [$finalPreview['comparison'][0]['review_key']];
$solo = $final->inspect($september, $finalPreview);
$check(count($solo) === 1 && $solo[0]['blockers'] === [], 'An unselected Excel row blocked an otherwise valid selected row.');
$check($compareBefore === [DB::table('assignments')->count(), DB::table('absences')->count()], 'Final review changed roster data.');
Auth::setUser($testUser);
$editProfile = $send('/people/'.$skillsPerson.'/edit');
$peopleList = $send('/people')->getContent();
$check(str_contains($peopleList, '>Szerkesztés</a>') && !str_contains($peopleList, '>Profil szerkesztése</a>'), 'Staff list does not use the concise action label.');
$check($editProfile->getStatusCode() === 200 && str_contains($editProfile->getContent(), 'Excel-kód')
    && str_contains($editProfile->getContent(), 'Havi tervezési órák'), 'Full staff profile is missing.');
$send('/people/'.$skillsPerson.'/skills', 'PUT', [
    'name' => 'Frissített próbanév', 'import_code' => 'ÁB12', 'role' => 'resident', 'minimum_hours' => 80,
    'maximum_hours' => 100, 'skills' => [['name' => 'Triázs', 'level' => 9]],
]);
$codeProfile = DB::table('people')->find($skillsPerson);
$check($codeProfile->name === 'Frissített próbanév' && $codeProfile->import_code === 'ÁB12'
    && $codeProfile->maximum_hours == 100 && Competencies::levels($codeProfile->skills) === ['triázs' => 9],
    'Staff profile update did not persist all fields.');
$send('/people', 'POST', ['name' => 'Duplikált kód próba', 'role' => 'doctor', 'import_code' => 'áb12']);
$check(! DB::table('people')->where('name', 'Duplikált kód próba')->exists(), 'Duplicate code differing only in letter case was accepted.');
Auth::setUser($admin);
$http('/osztalyok/proba-a/people/'.$doctorA->id.'/skills', 'PUT', ['import_code' => 'áb12', 'skills' => 'qa-akut | 8']);
$check(DB::table('people')->where('id', $doctorA->id)->value('import_code') === 'áb12', 'Other departments could not reuse an Excel code.');
$check($http('/admin/felhasznalok/'.$multi->id.'/edit')->getStatusCode() === 200, 'Admin user editor is missing.');
$http('/admin/felhasznalok/'.$multi->id, 'PUT', ['name' => 'Szerkesztett QA', 'email' => 'changed@example.test']);
$check(User::find($multi->id)->email === 'changed@example.test', 'Admin user profile update failed.');
Auth::setUser($testUser);
$check($http('/admin/felhasznalok/'.$multi->id.'/edit')->getStatusCode() === 403, 'Ordinary planner reached admin user editing.');
$oldEmail = $testUser->email;
$send('/account/profile', 'PUT', ['name' => 'Saját QA név', 'email' => 'own-changed@example.test']);
$check(User::find($testUser->id)->email === $oldEmail, 'Account email changed without the current password.');
$send('/account/profile', 'PUT', ['name' => 'Saját QA név', 'email' => 'own-changed@example.test', 'current_password' => 'test-password-123']);
$check(User::find($testUser->id)->email === 'own-changed@example.test', 'Account profile update failed with the correct password.');
$send('/account/password', 'PUT', ['current_password' => 'test-password-123', 'password' => 'new-test-password-456',
    'password_confirmation' => 'new-test-password-456']);
$check(\Illuminate\Support\Facades\Hash::check('new-test-password-456', User::find($testUser->id)->password), 'Verified password change failed.');
$check($send('/help/profil-es-excel-kod')->getStatusCode() === 200, 'Profile help did not render.');
Auth::setUser($manager);
$send('/assistant', 'POST', ['question' => 'Hol szerkeszthetem a munkatársi profilt és az Excel-kódot?']);
$check(str_contains($send('/assistant')->getContent(), 'egy kód csak egy munkatárshoz tartozhat'), 'Excel code assistant guidance is missing.');
Auth::setUser($testUser);
$context->department = $sbo;
$directoryStaff = $context->people()->where('active', true)->get()->keyBy('id');
$cellValue = fn ($value) => ['value' => $value, 'unsupported' => false];
$directoryCells = [
    'O2' => $cellValue('Dir1'), 'P2' => $cellValue($directoryStaff[$ordinary]->name),
    'O3' => $cellValue('Dir2'), 'P3' => $cellValue($directoryStaff[$preferredPair]->name),
    'O4' => $cellValue('Dir3'), 'P4' => $cellValue('Kézzel tisztázandó próbanév'),
    'O5' => $cellValue('QA'), 'P5' => $cellValue($directoryStaff[$ordinary]->name),
    'O6' => $cellValue('DUP'), 'P6' => $cellValue('Második próbanév'),
    'O7' => $cellValue('dup'), 'P7' => $cellValue('Harmadik próbanév'),
];
$beforeCodes = $context->people()->pluck('import_code', 'id')->all();
$directoryService = app(\App\Services\ImportStaffDirectory::class);
// Isolate the ordinary staff member's direct match from the occupied-code example.
$directoryCells['P5'] = $cellValue($directoryStaff[$specialist]->name);
$directoryPreview = $directoryService->preview($directoryCells, $directoryStaff, [
    'O2' => $ordinary, 'O3' => $preferredPair, 'O4' => $specialist, 'O5' => $fixed,
]);
$check(array_keys($directoryPreview['matches']) === ['O2', 'O3'] && isset($directoryPreview['pending']['O4'])
    && $directoryPreview['planned']['O4']['blocker'] === null && $directoryPreview['planned']['O5']['blocker'] !== null
    && ! $directoryPreview['pending']['O6']['selectable'], 'Directory preview missed direct, manual, occupied or duplicate codes.');
$duplicateTarget = $directoryService->preview($directoryCells, $directoryStaff, ['O3' => $preferredPair, 'O4' => $preferredPair]);
$check(str_contains($duplicateTarget['planned']['O3']['blocker'], 'több kódot'), 'Directory staging allowed multiple codes for a worker.');
$check($beforeCodes === $context->people()->pluck('import_code', 'id')->all(), 'Directory preview modified staff codes.');
Auth::setUser($testUser);
$staffTotal = DB::table('people')->where('department_id', $sbo->id)->count();
for ($number = $staffTotal; $number < 54; $number++) {
    DB::table('people')->insert(['department_id' => $sbo->id, 'name' => 'Lapozási QA '.$number, 'role' => 'other', 'skills' => '[]']);
}
$staffTotal = DB::table('people')->where('department_id', $sbo->id)->count();
$staffList = $send('/people');
$check($staffTotal > 25 && str_contains($staffList->getContent(), 'data-current="1"')
    && str_contains($staffList->getContent(), 'staff_page=2#staff-table-title'), 'Staff paging links are missing.');
$allPeople = $send('/people?staff_size=all');
$check(substr_count($allPeople->getContent(), 'aria-label="Szerkesztés – ') === $staffTotal
    && str_contains($allPeople->getContent(), 'data-pages="1"'), 'All staff did not fit on a single page.');
$hoursPage = $send('/?section=hours&view=month&date=2027-01-02&hours_page=2');
$check($hoursPage->getStatusCode() === 200 && str_contains($hoursPage->getContent(), 'data-current="2"')
    && str_contains($hoursPage->getContent(), 'hours_page=1#hours-title')
    && str_contains($hoursPage->getContent(), 'date=2027-01-02') && ! str_contains($hoursPage->getContent(), 'data-calendar-period-content'),
    'Hours paging lost the selected context or rendered the calendar.');
$filteredHours = $send('/?section=hours&view=month&date=2027-01-02&hours_role=other&hours_q=lapozasi&hours_sort=status&hours_direction=desc')->getContent();
$check(str_contains($filteredHours, 'aria-sort="descending"') && str_contains($filteredHours, 'hours_q=lapozasi')
    && str_contains($filteredHours, 'hours_role=other') && str_contains($filteredHours, 'date=2027-01-02'),
    'Monthly-hours filters and sort did not preserve the view.');
preg_match('/href="([^"]+)">Rendezés törlése<\/a>/', $filteredHours, $resetHours);
$resetHoursUrl = html_entity_decode($resetHours[1] ?? '');
$check(str_contains($resetHoursUrl, 'hours_role=other') && str_contains($resetHoursUrl, 'hours_q=lapozasi')
    && str_contains($resetHoursUrl, 'date=2027-01-02') && !str_contains($resetHoursUrl, 'hours_sort'),
    'Resetting the monthly-hours sort lost its filters or date.');
$crossMonthHours = $send('/?section=hours&view=week&date=2026-12-31&hours_sort=planned&hours_direction=desc');
$check($crossMonthHours->getStatusCode() === 200 && substr_count($crossMonthHours->getContent(), 'aria-sort="descending"') === 2,
    'The weekly view did not sort both month tables.');
$check(str_contains($send('/help/szabalyok')->getContent(), 'három karaktertől kereshetsz név szerint'), 'Monthly-hours search help is missing.');
$filtered = $send('/people?staff_q=lapozasi&staff_page=2')->getContent();
$check(str_contains($filtered, 'data-current="2"') && str_contains($filtered, 'staff_q=lapozasi')
    && ! str_contains($send('/people?staff_q=zz')->getContent(), 'Nincs találat a szűrésre.'),
    'Staff search failed to preserve the filter or ignore a short query.');
$check(str_contains($send('/people?staff_q=eredmenynelkul')->getContent(), 'Nincs találat a szűrésre.'),
    'Staff search did not explain empty results.');
Auth::setUser($admin);
$staffKey = 'dept_staff_'.$sbo->id;
$staffAnchor = '#osztaly-munkatarsak-'.$sbo->id;
$departmentStaff = $http('/admin/osztalyok?'.$staffKey.'_q=lapozasi&'.$staffKey.'_page=2')->getContent();
$roleFilter = $http('/admin/osztalyok?'.$staffKey.'_role=doctor&'.$staffKey.'_sort=role&'.$staffKey.'_direction=desc')->getContent();
$check(str_contains($roleFilter, 'staff_role=doctor') && str_contains($roleFilter, 'aria-sort="descending"'),
    'Department staff role filter or sort was missing.');
Auth::setUser($testUser);
$nurseRoleFilter = $send('/people?staff_role=nurse&staff_sort=name&staff_direction=desc')->getContent();
preg_match('/href="([^"]+)">Rendezés törlése<\/a>/', $nurseRoleFilter, $resetStaff);
$check(str_contains($resetStaff[1] ?? '', 'staff_role=nurse') && !str_contains($resetStaff[1] ?? '', 'staff_sort'),
    'Staff sort reset did not preserve the role filter.');
$check(str_contains($nurseRoleFilter, 'staff_role=nurse') && str_contains($nurseRoleFilter, 'aria-sort="descending"')
    && \App\Services\StaffTablePage::matching(collect([(object) ['name' => 'Teszt Elek', 'role' => 'nurse']]), 'szakdolgozo')->isEmpty(),
    'Staff role was not controlled by the dedicated filter.');
Auth::setUser($admin);
$check(str_contains($departmentStaff, 'department-staff-table') && str_contains($departmentStaff, 'data-current="2"')
    && str_contains($departmentStaff, $staffKey.'_q=lapozasi') && str_contains($departmentStaff, $staffAnchor),
    'Department staff did not use filtered pagination.');
$editor = $http('/osztalyok/sbo/people/'.$leadDoctor.'/edit?from_admin=1&staff_q=ABC&staff_size=all')->getContent();
$check(str_contains($editor, 'Vissza az osztály munkatársaihoz') && str_contains($editor, $staffKey.'_q=ABC')
    && str_contains($editor, $staffKey.'_size=all'), 'Admin staff editor lost the list context.');
Auth::setUser($viewOnly);
$check($http('/admin/osztalyok')->getStatusCode() === 403
    && $http('/osztalyok/sbo/people/'.$leadDoctor.'/edit')->getStatusCode() === 403,
    'Read-only access reached administration or the staff editor.');
$requestDept = DB::table('departments')->insertGetId(['slug' => 'igeny-qa', 'name' => 'Igénynaptár QA']);
$requestRoot = '/osztalyok/igeny-qa';
$requestMonth = '?month=2027-01';
$profiles = [];
$accounts = [];
foreach (['A' => 'doctor', 'E' => 'doctor', 'B' => 'doctor', 'C' => 'nurse', 'D' => 'nurse'] as $label => $role) {
    $account = User::create(['name' => 'QA igény '.$label, 'email' => 'request-'.$label.'@example.test', 'password' => 'test-password-123']);
    $identity = DB::table('staff_identities')->insertGetId(['id' => null]);
    $profiles[$label] = DB::table('people')->insertGetId(['name' => 'QA igény '.$label, 'role' => $role,
        'department_id' => $requestDept, 'staff_identity_id' => $identity, 'skills' => '[]']);
    DB::table('department_users')->insert(['department_id' => $requestDept, 'user_id' => $account->id, 'role' => 'viewer']);
    Auth::setUser($admin);
    $linked = $http('/admin/felhasznalok/'.$account->id, 'PUT', ['name' => $account->name, 'email' => $account->email, 'staff_identity' => $identity]);
    $check($linked->isRedirect() && (int) DB::table('staff_identities')->where('id', $identity)->value('user_id') === $account->id,
        'Superadmin could not link the shift request account.');
    $accounts[$label] = $account;
}
DB::table('department_users')->insert(['department_id' => $requestDept, 'user_id' => $lead->id, 'role' => 'medical_lead']);
$januaryShifts = [];
foreach (['2027-01-08', '2027-01-10'] as $day) {
    $januaryShifts[$day] = DB::table('shifts')->insertGetId([
        'department_id' => $requestDept, 'label' => 'QA januári nappal', 'area' => 'QA',
        'starts_at' => $day.' 07:00:00', 'ends_at' => $day.' 19:00:00', 'doctor_minimum' => 1,
        'nurse_minimum' => 1, 'required_skills' => '[]',
    ]);
}
DB::table('assignments')->insert(['shift_id' => $januaryShifts['2027-01-10'], 'person_id' => $profiles['A'], 'is_locked' => true]);
Time::setTestNow(Time::parse('2026-12-10', RosterRules::ZONE));
try {
    $saveRequest = function ($worker, $day, $scope, $kind) use ($accounts, $http, $requestRoot, $check) {
        Auth::setUser($accounts[$worker]);
        $check($http($requestRoot.'/igenynaptar', 'POST', compact('day', 'scope', 'kind'))->isRedirect(), 'Submitting a shift request failed.');
    };
    $saveRequest('A', '2027-01-08', 'all', 'unavailable');
    $saveRequest('B', '2027-01-08', 'all', 'avoid');
    $saveRequest('B', '2027-01-08', 'shift:'.$januaryShifts['2027-01-08'], 'prefer');
    $saveRequest('C', '2027-01-08', 'day', 'avoid');
    $saveRequest('A', '2027-01-10', 'day', 'unavailable');
    $check(DB::table('shift_requests')->count() === 5, 'Expected five submitted requests.');
    $own = $http($requestRoot.'/igenynaptar'.$requestMonth);
    $check($own->getStatusCode() === 200 && substr_count($own->getContent(), 'data-request-day=') === 31
        && str_contains($own->getContent(), 'Jóváhagyásra vár'), 'Own calendar did not show January requests.');
    $check($http($requestRoot.'/igenynaptar/attekintes'.$requestMonth)->getStatusCode() === 403, 'An employee can access the leadership overview.');
    Auth::setUser($lead);
    $overview = $http($requestRoot.'/igenynaptar/attekintes'.$requestMonth);
    $check($overview->getStatusCode() === 200 && str_contains($overview->getContent(), 'Orvosi igények')
        && ! str_contains($overview->getContent(), 'QA igény C'), 'Medical lead saw nursing requests.');
    foreach (DB::table('shift_requests')->where('person_id', $profiles['A'])->get() as $row) {
        $check($http($requestRoot.'/igenynaptar/attekintes/'.$row->id.$requestMonth, 'PUT',
            ['version' => 1, 'decision' => 'approved'])->isRedirect(), 'Medical approval failed.');
    }
    $check(DB::table('shift_requests')->where('decision', 'approved')->count() === 2, 'Approval was not recorded.');
    Auth::setUser($admin);
    $before = DB::table('assignments')->whereIn('shift_id', $januaryShifts)->get()->all();
    $preview = $http($requestRoot.'/roster/suggestion?view=month&strategy=replan&date=2027-01-01');
    $check($preview->getStatusCode() === 200 && str_contains($preview->getContent(), 'Műszakigények a tervezetben')
        && str_contains($preview->getContent(), 'Eltérés a tervezetben')
        && str_contains($preview->getContent(), 'Másik igény vagy tiltás érvényes'), 'January request preview failed.');
    $context->department = DB::table('departments')->find($requestDept);
    $january = Time::parse('2027-01-01', RosterRules::ZONE);
    $plan = app(AutomaticRoster::class)->propose($january, $january->addMonth(), true);
    $first = $plan[$januaryShifts['2027-01-08']];
    $locked = $plan[$januaryShifts['2027-01-10']];
    $check(in_array($profiles['B'], $first['after']) && in_array($profiles['D'], $first['after'])
        && ! in_array($profiles['C'], $first['after']) && ! in_array($profiles['A'], $first['after']),
        'The draft did not respect January preference and approval inputs.');
    $check(in_array($profiles['A'], $locked['locked']) && in_array($profiles['A'], $locked['after']) && $locked['warnings'] !== [],
        'A conflict with a fixed assignment did not preserve the assignment and show a warning.');
    $check($before == DB::table('assignments')->whereIn('shift_id', $januaryShifts)->get()->all(), 'The preview wrote January assignments.');
    $help = $http($requestRoot.'/help/muszakigenyek');
    $check($help->getStatusCode() === 200 && str_contains($help->getContent(), 'jóváhagyásig kerülendő preferencia'), 'Request help is missing.');
    $http($requestRoot.'/assistant', 'POST', ['question' => 'Hogyan adok le műszakigényt az Igénynaptárban?']);
    $check(str_contains($http($requestRoot.'/assistant')->getContent(), 'jóváhagyásig kerülendő preferencia'), 'Shift request assistant guidance is missing.');
    $check(str_contains($http($requestRoot.'/help/munkatarsak')->getContent(), 'legalább 3 karaktert'), 'Staff search help is missing.');
    $http($requestRoot.'/assistant', 'POST', ['question' => 'Hogyan kereshetek név vagy Excel-kód alapján a munkatársak között?']);
    $check(str_contains($http($requestRoot.'/assistant')->getContent(), 'A találatok gépelés közben frissülnek.'), 'Staff search assistant guidance is missing.');

    $coverageShift = DB::table('shifts')->insertGetId([
        'department_id' => $requestDept, 'label' => 'QA éjfél', 'area' => 'QA',
        'starts_at' => '2027-01-12 19:00:00', 'ends_at' => '2027-01-13 07:00:00',
        'night' => true, 'doctor_minimum' => 0, 'nurse_minimum' => 1, 'required_skills' => '[]',
    ]);
    DB::table('assignments')->insert(['shift_id' => $coverageShift, 'person_id' => $profiles['D'], 'presence_from' => 0, 'presence_until' => 360]);
    $workShift = DB::table('shifts')->insertGetId([
        'department_id' => $requestDept, 'label' => 'QA decemberi munka', 'area' => 'QA',
        'starts_at' => '2026-12-04 07:00:00', 'ends_at' => '2026-12-04 19:00:00',
        'doctor_minimum' => 1, 'nurse_minimum' => 0, 'required_skills' => '[]',
    ]);
    DB::table('assignments')->insert(['shift_id' => $workShift, 'person_id' => $profiles['B']]);
    DB::table('assignments')->insert(['shift_id' => $workShift, 'person_id' => $profiles['C']]);
    DB::table('people')->where('id', $profiles['C'])->update(['maximum_hours' => 12]);
    DB::table('people')->where('id', $profiles['B'])->update(['maximum_hours' => 8]);
    DB::table('people')->where('id', $profiles['E'])->update(['maximum_hours' => 24]);
    DB::table('people')->where('id', $profiles['A'])->update(['minimum_hours' => 0]);
    DB::table('people')->where('id', $profiles['E'])->update(['minimum_hours' => 4]);
    $dashboard = $http($requestRoot.'/vezetoi-attekintes?tab=coverage');
    $page = $dashboard->getContent();
    $check($dashboard->getStatusCode() === 200 && str_contains($page, 'Vezetői irányítópult')
        && preg_match('/data-coverage-day="2027-01-08"[^>]*>.*?100,0 %/s', $page) === 1
        && preg_match('/data-coverage-day="2027-01-12"[^>]*>(?:(?!<\/tr>).)*?>0,0 %/s', $page) === 1
        && preg_match('/data-coverage-day="2027-01-13"[^>]*>(?:(?!<\/tr>).)*?>75,0 %/s', $page) === 1,
        'Dashboard did not allocate overnight or partial attendance shortages correctly.');
    $workloadPage = $http($requestRoot.'/vezetoi-attekintes?tab=workload')->getContent();
    $filteredLoad = $http($requestRoot.'/vezetoi-attekintes?tab=workload&load_role=doctor&load_elapsed_from=12&load_elapsed_until=12&load_planned_from=12&load_planned_until=12&load_sort=planned&load_direction=desc')->getContent();
    $check(substr_count($filteredLoad, 'data-workload-person=') === 1 && str_contains($filteredLoad, 'data-workload-person="'.$profiles['B'].'"')
        && str_contains($filteredLoad, 'aria-sort="descending"') && str_contains($filteredLoad, 'data-load-group="over" data-load-count="1"')
        && str_contains($filteredLoad, 'data-load-group="under" data-load-count="0"'), 'Combined workload filters, chart or header sort did not work.');
    foreach (['under', 'normal', 'near', 'over'] as $loadGroup) {
        $check(str_contains($workloadPage, 'data-load-group="'.$loadGroup.'" data-load-count="1"'), 'Incorrect workload chart count for '.$loadGroup.'.');
    }
    $nearTable = $http($requestRoot.'/vezetoi-attekintes?tab=workload&load_group=near')->getContent();
    $check(substr_count($nearTable, 'data-workload-person=') === 1 && str_contains($nearTable, 'data-workload-person="'.$profiles['C'].'"')
        && str_contains($nearTable, 'data-load-group="over" data-load-count="1"')
        && str_contains($nearTable, 'data-load-active="near"')
        && preg_match('/data-load-slice="near"\s+data-load-selected\s+data-load-description="90–100% a céltartományban · 1 fő · 25,0%"/', $nearTable) === 1
        && str_contains($nearTable, 'hours-badge--near">100,0 %'), 'Chart group filtering lost other slices or used a different badge category.');
    $zeroLoad = $http($requestRoot.'/vezetoi-attekintes?tab=workload&load_role=doctor&load_planned_until=0')->getContent();
    $check(!str_contains($zeroLoad, 'data-workload-person="'.$profiles['B'].'"'), 'A zero-hour upper bound was ignored.');
    $requestPage = $http($requestRoot.'/vezetoi-attekintes?tab=requests')->getContent();
    $check(preg_match('/data-workload-person="'.$profiles['B'].'"[^>]*>(?:(?!<\/tr>).)*?hours-badge--critical">150,0 %/s', $workloadPage) === 1
        && preg_match('/data-workload-person="'.$profiles['E'].'"[^>]*>(?:(?!<\/tr>).)*?hours-badge--low">0,0 %/s', $workloadPage) === 1
        && str_contains($requestPage, 'data-missing-request-person="'.$profiles['D'].'"')
        && ! str_contains($requestPage, 'data-missing-request-person="'.$profiles['B'].'"')
        && ! str_contains($page, 'data-workload-person=')
        && str_contains($page, 'daily-shortage-title'), 'Dashboard tabs, chart, workload or next-month request status are incorrect.');
    Auth::setUser($lead);
    $scopedDashboard = $http($requestRoot.'/vezetoi-attekintes?tab=workload')->getContent();
    $check(str_contains($scopedDashboard, 'Orvosi csapat') && ! str_contains($scopedDashboard, 'data-workload-person="'.$profiles['C'].'"')
        && ! str_contains($scopedDashboard, 'data-missing-request-person="'.$profiles['D'].'"'), 'Medical lead saw named nursing records.');
    Auth::setUser($accounts['A']);
    $check($http($requestRoot.'/vezetoi-attekintes')->getStatusCode() === 403, 'A viewer can access the dashboard.');
    Auth::setUser($admin);
    $check(str_contains($http($requestRoot.'/help/vezetoi-iranyitopult')->getContent(), 'Az éjszakai műszakot helyi éjfél osztja két napra.'),
        'Leadership dashboard help is missing.');
    $http($requestRoot.'/assistant', 'POST', ['question' => 'Hogyan számítja a vezetői irányítópult a napi létszámhiányt?']);
    $check(str_contains($http($requestRoot.'/assistant')->getContent(), 'betöltetlen és az előírt létszám'), 'Leadership dashboard assistant guidance is missing.');
} finally {
    Time::setTestNow();
}

$releaseDepartment = DB::table('departments')->insertGetId(['name' => 'Januári közzététel QA', 'slug' => 'release-qa']);
$releaseRoot = '/osztalyok/release-qa';
$nursingLead = User::create(['name' => 'Vezető nővér QA', 'email' => 'release-nursing@example.test', 'password' => 'test-password-123']);
foreach ([[$lead, 'medical_lead'], [$nursingLead, 'nursing_lead'], [$manager, 'manager'], [$viewOnly, 'viewer']] as [$account, $role]) {
    DB::table('department_users')->insert(['department_id' => $releaseDepartment, 'user_id' => $account->id, 'role' => $role]);
}
$releaseShift = DB::table('shifts')->insertGetId([
    'department_id' => $releaseDepartment, 'label' => 'Januári próbaműszak v1', 'area' => 'QA',
    'starts_at' => '2027-01-06 07:00:00', 'ends_at' => '2027-01-06 19:00:00',
    'doctor_minimum' => 1, 'nurse_minimum' => 1, 'required_skills' => '[]',
]);
foreach (['doctor', 'nurse'] as $role) {
    $person = DB::table('people')->insertGetId(['department_id' => $releaseDepartment, 'name' => 'Januári QA '.$role, 'role' => $role, 'skills' => '[]']);
    DB::table('assignments')->insert(['shift_id' => $releaseShift, 'person_id' => $person]);
}
$makeRevision = function () use ($http, $releaseRoot, $releaseDepartment, $manager, $check) {
    Auth::setUser($manager);
    $http($releaseRoot.'/havi-jovahagyas/piszkozat', 'POST', ['month' => '2027-01']);
    $revision = DB::table('roster_revisions')->where('department_id', $releaseDepartment)->latest('id')->first();
    $check($revision !== null && $revision->published_at === null && $revision->medical_at === null && $revision->nursing_at === null, 'Draft should start unapproved and unpublished.');
    return ['month' => '2027-01', 'revision' => $revision->id, 'confirmed' => '1'];
};
$reviewPath = $releaseRoot.'/havi-jovahagyas?month=2027-01';
$approvePath = $releaseRoot.'/havi-jovahagyas/jovahagyas';
$publishPath = $releaseRoot.'/havi-jovahagyas/kozzetetel';
$publicPath = $releaseRoot.'/kozzetett-beosztas?month=2027-01';
$revisions = DB::table('roster_revisions')->where('department_id', $releaseDepartment);
$draft = $makeRevision();
$check($http($approvePath, 'POST', $draft)->getStatusCode() === 403, 'Manager could bypass team approval.');
Auth::setUser($lead);
$review = $http($reviewPath)->getContent();
$check(str_contains($review, 'Orvosi rész jóváhagyása') && ! str_contains($review, 'Ápolói rész jóváhagyása'), 'Wrong approval button rendered.');
$http($approvePath, 'POST', $draft + ['group' => 'nursing']);
$record = (clone $revisions)->find($draft['revision']);
$check($record->medical_by === $lead->id && $record->nursing_at === null, 'Request data bypassed approval scope.');
Auth::setUser($manager);
$http($publishPath, 'POST', $draft);
$check(!(clone $revisions)->whereNotNull('published_at')->exists(), 'Published with only one approval.');
Auth::setUser($nursingLead);
$http($approvePath, 'POST', $draft);
DB::table('shifts')->where('id', $releaseShift)->update(['label' => 'Januári próbaműszak v1 ellenőrzött']);
Auth::setUser($manager);
$http($publishPath, 'POST', $draft);
$check(!(clone $revisions)->whereNotNull('published_at')->exists(), 'Published a stale roster after both approvals.');
Auth::setUser($viewOnly);
$check(!str_contains($http($publicPath)->getContent(), 'Januári QA doctor') && $http($reviewPath)->getStatusCode() === 403,
    'A viewer saw a work-in-progress schedule.');
foreach ([1, 2] as $version) {
    if ($version === 2) DB::table('shifts')->where('id', $releaseShift)->update(['label' => 'Januári próbaműszak v2']);
    $valid = $makeRevision();
    foreach ([$lead, $nursingLead] as $approver) {
        Auth::setUser($approver);
        $http($approvePath, 'POST', $valid);
    }
    Auth::setUser($manager);
    $result = $http($publishPath, 'POST', $valid);
    $published = (clone $revisions)->find($valid['revision']);
    $check((int) $published->version === $version, 'Published revision did not receive the next version number. HTTP '
        .$result->getStatusCode().' · '.json_encode([$published->medical_at, $published->nursing_at, $app['session.store']->get('errors')?->all()], JSON_UNESCAPED_UNICODE));
}
Auth::setUser($viewOnly);
$check(str_contains($http($publicPath)->getContent(), 'Januári próbaműszak v2')
    && str_contains($http($publicPath.'&version=1')->getContent(), 'Januári próbaműszak v1 ellenőrzött'), 'Published snapshots were not immutable or readable.');
Auth::setUser($manager);
$context->department = DB::table('departments')->find($releaseDepartment);
$trialMonth = Time::parse('2027-01-01', RosterRules::ZONE);
$releaseService = app(\App\Services\RosterRelease::class);
$trialSnapshot = $releaseService->snapshot($trialMonth) + ['trial' => [
    'source' => 'Januári próbaterv', 'seeds' => 0, 'automatic' => 0, 'absences' => 0, 'request_outcomes' => [],
    'questions' => [], 'nursing_defined' => true, 'nursing_active' => 1,
]];
$trialId = $releaseService->saveTrial($trialMonth, $manager->id, $trialSnapshot);
$check(str_contains($http($reviewPath)->getContent(), 'Excel-próbaterv'), 'Excel trial was missing from monthly review.');
Auth::setUser($lead);
$http($approvePath, 'POST', ['month' => '2027-01', 'revision' => $trialId]);
Auth::setUser($manager);
$http($publishPath, 'POST', ['month' => '2027-01', 'revision' => $trialId, 'confirmed' => '1']);
$trialRecord = (clone $revisions)->find($trialId);
$check($trialRecord->medical_at === null && $trialRecord->published_at === null
    && (clone $revisions)->whereNotNull('published_at')->count() === 2, 'The Excel trial escaped preview-only mode.');
$check(str_contains($http($releaseRoot.'/help/havi-jovahagyas')->getContent(), 'A két jóváhagyás birtokában'),
    'Monthly release help is missing.');
$http($releaseRoot.'/assistant', 'POST', ['question' => 'Ki hagyhatja jóvá a havi beosztást?']);
$releaseAnswer = $http($releaseRoot.'/assistant')->getContent();
$check(str_contains($releaseAnswer, 'Az ápolói részhez az osztály vezető nővére szükséges') && str_contains($releaseAnswer, 'Az Excel-próbaterv'),
    'Monthly release assistant guidance is missing.');
echo "SBOard smoke OK\n";
