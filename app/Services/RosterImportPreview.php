<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use UnexpectedValueException;

class RosterImportPreview
{
    private const MONTHS = [1 => 'Január', 'Február', 'Március', 'Április', 'Május', 'Június',
        'Július', 'Augusztus', 'Szeptember', 'Október', 'November', 'December'];

    public const COLUMNS = [
        'C' => ['08:00–20:00', 'Műszakvezető'],
        'D' => ['08:00–20:00', 'Átvevős szakorvos'],
        'E' => ['08:00–20:00', 'Junior'],
        'F' => ['08:00–20:00', 'Gyakorlat'],
        'G' => ['11:00–23:00', 'Szakorvos'],
        'H' => ['11:00–23:00', 'Junior'],
        'I' => ['16:00–20:00', 'Kiegészítő hely'],
        'J' => ['20:00–08:00', 'Műszakvezető'],
        'K' => ['20:00–08:00', 'Junior 1'],
        'L' => ['20:00–08:00', 'Junior 2'],
    ];

    public function __construct(private XlsxSheetReader $reader, private DepartmentContext $context) {}

    public function build(string $path, Time $month, array $mapping = [], array $splits = []): array
    {
        return $this->fromCells($this->readCells($path, $month), $month, $mapping, $splits);
    }

    public function readCells(string $path, Time $month): array
    {
        $sheet = $month->year.'. '.self::MONTHS[$month->month];
        $cells = $this->reader->read($path, $sheet);
        return array_filter($cells, function ($cell, $address) use ($month) {
            [$column, $row] = sscanf($address, '%[A-Z]%d');
            return (in_array($column, ['O', 'P'], true) && $row >= 2)
                || in_array($address, ['C3', 'G3', 'I3', 'J3', 'C4', 'D4', 'J4', 'M4'], true)
                || ($row >= 5 && $row <= $month->daysInMonth + 4
                    && ($column === 'A' || $column === 'M' || isset(self::COLUMNS[$column])));
        }, ARRAY_FILTER_USE_BOTH);
    }

    public function fromCells(array $cells, Time $month, array $mapping = [], array $splits = []): array
    {
        $sheet = $month->year.'. '.self::MONTHS[$month->month];
        $value = fn ($address) => $cells[$address]['value'] ?? '';
        if ($this->key($value('M4')) !== 'távol' || $this->key($value('C4')) !== 'műszakvezető'
            || $this->key($value('J4')) !== 'műszakvezető' || !str_contains($this->key($value('D4')), 'átv')) {
            throw new UnexpectedValueException('A lap oszlopai eltérnek a támogatott SBO ügyeleti sablontól.');
        }
        foreach (['C' => '08h-20h', 'G' => '11h-23h', 'I' => '16h-20h', 'J' => 'éjszaka20h-08h'] as $column => $expected) {
            if (preg_replace('/\s+/u', '', $this->key($value($column.'3'))) !== $expected) {
                throw new UnexpectedValueException('A műszaksáv időpontja eltér a támogatott sablontól: '.$column.'3.');
            }
        }

        $legend = [];
        for ($row = 2; $row <= 200; $row++) {
            $code = $value('O'.$row);
            $name = $value('P'.$row);
            if ($code !== '' && $name !== '') {
                $legend[$this->key($code)][$this->key($name)] = $name;
            }
        }

        $staff = $this->context->people()->where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'role', 'import_code', 'import_code_key'])->keyBy('id');
        $people = $staff->pluck('name', 'id')->groupBy(fn ($name) => StaffImportCode::nameKey($name), true);
        $coded = $staff->whereNotNull('import_code_key')->pluck('id', 'import_code_key');
        $overrides = [];
        foreach ($mapping as $code => $id) {
            if ($id === null || $id === '') continue;
            if (! preg_match('/^'.StaffImportCode::PATTERN.'$/uD', (string) $code) || ! $staff->has($id)) {
                throw new UnexpectedValueException('Az egyeztetéshez válassz aktív munkatársat a jelenlegi osztályról.');
            }
            $overrides[$this->key($code)] = (int) $id;
        }
        $reconciliation = [];
        $assignments = [];
        $splitCandidates = [];
        $appliedSplits = [];
        $absences = [];
        $questions = [];
        $question = function (string $cell, string $message) use (&$questions): void {
            $questions[$cell][] = $message;
        };
        $resolve = function (string $code, string $cell) use ($legend, $people, $staff, $coded, $overrides, $question, &$reconciliation): ?array {
            $key = $this->key($code);
            $names = $legend[$key] ?? [];
            $name = count($names) === 1 ? reset($names) : null;
            $matches = $name === null ? collect() : ($people[StaffImportCode::nameKey($name)] ?? collect());
            $override = $overrides[$key] ?? null;
            $codeMatch = $coded[StaffImportCode::lookupKey($code)] ?? null;
            $nameMatch = $matches->count() === 1 ? $matches->keys()->first() : null;
            $contradiction = $codeMatch !== null && ($nameMatch !== null && $nameMatch !== $codeMatch || count($names) > 1);
            $automatic = $contradiction ? null : ($codeMatch ?? $nameMatch);
            if ($automatic === null || $override !== null) {
                $reconciliation[$key] ??= ['code' => $code, 'names' => array_values($names), 'selected' => $override, 'cells' => []];
                $reconciliation[$key]['cells'][$cell] = $cell;
            }
            if ($override === null && $automatic === null) {
                $message = match (true) {
                    $contradiction => 'Az Excel-kód és a munkafüzet névjegyzéke eltér: '.$code.'.',
                    count($names) > 1 => 'A monogramhoz több név tartozik: '.$code.'.',
                    $name === null => 'A névjegyzékben nincs ilyen monogram: '.$code.'.',
                    $matches->isEmpty() => 'A névhez nincs egyező aktív munkatárs ebben az SBOard-osztályban: '.$name.'.',
                    default => 'A névhez több aktív munkatárs tartozik az osztályban: '.$name.'.',
                };
                $question($cell, $message);
                if ($name === null) return null;
            }
            $person = $override ?? $automatic;
            return ['code' => $code, 'name' => $name, 'person' => $person,
                'profile' => $person === null ? null : $staff[$person]->name, 'manual' => $override !== null, 'byCode' => $override === null && $automatic !== null && $codeMatch !== null];
        };

        // A rögzített elrendezésben az első napi sor az 5. sor.
        for ($number = 1; $number <= $month->daysInMonth; $number++) {
            $row = $number + 4;
            if (! preg_match('/^[0-9]+(?:[.]0+)?$/D', $value('A'.$row)) || (int) $value('A'.$row) !== $number) {
                throw new UnexpectedValueException('A lap dátumsora eltér a kiválasztott hónaptól (A'.$row.').');
            }
            $date = $month->setDay($number)->toDateString();
            foreach (self::COLUMNS as $column => [$time, $position]) {
                $cell = $column.$row;
                $raw = $value($cell);
                $compound = ($cells[$cell]['unsupported'] ?? false) || ($raw !== '' && ! preg_match('/^'.StaffImportCode::PATTERN.'$/uD', $raw));
                if ($raw !== '' || $compound) {
                    $splitCandidates[$cell] = compact('date', 'position', 'time', 'raw', 'compound')
                        + ['bounds' => ImportShiftHandoff::bounds($date, $time)];
                }
                if (isset($splits[$cell], $splitCandidates[$cell])) {
                    [$parts, $messages] = ImportShiftHandoff::check($cell, $splits[$cell], $splitCandidates[$cell]['bounds'], $staff);
                    $appliedSplits[$cell] = $parts;
                    foreach ($messages as $message) {
                        $question($cell, $message);
                    }
                    foreach ($parts as $part) {
                        $assignments[] = compact('cell', 'date', 'position', 'time') + [
                            'code' => null, 'name' => null, 'manual' => true, 'person' => (int) $part['person'],
                            'profile' => $staff[$part['person']]->name, 'bounds' => [$part['from'], $part['until']],
                            'presence' => Time::parse($part['from'], RosterRules::ZONE)->format('m.d. H:i').'–'
                                .Time::parse($part['until'], RosterRules::ZONE)->format('m.d. H:i'),
                        ];
                    }
                } elseif ($compound) {
                    $question($cell, 'A kiosztás képletet vagy összetett jelölést tartalmaz. Egyeztesd külön a személyt és az időt.'
                        .($raw !== '' ? ' Cellatartalom: '.mb_substr($raw, 0, 120).'.' : ''));
                } elseif ($raw !== '' && ($person = $resolve($raw, $cell)) !== null) {
                    $assignments[] = $person + compact('cell', 'date', 'position', 'time');
                }
            }

            $cell = 'M'.$row;
            if ($cells[$cell]['unsupported'] ?? false) {
                $question($cell, 'A Távol cella képletet vagy hibát tartalmaz.');
                continue;
            }
            $tokens = preg_split('/[\s,;.]+/u', $value($cell), flags: PREG_SPLIT_NO_EMPTY);
            foreach (array_unique($tokens) as $token) {
                if (! preg_match('/^('.StaffImportCode::PATTERN.')(?:-([né]))?$/iuD', $token, $parts)) {
                    $question($cell, 'Ismeretlen Távol jelölés: '.$token.'.');
                    continue;
                }
                $scope = match (mb_strtolower($parts[2] ?? '')) {
                    'n' => 'day', 'é' => 'night', default => 'all',
                };
                if (($person = $resolve($parts[1], $cell)) !== null) {
                    $absences[] = $person + compact('cell', 'date', 'scope');
                }
            }
        }

        if (array_diff_key($splits, $appliedSplits) !== []) {
            throw new UnexpectedValueException('Váltás csak a kiválasztott lap kitöltött műszakcellájához adható meg.');
        }

        $identity = fn ($entry) => $entry['person'] === null ? 'code:'.$this->key($entry['code']) : 'person:'.$entry['person'];
        $blocks = [];
        foreach ($absences as $absence) {
            $blocks[$absence['date']][$identity($absence)][] = $absence;
        }
        foreach ($assignments as $assignment) {
            foreach ($blocks[$assignment['date']][$identity($assignment)] ?? [] as $absence) {
                $type = str_starts_with($assignment['time'], '20:00') ? 'night' : 'day';
                if ($absence['scope'] === 'all' || $absence['scope'] === $type) {
                    $question($assignment['cell'], 'A kiosztás az aznapi Távol jelölésbe ütközik ('.$absence['cell'].').');
                }
            }
        }
        foreach ($questions as &$messages) {
            $messages = array_values(array_unique($messages));
        }
        unset($messages);

        uksort($reconciliation, 'strnatcasecmp');
        return compact('sheet', 'assignments', 'absences', 'questions', 'reconciliation', 'staff', 'splitCandidates', 'appliedSplits');
    }

    private function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

}
