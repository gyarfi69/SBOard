<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class RosterImportTransfer
{
    public const GROUPS = ['targets', 'assignments', 'absences', 'codes'];

    public function __construct(
        private DepartmentContext $context,
        private RosterImportDrafts $drafts,
        private RosterImportPreview $import,
        private ImportTargetPreview $targets,
        private ImportStaffDirectory $directory,
        private ImportFinalReview $review,
        private DepartmentAvailability $availability,
    ) {}

    public function prepare(int $owner, Time $month, array $chosen): array
    {
        $draft = $this->drafts->query($owner, $month->toDateString())->first()
            ?? throw new UnexpectedValueException('Az átvételhez előbb mentsd el az Excel-előnézet piszkozatát.');
        $data = $this->drafts->read($draft);
        $preview = $this->import->fromCells($data['cells'], $month, $data['mapping'], $data['splits']);
        $targetPreview = $this->targets->build($month, $preview, false);
        $virtual = $targetPreview['virtual'];
        $comparison = collect($targetPreview['evaluation']);
        $statuses = $comparison->whereNotNull('review_key')->keyBy('review_key');
        $options = array_fill_keys(self::GROUPS, []);
        $operations = $options;
        $blockers = [];

        foreach ($targetPreview['targets'] as $target) {
            if ($target['id'] === null) continue;
            $options['targets'][$target['id']] = $target['date'].' · '.$target['label'].' · '.$target['time'];
        }
        foreach ($statuses as $key => $row) {
            $options['assignments'][$key] = $row['cell'].' · '.$row['date'].' · '.$row['position'].' · '.$row['profile']
                .' · '.($row['presence'] ?? $row['time']);
        }

        $absenceEntries = [];
        foreach ($preview['absences'] as $row) {
            if ($row['person'] === null) continue;
            $key = $row['cell'].':'.$row['person'].':'.$row['scope'];
            $absenceEntries[$key] = $row;
            $options['absences'][$key] = $row['cell'].' · '.$row['date'].' · '.$row['profile'].' · '.RosterRules::ABSENCE_SCOPES[$row['scope']];
        }
        $codeEntries = $this->directory->preview($data['cells'], $preview['staff'], $data['directoryChoices'] ?? [])['planned'];
        foreach ($codeEntries as $key => $row) {
            if (StaffImportCode::lookupKey($preview['staff'][$row['selected']]->import_code ?? '') === $row['key']) {
                unset($codeEntries[$key]);
                continue;
            }
            $options['codes'][$key] = $key.' · '.$row['code'].' → '.$preview['staff'][$row['selected']]->name;
        }

        $picks = [];
        foreach (self::GROUPS as $group) {
            $picks[$group] = array_values(array_unique($chosen[$group] ?? []));
            sort($picks[$group], SORT_STRING);
            if (array_diff($picks[$group], array_keys($options[$group])) !== []) {
                $blockers[] = 'Egy kijelölt sor időközben változott vagy már nincs a piszkozatban.';
            }
        }

        foreach ($picks['targets'] as $id) {
            if (isset($virtual[$id])) {
                $operations['targets'][$id] = ['department_id' => $this->context->id()] + (array) $virtual[$id];
                unset($operations['targets'][$id]['id']);
            }
        }
        $selectedVirtual = array_intersect_key($virtual, $operations['targets']);
        $preview['comparison'] = $comparison->all();
        $preview['review']['selected'] = $picks['assignments'];
        $checked = $this->review->inspect($month, $preview, $selectedVirtual, true);

        foreach ($checked as $row) {
            $label = $options['assignments'][$row['review_key']];
            if ($row['shift'] < 0 && ! isset($selectedVirtual[$row['shift']])) {
                $blockers[] = $label.' – a célműszak nincs kijelölve.';
                continue;
            }
            if ($row['blockers'] !== []) {
                foreach ($row['blockers'] as $reason) $blockers[] = $label.' – '.$reason;
                continue;
            }
            $shift = $selectedVirtual[$row['shift']] ?? $this->context->shifts()->find($row['shift']);
            $position = $this->review->position($shift, $row['position']);
            if ($position === null) {
                $blockers[] = $label.' – a célműszakon nincs egyező megnevezett hely.';
                continue;
            }
            [$from, $until] = array_map(fn ($value) => Time::parse($value, 'UTC')->timestamp, $row['proposal_bounds']);
            $start = Time::parse($shift->starts_at, 'UTC')->timestamp;
            $end = Time::parse($shift->ends_at, 'UTC')->timestamp;
            $full = $from === $start && $until === $end;
            $remove = array_column($row['current'], 'person');
            if ($shift->id > 0 && ! in_array($row['person'], $remove)
                && DB::table('assignments')->where(['shift_id' => $shift->id, 'person_id' => $row['person']])->exists()) {
                $blockers[] = $label.' – a munkatárs már szerepel ezen a műszakon.';
                continue;
            }
            $operations['assignments'][$row['review_key']] = [
                'cell' => $row['cell'], 'shift' => $shift->id, 'version' => $shift->version ?? null,
                'person' => $row['person'], 'remove' => $remove, 'previous' => $row['current'],
                'record' => ['position_label' => $position['label'], 'is_locked' => true,
                    'presence_from' => $full ? null : intdiv($from - $start, 60), 'presence_until' => $full ? null : intdiv($until - $start, 60)],
            ];
        }

        foreach ($picks['absences'] as $key) {
            if (! isset($absenceEntries[$key])) continue;
            $row = $absenceEntries[$key];
            $day = Time::parse($row['date'], RosterRules::ZONE);
            $absence = [
                'person_id' => $row['person'], 'starts_at' => $day->utc()->toDateTimeString(),
                'ends_at' => $day->addDay()->utc()->toDateTimeString(), 'shift_scope' => $row['scope'], 'credit_minutes' => 0,
            ];
            $stored = $this->context->personRows('absences')->where('person_id', $row['person'])
                ->where('starts_at', '<', $absence['ends_at'])->where('ends_at', '>', $absence['starts_at'])->get();
            if ($stored->contains(fn ($record) => $record->starts_at === $absence['starts_at']
                && $record->ends_at === $absence['ends_at'] && $record->shift_scope === $absence['shift_scope'])) {
                $blockers[] = $options['absences'][$key].' – ez a tiltás már szerepel.';
                continue;
            }
            if ($stored->contains(fn ($record) => $record->shift_scope === null || $record->shift_scope === 'all'
                || $row['scope'] === 'all' || $record->shift_scope === $row['scope'])) {
                $blockers[] = $options['absences'][$key].' – meglévő távolléttel átfed.';
                continue;
            }
            $remaining = DB::table('assignments')->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
                ->where('shifts.department_id', $this->context->id())->where('assignments.person_id', $row['person'])
                ->where('shifts.starts_at', '>=', $absence['starts_at'])->where('shifts.starts_at', '<', $absence['ends_at'])
                ->get(['shifts.id', 'shifts.starts_at', 'shifts.ends_at', 'shifts.night']);
            foreach ($operations['assignments'] as $operation) {
                if (in_array($row['person'], $operation['remove'])) $remaining = $remaining->where('id', '!=', $operation['shift']);
            }
            if ($remaining->contains(fn ($shift) => RosterRules::blocksShift((object) $absence, $shift))) {
                $blockers[] = $options['absences'][$key].' – megmaradó kiosztást érint.';
                continue;
            }
            $operations['absences'][$key] = $absence;
        }
        foreach (collect($operations['absences'])->groupBy(fn ($row) => $row['person_id'].'|'.$row['starts_at']) as $group) {
            if ($group->count() !== $group->unique('shift_scope')->count() || ($group->count() > 1 && $group->contains('shift_scope', 'all'))) {
                $blockers[] = 'Két kijelölt Távol sor ugyanarra az időszakra ad meg tiltást.';
            }
        }
        foreach ($picks['codes'] as $key) {
            if (! isset($codeEntries[$key])) continue;
            $row = $codeEntries[$key];
            if ($row['blocker'] !== null) {
                $blockers[] = $options['codes'][$key].' – '.$row['blocker'];
                continue;
            }
            $operations['codes'][$key] = ['person' => $row['selected'], 'old' => $preview['staff'][$row['selected']]->import_code, 'code' => $row['code']];
        }

        $fingerprint = hash('sha256', json_encode([$draft->id, $draft->version, $picks, $operations], JSON_THROW_ON_ERROR));
        return compact('draft', 'options', 'picks', 'operations', 'blockers', 'fingerprint');
    }

    public function commit(int $owner, Time $month, array $chosen, string $fingerprint): int
    {
        return DB::transaction(function () use ($owner, $month, $chosen, $fingerprint) {
            $this->availability->lockAssignments();
            $this->context->people()->orderBy('id')->lockForUpdate()->get(['id']);
            $this->context->shifts()->orderBy('id')->lockForUpdate()->get(['id']);
            $this->drafts->query($owner, $month->toDateString())->lockForUpdate()->first();
            DB::table('pairing_rules')->where('department_id', $this->context->id())->lockForUpdate()->get(['id']);
            $plan = $this->prepare($owner, $month, $chosen);
            if ($plan['blockers'] !== [] || ! hash_equals($plan['fingerprint'], $fingerprint)
                || array_sum(array_map('count', $plan['operations'])) === 0) {
                throw new UnexpectedValueException('A csomag változott, ütközik vagy üres. Futtasd újra az ellenőrzést.');
            }
            $operations = $plan['operations'];
            $created = [];
            foreach ($operations['targets'] as $key => $record) {
                $created[$key] = DB::table('shifts')->insertGetId($record);
            }
            $updatedShifts = [];
            foreach ($operations['assignments'] as $row) {
                $id = $created[$row['shift']] ?? $row['shift'];
                foreach ($row['remove'] as $person) {
                    if (DB::table('assignments')->where(['shift_id' => $id, 'person_id' => $person])->where('is_locked', false)
                        ->whereNull('time_segments')->whereNull('presence_from')->whereNull('position_label')->delete() !== 1) {
                        throw new UnexpectedValueException('Egy kiosztás időközben védett lett. Ellenőrizd újra a csomagot.');
                    }
                }
            }
            foreach ($operations['assignments'] as $row) {
                $id = $created[$row['shift']] ?? $row['shift'];
                DB::table('assignments')->insert(['shift_id' => $id, 'person_id' => $row['person']] + $row['record']);
                $updatedShifts[$id] = $id;
            }
            $this->context->shifts()->whereIn('id', $updatedShifts)->increment('version');
            $absenceIds = [];
            foreach ($operations['absences'] as $key => $row) {
                $absenceIds[$key] = DB::table('absences')->insertGetId($row);
            }
            foreach ($operations['codes'] as $row) {
                $this->context->people()->where('id', $row['person'])->update(StaffImportCode::fields(['import_code' => $row['code']]));
            }
            return DB::table('roster_import_transfers')->insertGetId([
                'department_id' => $this->context->id(), 'user_id' => $owner, 'draft_id' => $plan['draft']->id,
                'draft_version' => $plan['draft']->version, 'month' => $month->toDateString(), 'fingerprint' => $fingerprint,
                'operations' => json_encode($operations + ['created_targets' => $created, 'created_absences' => $absenceIds], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
    }
}
