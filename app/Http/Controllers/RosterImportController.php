<?php

namespace App\Http\Controllers;

use App\Services\DepartmentContext;
use App\Services\ImportFinalReview;
use App\Services\ImportStaffDirectory;
use App\Services\ImportTargetPreview;
use App\Services\ImportRosterComparison;
use App\Services\RosterImportDrafts;
use App\Services\RosterImportPreview;
use App\Services\RosterRules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

class RosterImportController
{
    public function __invoke(Request $request, DepartmentContext $context, RosterImportPreview $import,
        ImportRosterComparison $comparison, RosterImportDrafts $drafts, ImportFinalReview $finalReview, ImportStaffDirectory $directory, ImportTargetPreview $targets)
    {
        abort_unless($context->canPlan(), 403);
        $submitted = $request->isMethod('POST');
        $input = $request->validate([
            'month' => 'required|date_format:Y-m',
            'workbook' => $submitted ? 'nullable|file|extensions:xlsx|max:5120' : 'prohibited',
            'mapping' => $submitted ? 'sometimes|array|max:620' : 'prohibited',
            'mapping.*' => 'nullable|integer|min:1',
            'split_data' => $submitted ? 'nullable|json|max:100000' : 'prohibited',
            'draft_version' => $submitted ? 'nullable|integer|min:0' : 'prohibited',
            'draft_source' => $submitted ? 'nullable|in:1' : 'prohibited',
            'intent' => $submitted ? 'nullable|in:save,check,directory' : 'prohibited',
            'review_data' => $submitted ? 'nullable|json|max:45000' : 'prohibited',
            'review' => $submitted ? 'sometimes|array|max:620' : 'prohibited',
            'directory' => $submitted ? 'sometimes|array|max:199' : 'prohibited',
            'directory.*' => 'nullable|integer|min:1',
        ]);
        $month = Time::parse($input['month'].'-01', RosterRules::ZONE);
        $owner = (int) $request->user()->id;
        $draftQuery = $drafts->query($owner, $month->toDateString());
        $draft = $draftQuery->first();
        $version = (int) ($draft->version ?? 0);
        $expectedVersion = (int) ($input['draft_version'] ?? 0);
        $preview = null;
        $error = null;
        $restored = false;
        $saved = false;
        $dropped = 0;
        try {
            if ($submitted) {
                if (isset($input['draft_version']) && $version !== $expectedVersion) {
                    throw new UnexpectedValueException('A piszkozat időközben változott. Nyisd meg újra a mentett piszkozatot.');
                }
                $file = $request->file('workbook');
                if ($file !== null) {
                    $cells = $import->readCells($file->getRealPath(), $month);
                } elseif (($input['draft_source'] ?? null) === '1' && $draft !== null) {
                    if ($version !== $expectedVersion) {
                        throw new UnexpectedValueException('A piszkozat időközben változott. Nyisd meg újra a mentett piszkozatot.');
                    }
                    $cells = $drafts->read($draft)['cells'];
                    $restored = true;
                } else {
                    throw new UnexpectedValueException('Válassz XLSX-munkafüzetet vagy nyisd meg a mentett piszkozatot.');
                }
                $mapping = array_filter($input['mapping'] ?? [], fn ($person) => $person !== null);
                $splits = $this->splits($input['split_data'] ?? '{}');
                $preview = $import->fromCells($cells, $month, $mapping, $splits);
                $directoryChoices = array_filter($input['directory'] ?? [], fn ($id) => $id !== null);
                $preview['directory'] = $directory->preview($cells, $preview['staff'], $directoryChoices);
                $preview['comparison'] = $comparison->compare($month, $preview);
                $requested = isset($input['review_data']) ? json_decode($input['review_data'], true) : ($input['review'] ?? []);
                $selection = Validator::make(['selection' => $requested], [
                    'selection' => 'present|array|max:620',
                    'selection.*' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
                ])->validate()['selection'];
                $preview['review'] = $comparison->review($preview['comparison'], $selection);
                $preview['finalReview'] = $finalReview->inspect($month, $preview);
                if (($input['intent'] ?? null) === 'save') {
                    $drafts->save($owner, $month->toDateString(), $expectedVersion,
                        compact('cells', 'mapping', 'splits', 'directoryChoices') + ['selection' => $preview['review']['selected']]);
                    $version = $expectedVersion + 1;
                    $saved = true;
                    $restored = true;
                }
            } elseif ($draft !== null) {
                $payload = $drafts->read($draft);
                $active = $context->people()->where('active', true)->pluck('id')->flip();
                $mapping = array_filter($payload['mapping'], fn ($id) => $active->has($id));
                $splits = array_filter($payload['splits'], fn ($parts) => collect($parts)->every(fn ($part) => $active->has($part['person'])));
                $dropped = count($payload['mapping']) - count($mapping) + count($payload['splits']) - count($splits);
                $preview = $import->fromCells($payload['cells'], $month, $mapping, $splits);
                $directoryChoices = array_filter($payload['directoryChoices'] ?? [], fn ($id) => $active->has($id));
                $preview['directory'] = $directory->preview($payload['cells'], $preview['staff'], $directoryChoices);
                $preview['comparison'] = $comparison->compare($month, $preview);
                $preview['review'] = $comparison->review($preview['comparison'], $payload['selection'] ?? []);
                $preview['finalReview'] = $finalReview->inspect($month, $preview);
                $restored = true;
            }
        } catch (UnexpectedValueException $failure) {
            $error = $failure->getMessage();
        }

        if ($preview !== null && $error === null) {
            $preview['targets'] = $targets->build($month, $preview);
        }

        return response()->view('roster-import', compact('month', 'preview', 'error', 'version', 'restored', 'saved', 'dropped'), $error ? 422 : 200)
            ->header('Cache-Control', 'private, no-store');
    }

    private function splits(string $json): array
    {
        return Validator::make(['splits' => json_decode($json, true)], [
            'splits' => 'present|array|max:310',
            'splits.*' => 'required|array|size:2',
            'splits.*.*' => 'required|array:person,from,until',
            'splits.*.*.person' => 'required|integer|min:1',
            'splits.*.*.from' => 'required|date_format:Y-m-d\TH:i',
            'splits.*.*.until' => 'required|date_format:Y-m-d\TH:i',
        ], [
            'splits.*.size' => 'Minden váltáshoz két idősáv szükséges.',
            'splits.*.*.person.required' => 'Mindkét idősávhoz válassz munkatársat.',
        ])->validate()['splits'];
    }
}
