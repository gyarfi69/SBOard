<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;

class RosterMatrix
{
    public function __construct(private DepartmentContext $context, private RosterRules $rules, private WorkTime $clock) {}

    public function month(Time $start): array
    {
        $end = $start->addMonth();
        $people = $this->context->people()->orderBy('name')->get()->keyBy('id');
        [$shifts, $assignments, $issues, , $positions] = $this->rules->inspect($start, $end, $people);
        $local = fn ($value) => Time::parse($value, 'UTC')->setTimezone(RosterRules::ZONE);
        $days = [];
        for ($day = $start; $day < $end; $day = $day->addDay()) {
            $days[$day->toDateString()] = ['day' => $day, 'cells' => [], 'issues' => [], 'absence' => []];
        }

        $groups = [];
        $counts = [];
        $ordinal = [];
        foreach ($shifts as $shift) {
            $from = $local($shift->starts_at);
            $to = $local($shift->ends_at);
            $date = $from->toDateString();
            if (! isset($days[$date])) {
                continue;
            }

            $time = $from->format('H:i').'–'.$to->format('H:i').($from->isSameDay($to) ? '' : ' (+1 nap)');
            $identity = json_encode([$shift->label, $shift->area, $time], JSON_THROW_ON_ERROR);
            $instance = ($ordinal[$date][$identity] ?? 0) + 1;
            $ordinal[$date][$identity] = $instance;
            $key = $identity.':'.$instance;
            $groups[$key] ??= [
                'label' => $shift->label.($instance > 1 ? ' ('.$instance.')' : ''),
                'area' => $shift->area,
                'time' => $time,
                'sort' => $from->format('H:i'),
                'columns' => [],
            ];

            $positionSegments = $positions[$shift->id] ?? [];
            $represented = [];
            foreach ($positionSegments as $segment) {
                foreach ($segment['matches'] as $match) {
                    for ($index = 0; $index < $match['needed']; $index++) {
                        $column = 'position:'.mb_strtolower($match['label']).':'.$index;
                        if ($match['needed'] > 1) {
                            $groups[$key]['columns'][$column] = $match['label'].' '.($index + 1);
                        } else {
                            $groups[$key]['columns'][$column] ??= $match['label'];
                        }
                        $person = $match['people'][$index] ?? null;
                        $text = $person === null ? 'Üres hely' : $people[$person]->name;
                        if ($person !== null) {
                            $represented[$person] = true;
                        }
                        $days[$date]['cells'][$key][$column][] = [
                            'text' => $text, 'missing' => $person === null, 'time' => $segment['time'], 'shift' => $shift->id,
                        ];
                    }
                }
            }

            $other = [];
            foreach ($assignments[$shift->id] ?? [] as $assignment) {
                $id = $assignment->person_id;
                $type = $shift->night ? 'night' : 'day';
                $counts[$id][$type] = ($counts[$id][$type] ?? 0) + 1;
                if (! isset($represented[$id])) {
                    $other[] = $people[$id]->name;
                }
            }
            if ($positionSegments === [] || $other !== []) {
                $groups[$key]['columns']['team'] = 'További munkatársak';
                $days[$date]['cells'][$key]['team'][] = [
                    'text' => $other === [] ? 'Nincs kiosztás' : implode(', ', $other),
                    'missing' => $positionSegments === [] && $other === [],
                    'time' => null, 'shift' => $shift->id,
                ];
            }
            foreach ($issues[$shift->id] ?? [] as $issue) {
                $days[$date]['issues'][] = ['text' => $shift->label.' · '.$issue, 'shift' => $shift->id];
            }
        }

        uasort($groups, fn ($left, $right) => [$left['sort'], $left['label'], $left['area']] <=> [$right['sort'], $right['label'], $right['area']]);
        foreach ($groups as &$group) {
            if (isset($group['columns']['team'])) {
                unset($group['columns']['team']);
                $group['columns']['team'] = count($group['columns']) ? 'További munkatársak' : 'Kiosztás';
            }
        }
        unset($group);

        $showAbsences = $this->context->canPlan() || $this->context->rosterGroup() !== null;
        if ($showAbsences) {
            $absences = $this->context->personRows('absences')->where('starts_at', '<', $end->utc())
                ->where('ends_at', '>', $start->utc())->orderBy('starts_at')->get();
            foreach ($absences as $absence) {
                $person = $people[$absence->person_id];
                if (! $this->context->canAssign($person->role)) {
                    continue;
                }
                $from = $local($absence->starts_at);
                $to = $local($absence->ends_at);
                for ($day = $from->startOfDay()->max($start); $day < $to && $day < $end; $day = $day->addDay()) {
                    $detail = match ($absence->shift_scope) {
                        'day' => 'nappal',
                        'night' => 'éjszaka',
                        'all' => 'minden műszak',
                        default => max($from, $day)->format('H:i').'–'.min($to, $day->addDay())->format('H:i'),
                    };
                    $days[$day->toDateString()]['absence'][] = $person->name.' ('.$detail.')';
                }
            }
        }

        $hours = $this->clock->summarize($start, $end);
        $totals = [];
        foreach ($people as $person) {
            $count = $counts[$person->id] ?? [];
            $minutes = $hours[$person->id]['work'] ?? 0;
            if ($count !== [] || $minutes > 0) {
                $totals[] = ['name' => $person->name, 'day' => $count['day'] ?? 0, 'night' => $count['night'] ?? 0, 'minutes' => $minutes];
            }
        }

        return compact('start', 'days', 'groups', 'showAbsences', 'totals');
    }
}
