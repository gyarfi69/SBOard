<?php

namespace App\Http\Controllers;

use App\Services\DepartmentAvailability;
use App\Services\DepartmentContext;
use App\Services\RosterRules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PairingRuleController
{
    public function __construct(private DepartmentContext $context, private DepartmentAvailability $availability) {}

    public function index()
    {
        abort_unless($this->context->canManagePairing(), 403);
        $people = $this->context->people()->orderBy('name')->get()->keyBy('id');
        $rules = $this->query()->orderByDesc('active')->orderByDesc('starts_on')->paginate(25);
        $rules->getCollection()->each(function ($rule): void {
            $rule->reason = $rule->reason === null ? null : Crypt::decryptString($rule->reason);
        });
        return response()->view('pairing-rules', [
            'people' => $people,
            'rules' => $rules,
            'today' => Time::today(RosterRules::ZONE)->toDateString(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        abort_unless($this->context->canManagePairing(), 403);
        $data = $request->validate([
            'first_person_id' => ['required', 'integer', $this->context->ruleForPerson(true)],
            'second_person_id' => ['required', 'integer', 'different:first_person_id', $this->context->ruleForPerson(true)],
            'kind' => 'required|in:ban,prefer',
            'starts_on' => 'required|date_format:Y-m-d',
            'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on',
        ]);
        // Validate the private field separately so it is never flashed into a session.
        $reason = $request->input('reason');
        if (($reason !== null && (! is_string($reason) || mb_strlen($reason) > 2000)) || ($data['kind'] === 'ban' && empty($reason))) {
            return back()->withErrors(['reason' => 'Tiltáshoz adj meg indokot, legfeljebb 2000 karakterben.'])
                ->withInput($request->except('reason'));
        }
        [$first, $second] = [(int) min($data['first_person_id'], $data['second_person_id']), (int) max($data['first_person_id'], $data['second_person_id'])];
        DB::transaction(function () use ($data, $first, $second, $request, $reason) {
            $this->availability->lockAssignments();
            $existing = $this->query()->where('first_person_id', $first)->where('second_person_id', $second)
                ->where('kind', $data['kind'])->where('active', true)
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $data['starts_on']));
            if ($data['ends_on'] ?? null) {
                $existing->where('starts_on', '<=', $data['ends_on']);
            }
            if ($existing->exists()) {
                throw ValidationException::withMessages(['starts_on' => 'Erre a párosra már van ilyen szabály részben vagy teljesen azonos időszakban.']);
            }
            $this->query()->insert([
                'department_id' => $this->context->id(), 'first_person_id' => $first, 'second_person_id' => $second,
                'kind' => $data['kind'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null,
                'reason' => $reason === null ? null : Crypt::encryptString($reason),
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('status', 'Párosítási szabály mentve.');
    }

    public function deactivate(int $rule)
    {
        abort_unless($this->context->canManagePairing(), 403);
        DB::transaction(function () use ($rule) {
            $this->availability->lockAssignments();
            abort_unless($this->query()->where('id', $rule)->where('active', true)->update(['active' => false, 'updated_at' => now()]), 404);
        });
        return back()->with('status', 'A párosítási szabály inaktív.');
    }

    private function query()
    {
        return DB::table('pairing_rules')->where('department_id', $this->context->id());
    }
}
