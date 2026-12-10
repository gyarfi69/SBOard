<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class ExcelRosterTrial
{
    public function __construct(
        private DepartmentContext $context,
        private ImportTargetPreview $targets,
        private ImportFinalReview $review,
        private ShiftRequests $requests,
        private AutomaticRoster $planner,
        private WorkTime $clock,
    ) {}

    public function build(Time $month, array $preview, string $source, array $sample = []): array
    {
        $end = $month->addMonth();
        $excel = $this->targets->build($month, $preview, false);
        $virtual = $excel['virtual'];
        $requestRows = $this->requests->planningRows($month, $end, null)->concat($sample['requests'] ?? []);
        $effects = $this->requests->forTargets(collect($virtual), $requestRows);
        $blocks = [];
        $selected = [];
        $assignments = [];
        $absences = [];
        $absencesCount = 0;
        foreach ($preview['absences'] as $entry) {
            if ($entry['person'] === null) continue;
            $day = Time::parse($entry['date'], RosterRules::ZONE);
            $absences[$entry['person']][] = (object) [
                'starts_at' => $day->utc()->toDateTimeString(), 'ends_at' => $day->addDay()->utc()->toDateTimeString(),
                'shift_scope' => $entry['scope'],
            ];
            $absencesCount++;
        }
        foreach ($excel['evaluation'] as $entry) {
            if ($entry['review_key'] === null || ! isset($virtual[$entry['shift']])) continue;
            if ($entry['blockers'] !== []) {
                foreach ($entry['blockers'] as $reason) $blocks[] = $entry['cell'].' · '.$entry['code'].' · '.$reason;
            } elseif ($effects[$entry['shift']][$entry['person']]['blocked'] ?? false) {
                $blocks[] = $entry['cell'].' · '.$entry['code'].' · Jóváhagyott elérhetetlenséggel ütközik.';
            } else {
                $selected[] = $entry['review_key'];
            }
        }
        $preview['comparison'] = $excel['evaluation'];
        $preview['review']['selected'] = $selected;
        foreach ($this->review->inspect($month, $preview, $virtual, true) as $entry) {
            if ($entry['blockers'] !== []) {
                foreach ($entry['blockers'] as $reason) $blocks[] = $entry['cell'].' · '.$entry['code'].' · '.$reason;
                continue;
            }
            $shift = $virtual[$entry['shift']];
            $position = $this->review->position($shift, $entry['position']);
            if ($position === null) continue;
            [$from, $until] = array_map(fn ($value) => Time::parse($value, 'UTC')->timestamp, $entry['proposal_bounds']);
            $start = Time::parse($shift->starts_at, 'UTC')->timestamp;
            $endTime = Time::parse($shift->ends_at, 'UTC')->timestamp;
            $assignments[] = (object) [
                'shift_id' => $shift->id, 'person_id' => $entry['person'], 'position_label' => $position['label'],
                'is_locked' => true, 'time_segments' => null,
                'presence_from' => $from === $start ? null : intdiv($from - $start, 60),
                'presence_until' => $until === $endTime ? null : intdiv($until - $start, 60),
            ];
        }
        if (isset($sample['nursing_minimum'])) {
            foreach ($virtual as $shift) {
                $shift->nurse_minimum = $sample['nursing_minimum'];
                $shift->required_positions = ShiftPositions::encode(array_merge(
                    ShiftPositions::read($shift->required_positions), $sample['nursing_positions'],
                ));
            }
        }
        $samplePeople = collect($sample['people'] ?? [])->keyBy('id');
        $plan = $this->planner->propose($month, $end, true, null, $requestRows,
            ['shifts' => $virtual, 'assignments' => $assignments, 'absences' => $absences, 'people' => $samplePeople]);
        $people = $this->context->people()->get()->keyBy('id')->union($samplePeople);
        $booked = DB::table('assignments')->whereIn('shift_id', array_keys($plan))->get()->concat($assignments)
            ->groupBy('shift_id')->map(fn ($rows) => $rows->keyBy('person_id'));
        $items = [];
        $autoCount = 0;
        foreach ($plan as $id => $entry) {
            $shift = $entry['shift'];
            $members = [];
            $autoCount += count($entry['add']);
            foreach ($entry['after'] as $personId) {
                $person = $people[$personId];
                $record = $booked[$id][$personId] ?? (object) [];
                [$from, $until] = $this->clock->window((object) ((array) $record + (array) $shift));
                $position = $record->position_label ?? collect($entry['positions'])->flatMap(fn ($segment) => $segment['matches'])
                    ->first(fn ($match) => in_array($personId, $match['people'], true))['label'] ?? null;
                $members[] = ['id' => $personId, 'name' => $person->name, 'role' => $person->role,
                    'from' => $from->toDateTimeString(), 'until' => $until->toDateTimeString(),
                    'position' => $position, 'time_segments' => $record->time_segments ?? null];
            }
            foreach ($entry['warnings'] as $warning) $blocks[] = ShiftRequests::day($shift).' · '.$warning;
            $items[] = ['id' => $id, 'label' => $shift->label, 'area' => $shift->area,
                'starts' => $shift->starts_at, 'ends' => $shift->ends_at, 'members' => $members, 'gaps' => $entry['gaps']];
        }
        $questions = [];
        foreach ($preview['questions'] as $cell => $messages) {
            foreach ($messages as $message) $questions[] = $cell.' · '.$message;
        }
        foreach ($excel['targets'] as $target) {
            if ($target['state'] === 'ambiguous') $questions[] = $target['date'].' · Több egyező célműszak található.';
        }
        $outcomes = array_map(fn ($entry) => $entry + [
            'person' => $people[$entry['request']->person_id]->name,
            'role' => $people[$entry['request']->person_id]->role,
            'sample' => $entry['request']->id < 0,
        ], $this->requests->outcomes($plan, $requestRows));
        return [
            'shifts' => $items, 'blocks' => array_values(array_unique($blocks)), 'has_month_shifts' => $items !== [],
            'trial' => ['source' => $source, 'seeds' => count($assignments), 'automatic' => $autoCount,
                'absences' => $absencesCount, 'request_outcomes' => $outcomes,
                'sample_profiles' => $samplePeople->values()->all(), 'sample_nursing_minimum' => $sample['nursing_minimum'] ?? null,
                'sample_nursing_positions' => $sample['nursing_positions'] ?? [],
                'questions' => $questions, 'nursing_defined' => collect($plan)->contains(fn ($item) => $item['shift']->nurse_minimum > 0),
                'nursing_active' => $people->where('active', true)->where('role', 'nurse')->count()],
        ];
    }
}
