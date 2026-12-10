<?php

namespace App\Http\Controllers;

use App\Services\DepartmentContext;
use App\Services\RosterMatrix;
use App\Services\RosterRules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;

class RosterMatrixController
{
    public function __invoke(Request $request, RosterMatrix $matrix, DepartmentContext $context)
    {
        $input = $request->validate(['month' => 'nullable|date_format:Y-m', 'format' => 'nullable|in:csv']);
        $start = Time::parse(isset($input['month']) ? $input['month'].'-01' : 'today', RosterRules::ZONE)->startOfMonth();
        $data = $matrix->month($start);
        if (! isset($input['format'])) {
            return response()->view('roster-matrix', $data)->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($data) {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            $write = function (array $row) use ($output): void {
                // A név és a sabloncím felhasználói szöveg, Excelben is szövegként kezeljük.
                $row = array_map(fn ($value) => preg_match('/^[\s\x{FEFF}]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value, $row);
                fputcsv($output, $row, ';', '"', '', "\r\n");
            };
            $headers = ['Dátum', 'Nap'];
            foreach ($data['groups'] as $group) {
                foreach ($group['columns'] as $label) {
                    $headers[] = $group['label'].' · '.$group['area'].' · '.$group['time'].' · '.$label;
                }
            }
            if ($data['showAbsences']) {
                $headers[] = 'Távol';
            }
            $headers[] = 'Szabályjelzések';
            $write($headers);
            foreach ($data['days'] as $date => $day) {
                $row = [$date, $day['day']->locale('hu')->isoFormat('dddd')];
                foreach ($data['groups'] as $key => $group) {
                    foreach (array_keys($group['columns']) as $column) {
                        $entries = $day['cells'][$key][$column] ?? [];
                        $row[] = implode(' / ', array_map(fn ($entry) => ($entry['time'] ? $entry['time'].': ' : '').$entry['text'], $entries));
                    }
                }
                if ($data['showAbsences']) {
                    $row[] = implode(' / ', $day['absence']);
                }
                $row[] = implode(' / ', array_column($day['issues'], 'text'));
                $write($row);
            }
            fclose($output);
        }, 'sboard-'.$context->department->slug.'-'.$start->format('Y-m').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
