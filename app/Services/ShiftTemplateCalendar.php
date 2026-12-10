<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;

class ShiftTemplateCalendar
{
    public function __construct(private DepartmentContext $context) {}
    public const WEEKDAYS = [1 => 'Hétfő', 'Kedd', 'Szerda', 'Csütörtök', 'Péntek', 'Szombat', 'Vasárnap'];

    public function preview(Time $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $templates = $this->context->templates()->where('active', true)->orderBy('start_time')->orderBy('id')->get();
        $shifts = $this->context->shifts()->where(function ($query) use ($start, $end) {
            $query->whereBetween('template_day', [$start->toDateString(), $end->subDay()->toDateString()])
                ->orWhere(fn ($query) => $query->where('starts_at', '>=', $start->utc())->where('starts_at', '<', $end->utc()));
        })->orderBy('id')->get();
        $origins = $shifts->whereNotNull('template_id')->keyBy(fn ($shift) => $shift->template_id.'|'.$shift->template_day);
        $existing = $shifts->keyBy(fn ($shift) => $this->slot($shift->area, $shift->starts_at, $shift->ends_at));
        $rows = [];
        $slots = [];

        for ($day = $start; $day < $end; $day = $day->addDay()) {
            foreach ($templates as $template) {
                if (! in_array($day->dayOfWeekIso, json_decode($template->weekdays, true), true)) {
                    continue;
                }
                $rows[] = $row = $this->occurrence($template, $day);
                if ($row['state'] === 'new') {
                    $key = $this->slot($template->area, $row['shift']['starts_at'], $row['shift']['ends_at']);
                    $slots[$key][] = array_key_last($rows);
                }
            }
        }

        foreach ($slots as $key => $indices) {
            foreach ($indices as $index) {
                $row = &$rows[$index];
                $origin = $row['shift']['template_id'].'|'.$row['shift']['template_day'];
                if ($origins->has($origin)) {
                    $current = $origins[$origin];
                    $row['state'] = $this->matches($current, $row['shift']) ? 'existing' : 'different';
                } elseif ($existing->has($key)) {
                    $row['state'] = $this->matches($existing[$key], $row['shift']) ? 'existing' : 'different';
                } elseif (count($indices) > 1) {
                    $row['state'] = 'duplicate';
                }
                unset($row);
            }
        }
        return $rows;
    }

    public function fingerprint(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function occurrence(object $template, Time $day): array
    {
        $next = $template->end_time <= $template->start_time;
        $endDay = $next ? $day->addDay() : $day;
        $start = $this->localTime($day, $template->start_time);
        $end = $this->localTime($endDay, $template->end_time);
        $valid = $start && $end && $end > $start && $end->timestamp - $start->timestamp <= 86400;
        return [
            'day' => $day->toDateString(),
            'time' => $template->start_time.'–'.$template->end_time.($next ? ' +1 nap' : ''),
            'version' => $template->version,
            'state' => $valid ? 'new' : 'clock',
            'shift' => [
                'department_id' => $this->context->id(),
                'template_id' => $template->id,
                'template_day' => $day->toDateString(),
                'label' => $template->label,
                'area' => $template->area,
                'starts_at' => $start?->utc()->toDateTimeString(),
                'ends_at' => $end?->utc()->toDateTimeString(),
                'doctor_minimum' => $template->doctor_minimum,
                'nurse_minimum' => $template->nurse_minimum,
                'required_skills' => $template->required_skills,
                'required_positions' => $template->required_positions,
                'night' => (bool) $template->night,
                'supervisor_required' => (bool) $template->supervisor_required,
            ],
        ];
    }

    private function localTime(Time $day, string $time): ?Time
    {
        $input = $day->toDateString().'T'.$time;
        $value = Time::parse($input, RosterRules::ZONE);
        $format = 'Y-m-d\TH:i';
        return $value->format($format) === $input
            && $value->addRealHour()->format($format) !== $input
            && $value->subRealHour()->format($format) !== $input ? $value : null;
    }

    private function slot(string $area, string $start, string $end): string
    {
        return $start.'|'.$end.'|'.mb_strtolower(trim($area));
    }

    private function matches(object $current, array $expected): bool
    {
        $keys = ['label', 'area', 'starts_at', 'ends_at', 'doctor_minimum', 'nurse_minimum', 'night', 'supervisor_required'];
        foreach ($keys as $key) {
            if ((string) $current->$key !== (string) (is_bool($expected[$key]) ? (int) $expected[$key] : $expected[$key])) {
                return false;
            }
        }
        $key = fn ($rule) => $rule['name'].'|'.$rule['level'];
        $actual = collect(Competencies::requirements($current->required_skills))->keyBy($key)->all();
        $requirements = collect(Competencies::requirements($expected['required_skills']))->keyBy($key)->all();
        return $actual == $requirements
            && ShiftPositions::read($current->required_positions) == ShiftPositions::read($expected['required_positions']);
    }
}
