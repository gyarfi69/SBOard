<?php

namespace App\Http\Controllers;

use App\Services\RosterRules;
use App\Services\Competencies;
use App\Services\ShiftTemplateCalendar;
use App\Services\ShiftPositions;
use Carbon\CarbonImmutable as Time;
use App\Services\DepartmentContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftTemplateController
{
    public function __construct(private DepartmentContext $context) {}

    public function index(Request $request)
    {
        $month = $this->month($request);
        $edit = $request->validate(['edit' => 'nullable|integer|min:1'])['edit'] ?? null;
        $templates = $this->context->templates()->orderByDesc('active')->orderBy('start_time')->orderBy('label')->get();
        abort_if($edit !== null && ! $templates->contains('id', $edit), 404);
        return view('shift-templates', compact('templates', 'month', 'edit'));
    }

    public function save(Request $request, ?int $template = null)
    {
        $data = $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'label' => 'required|string|max:120',
            'area' => 'required|string|max:120',
            'weekdays' => 'required|array|min:1|max:7',
            'weekdays.*' => 'required|integer|between:1,7|distinct',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'doctor_minimum' => 'required|integer|between:0,100',
            'nurse_minimum' => 'required|integer|between:0,100',
            'required_skills' => 'nullable',
            'positions' => 'sometimes|array',
            'edit_positions' => 'sometimes|accepted',
            'night' => 'required|boolean',
            'supervisor_required' => 'required|boolean',
            'active' => 'required|boolean',
            'version' => $template === null ? 'prohibited' : 'required|integer|min:0',
        ]);
        $weekdays = array_map('intval', $data['weekdays']);
        sort($weekdays);
        $record = [
            'weekdays' => json_encode($weekdays, JSON_THROW_ON_ERROR),
            'required_skills' => Competencies::encode($data['required_skills'] ?? null, 'required_skills', true),
        ] + array_intersect_key($data, array_flip([
            'label', 'area', 'start_time', 'end_time', 'doctor_minimum', 'nurse_minimum', 'night', 'supervisor_required', 'active',
        ]));
        if (isset($data['edit_positions']) || isset($data['positions'])) {
            $record['required_positions'] = ShiftPositions::encode($data['positions'] ?? []);
        }
        if ($template === null) {
            $this->context->templates()->insert($record + ['department_id' => $this->context->id()]);
        } elseif (! $this->context->templates()->where('id', $template)->where('version', $data['version'])
            ->update($record + ['version' => $data['version'] + 1])) {
            throw ValidationException::withMessages(['version' => 'A sablon időközben változott. Ellenőrizd a friss beállításokat.']);
        }

        return redirect()->route('shift-templates', ['month' => $data['month'] ?? null])->with('status', 'Műszaksablon mentve.');
    }

    public function preview(Request $request, ShiftTemplateCalendar $calendar)
    {
        $month = $this->month($request);
        $rows = $calendar->preview($month);
        return view('shift-template-preview', compact('month', 'rows') + ['fingerprint' => $calendar->fingerprint($rows)]);
    }

    public function apply(Request $request, ShiftTemplateCalendar $calendar)
    {
        $month = $this->month($request);
        $data = $request->validate(['fingerprint' => 'required|string|size:64']);
        $count = DB::transaction(function () use ($month, $data, $calendar) {
            $this->context->templates()->orderBy('id')->lockForUpdate()->pluck('id');
            $this->context->shifts()->orderBy('id')->lockForUpdate()->pluck('id');
            $rows = $calendar->preview($month);
            if (! hash_equals($calendar->fingerprint($rows), $data['fingerprint'])) {
                throw ValidationException::withMessages(['fingerprint' => 'A sablonok vagy a beosztás időközben változtak. Ellenőrizd újra az előnézetet.']);
            }
            $new = array_column(array_filter($rows, fn ($row) => $row['state'] === 'new'), 'shift');
            foreach (array_chunk($new, 100) as $chunk) {
                $this->context->shifts()->insert($chunk);
            }
            return count($new);
        });

        return redirect()->route('roster', ['view' => 'month', 'date' => $month->toDateString()])
            ->with('status', $count.' műszak létrehozva sablonból.');
    }

    private function month(Request $request): Time
    {
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? null;
        return Time::parse($month ? $month.'-01' : 'today', RosterRules::ZONE)->startOfMonth();
    }
}
