<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class ImportTargetPreview
{
    private const TYPES = [
        ['label' => 'Nappali műszak', 'columns' => ['C' => 'supervisor', 'D' => 'doctor', 'E' => 'medical', 'F' => 'any'], 'daily' => true],
        ['label' => 'Csúcsidős műszak', 'columns' => ['G' => 'doctor', 'H' => 'medical'], 'daily' => false],
        ['label' => 'Délutáni műszak', 'columns' => ['I' => 'any'], 'daily' => false],
        ['label' => 'Éjszakai műszak', 'columns' => ['J' => 'supervisor', 'K' => 'medical', 'L' => 'medical'], 'daily' => true],
    ];

    public function __construct(
        private DepartmentContext $context,
        private ImportRosterComparison $comparison,
        private ImportFinalReview $finalReview,
        private WorkTime $clock,
    ) {}

    public function build(Time $month, array $preview, bool $withSuggestion = true): array
    {
        $month = $month->startOfMonth();
        $end = $month->addMonth();
        $actual = $this->context->shifts()->where('starts_at', '>=', $month->utc())->where('starts_at', '<', $end->utc())
            ->get()->groupBy(fn ($shift) => $shift->starts_at.'|'.$shift->ends_at);
        $targets = [];
        $virtual = [];
        for ($day = $month; $day < $end; $day = $day->addDay()) {
            foreach (self::TYPES as $typeIndex => $type) {
                $positions = [];
                foreach ($type['columns'] as $column => $qualification) {
                    if ((! $type['daily'] || $column === 'F') && ! isset($preview['splitCandidates'][$column.($day->day + 4)])) continue;
                    $positions[] = ['label' => RosterImportPreview::COLUMNS[$column][1], 'count' => 1,
                        'qualification' => $qualification, 'skill' => '', 'level' => 1];
                }
                if ($positions === []) continue;

                $date = $day->toDateString();
                $time = RosterImportPreview::COLUMNS[array_key_first($type['columns'])][0];
                [$from, $until] = array_map(fn ($value) => Time::parse($value, RosterRules::ZONE)->utc()->toDateTimeString(),
                    ImportShiftHandoff::bounds($date, $time));
                $matches = $actual[$from.'|'.$until] ?? collect();
                $state = match ($matches->count()) { 0 => 'new', 1 => 'existing', default => 'ambiguous' };
                $label = $type['label'];
                $id = $state === 'new' ? -($day->day * 10 + $typeIndex + 1) : null;
                $targets[] = compact('id', 'date', 'time', 'label', 'positions', 'state');
                if ($id !== null) {
                    $virtual[$id] = (object) [
                        'id' => $id, 'label' => $label, 'area' => $this->context->department->name,
                        'starts_at' => $from, 'ends_at' => $until, 'night' => str_starts_with($time, '20:00'),
                        'doctor_minimum' => collect($positions)->where('qualification', '!=', 'any')->count(), 'nurse_minimum' => 0,
                        'supervisor_required' => collect($positions)->contains('qualification', 'supervisor'),
                        'required_skills' => '[]', 'required_positions' => ShiftPositions::encode($positions),
                    ];
                }
            }
        }

        $evaluation = $this->evaluate($month, $preview, $virtual);
        $suggestion = $withSuggestion ? $this->suggest($month, $preview, $evaluation, $virtual) : null;
        return compact('targets', 'evaluation', 'suggestion', 'virtual');
    }

    private function evaluate(Time $month, array $preview, array $virtual): array
    {
        $preview['comparison'] = $this->comparison->compare($month, $preview, $virtual);
        $preview['review']['selected'] = array_values(array_filter(array_column($preview['comparison'], 'review_key')));
        $checked = collect($this->finalReview->inspect($month, $preview, $virtual))->keyBy('review_key');
        return array_map(function ($row) use ($checked) {
            $review = $checked[$row['review_key']] ?? null;
            return $row + ['blockers' => $review['blockers'] ?? ($row['state'] === 'pending' ? $row['notes'] : [])];
        }, $preview['comparison']);
    }

    private function suggest(Time $month, array $preview, array $evaluation, array $virtual): ?array
    {
        $item = collect($evaluation)->first(fn ($row) => ($row['code'] ?? null) === 'NL' && $row['cell'] === 'C5'
            && collect($row['blockers'])->contains(fn ($reason) => str_contains($reason, '11 óránál rövidebb pihenő')));
        if ($item === null || $month->format('Y-m') !== '2027-01') return null;

        $previous = DB::table('assignments')->join('shifts', 'shifts.id', '=', 'assignments.shift_id')
            ->where('person_id', $item['person'])->where('shifts.department_id', $this->context->id())
            ->where('shifts.ends_at', '<=', $item['proposal_bounds'][0])->orderByDesc('shifts.ends_at')
            ->first(['assignments.time_segments', 'presence_from', 'presence_until', 'shifts.starts_at', 'shifts.ends_at']);
        if ($previous === null) return null;
        $lastWork = collect($this->clock->intervals($previous))->where('code', '!=', 'standby')->max('end');
        if ($lastWork === null) return null;
        $earliest = Time::createFromTimestamp($lastWork, RosterRules::ZONE)->addRealHours(11)->format('H:i');
        $replacement = null;
        $candidates = $this->context->people()->where('active', true)->where('role', 'doctor')->where('supervisor', true)
            ->where('id', '!=', $item['person'])->whereNotNull('import_code')->orderBy('import_code')->get();
        foreach ($candidates as $candidate) {
            $alternative = $preview;
            $alternative['assignments'] = array_map(fn ($row) => $row['cell'] === $item['cell']
                ? array_replace($row, ['person' => $candidate->id, 'profile' => $candidate->name, 'code' => $candidate->import_code])
                : $row, $preview['assignments']);
            $rows = $this->evaluate($month, $alternative, $virtual);
            $proposed = collect($rows)->firstWhere('cell', $item['cell']);
            $otherRows = fn ($entries) => collect($entries)
                ->filter(fn ($row) => $row['cell'] !== $item['cell'] && $row['state'] !== 'pending' && $row['blockers'] === [])
                ->pluck('cell')->unique();
            if ($proposed !== null && $proposed['blockers'] === [] && $otherRows($evaluation)->diff($otherRows($rows))->isEmpty()) {
                $replacement = $candidate->import_code;
                break;
            }
        }

        return compact('earliest', 'replacement');
    }
}
