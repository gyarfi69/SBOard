<?php

namespace App\Services;

use Illuminate\Support\Collection;
use UnexpectedValueException;

class ImportStaffDirectory
{
    public function __construct(private DepartmentContext $context) {}

    public function preview(array $cells, Collection $staff, array $choices): array
    {
        $names = $staff->pluck('name', 'id')->groupBy(fn ($name) => StaffImportCode::nameKey($name), true);
        $owners = $this->context->people()->whereNotNull('import_code_key')->pluck('id', 'import_code_key');
        $rows = [];
        for ($number = 2; $number <= 200; $number++) {
            $cell = 'O'.$number;
            $code = $cells[$cell]['value'] ?? '';
            $name = $cells['P'.$number]['value'] ?? '';
            $unsupported = ($cells[$cell]['unsupported'] ?? false) || ($cells['P'.$number]['unsupported'] ?? false);
            if ($code === '' && $name === '' && ! $unsupported) continue;

            $key = StaffImportCode::lookupKey($code);
            $matches = $name === '' ? collect() : ($names[StaffImportCode::nameKey($name)] ?? collect());
            $person = $matches->count() === 1 ? $matches->keys()->first() : null;
            $owner = $owners[$key] ?? null;
            $reason = match (true) {
                $unsupported => 'A névjegyzékben képlet vagy hibás cella szerepel.',
                ! preg_match('/^'.StaffImportCode::PATTERN.'$/uD', $code) => 'Hiányzó vagy érvénytelen Excel-kód.',
                $name === '' => 'A névjegyzékben hiányzik a név.',
                $matches->isEmpty() => 'Nincs egyező aktív munkatárs az osztályban.',
                $matches->count() > 1 => 'A névhez több aktív munkatárs tartozik.',
                $owner !== null && (int) $owner !== (int) $person => 'A kód már másik osztályprofilhoz tartozik.',
                $staff[$person]->import_code !== null && $owner === null => 'A munkatársnak már van másik Excel-kódja.',
                default => null,
            };
            $rows[$cell] = compact('cell', 'code', 'name', 'key', 'person', 'owner', 'reason', 'unsupported');
        }

        $codeCounts = collect($rows)->where('code', '!=', '')->countBy('key');
        $staffCounts = collect($rows)->whereNotNull('person')->countBy('person');
        foreach ($rows as $cell => &$row) {
            $row['selectable'] = ! $row['unsupported'] && preg_match('/^'.StaffImportCode::PATTERN.'$/uD', $row['code'])
                && ($codeCounts[$row['key']] ?? 0) === 1;
            if (($codeCounts[$row['key']] ?? 0) > 1) {
                $row['reason'] = 'Az Excel-kód több névjegyzéksorban szerepel.';
            } elseif ($row['reason'] === null && ($staffCounts[$row['person']] ?? 0) > 1) {
                $row['reason'] = 'A munkatárshoz több névjegyzéksor illik. Válassz egyetlen kódot.';
            }

            $choice = $choices[$cell] ?? null;
            if ($choice !== null && ! $staff->has($choice)) {
                throw new UnexpectedValueException('A névjegyzék egyeztetéséhez válassz aktív munkatársat a jelenlegi osztályról.');
            }
            $row['selected'] = $choice === null ? null : (int) $choice;
            if ($row['selected'] !== null && $row['person'] !== null && $row['selected'] !== (int) $row['person']) {
                $row['reason'] ??= 'A választott munkatárs eltér a füzet szerinti névegyezéstől.';
            }
            $row['existing'] = $row['person'] !== null && (int) $row['owner'] === (int) $row['person'];
        }
        unset($row);

        if (array_diff_key($choices, $rows) !== []) {
            throw new UnexpectedValueException('Csak a kiválasztott lap névjegyzékének sorai egyeztethetők.');
        }
        $plannedCounts = collect($rows)->whereNotNull('selected')->countBy('selected');
        foreach ($rows as &$row) {
            $row['blocker'] = null;
            if ($row['selected'] === null) continue;
            $row['blocker'] = match (true) {
                ! $row['selectable'] => 'A forráscellában lévő kódot előbb tisztázni kell.',
                ($plannedCounts[$row['selected']] ?? 0) > 1 => 'Ugyanahhoz a munkatárshoz több kódot jelöltél ki.',
                $row['owner'] !== null && (int) $row['owner'] !== $row['selected'] => 'A kód jelenleg másik osztályprofilhoz tartozik.',
                default => null,
            };
        }
        unset($row);

        return [
            'matches' => array_filter($rows, fn ($row) => $row['reason'] === null),
            'pending' => array_filter($rows, fn ($row) => $row['reason'] !== null),
            'planned' => array_filter($rows, fn ($row) => $row['selected'] !== null),
        ];
    }
}
