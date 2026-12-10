<?php

namespace App\Http\Controllers;

use App\Services\DepartmentContext;
use App\Services\RosterImportTransfer;
use App\Services\RosterRules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class RosterImportTransferController
{
    public function review(Request $request, DepartmentContext $context, RosterImportTransfer $transfer)
    {
        abort_unless($context->canPlan(), 403);
        $input = $request->validate([
            'month' => 'required|date_format:Y-m',
            'chosen' => 'sometimes|array:targets,assignments,absences,codes',
            'chosen.targets' => 'sometimes|array|max:155',
            'chosen.targets.*' => 'required|integer|max:-1',
            'chosen.assignments' => 'sometimes|array|max:620',
            'chosen.assignments.*' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'chosen.absences' => 'sometimes|array|max:620',
            'chosen.absences.*' => ['required', 'string', 'regex:/^M\d+:\d+:(all|day|night)$/D'],
            'chosen.codes' => 'sometimes|array|max:199',
            'chosen.codes.*' => ['required', 'string', 'regex:/^O\d+$/D'],
        ]);
        $month = $input['month'];
        $day = Time::parse($month.'-01', RosterRules::ZONE);
        $owner = (int) $request->user()->id;
        $checked = $request->isMethod('POST');
        $plan = $confirmation = $error = null;
        try {
            $plan = $transfer->prepare($owner, $day, $checked ? ($input['chosen'] ?? []) : []);
            if ($checked && $plan['blockers'] === [] && array_sum(array_map('count', $plan['operations'])) > 0) {
                $confirmation = Crypt::encryptString(json_encode([
                    'owner' => $owner, 'department' => $context->id(), 'month' => $month,
                    'chosen' => $plan['picks'], 'fingerprint' => $plan['fingerprint'],
                    'expires' => now()->addMinutes(15)->timestamp,
                ], JSON_THROW_ON_ERROR));
            }
        } catch (UnexpectedValueException $exception) {
            $error = $exception->getMessage();
        }
        $history = DB::table('roster_import_transfers')->where('department_id', $context->id())
            ->where('month', $day->toDateString())->latest('id')->limit(10)->get(['id', 'created_at', 'draft_version']);

        return response()->view('roster-import-transfer', compact('month', 'plan', 'confirmation', 'error', 'checked', 'history'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function commit(Request $request, DepartmentContext $context, RosterImportTransfer $transfer)
    {
        abort_unless($context->canPlan(), 403);
        $input = $request->validate([
            'month' => 'required|date_format:Y-m',
            'confirmation' => 'required|string|max:150000',
            'confirmed' => 'accepted',
        ]);
        $owner = (int) $request->user()->id;
        $month = $input['month'];
        $destination = to_route('roster.import.transfer', ['month' => $month]);
        try {
            $approval = json_decode(Crypt::decryptString($input['confirmation']), true);
            if (($approval['owner'] ?? null) !== $owner || ($approval['department'] ?? null) !== $context->id()
                || ($approval['month'] ?? null) !== $month || ($approval['expires'] ?? 0) < now()->timestamp) {
                throw new UnexpectedValueException('A megerősítés lejárt vagy másik piszkozathoz tartozik. Ellenőrizd újra a csomagot.');
            }
            $id = $transfer->commit($owner, Time::parse($month.'-01', RosterRules::ZONE), $approval['chosen'], $approval['fingerprint']);
        } catch (DecryptException) {
            return $destination->with('transfer_error', 'Érvénytelen megerősítés. Ellenőrizd újra a csomagot.');
        } catch (UnexpectedValueException $exception) {
            return $destination->with('transfer_error', $exception->getMessage());
        }
        return $destination->with('transfer_saved', $id);
    }
}
