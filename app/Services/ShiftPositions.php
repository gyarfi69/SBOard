<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShiftPositions
{
    public const QUALIFICATIONS = [
        'supervisor' => 'Kijelölt felügyelő',
        'doctor' => 'Szakorvos',
        'medical' => 'Szakorvos vagy rezidens',
        'resident' => 'Rezidens',
        'nurse' => 'Szakdolgozó',
        'other' => 'Egyéb munkatárs',
        'any' => 'Bármely munkatárs',
    ];

    public static function encode(mixed $input): string
    {
        $rows = Validator::make(['positions' => $input ?? []], [
            'positions' => 'present|array|max:32',
            'positions.*' => 'array:label,qualification,count,skill,level',
            'positions.*.label' => 'required|string|max:80|distinct:ignore_case',
            'positions.*.qualification' => ['required', Rule::in(array_keys(self::QUALIFICATIONS))],
            'positions.*.count' => 'required|integer|between:1,32',
            'positions.*.skill' => 'nullable|string|max:120',
            'positions.*.level' => 'required|integer|between:1,10',
        ], [
            'positions.*.label.required' => 'Adj nevet minden hozzáadott műszakhelynek.',
            'positions.*.label.distinct' => 'Adj külön nevet az eltérő műszakhelyeknek. Azonos helyekből a létszámot növeld.',
        ])->validate()['positions'];
        if (array_sum(array_column($rows, 'count')) > 32) {
            throw ValidationException::withMessages(['positions' => 'Egy műszakhoz legfeljebb 32 nevesített hely adható meg.']);
        }

        return json_encode(array_values(array_map(fn ($row) => [
            'label' => trim($row['label']),
            'qualification' => $row['qualification'],
            'count' => (int) $row['count'],
            'skill' => mb_strtolower(trim($row['skill'] ?? '')),
            'level' => (int) $row['level'],
        ], $rows)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public static function read(?string $json): array
    {
        return $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function eligible(array $requirement, object $person, array $levels): bool
    {
        $qualification = match ($requirement['qualification']) {
            'any' => true,
            'medical' => in_array($person->role, ['doctor', 'resident'], true),
            'supervisor' => $person->role === 'doctor' && $person->supervisor,
            default => $person->role === $requirement['qualification'],
        };
        return $qualification && ($requirement['skill'] === '' || ($levels[$requirement['skill']] ?? 0) >= $requirement['level']);
    }

    public static function match(array $requirements, Collection $people, Collection $levels, array $pinned = []): array
    {
        $places = [];
        foreach ($requirements as $index => $requirement) {
            $candidates = $people->filter(fn ($person) => (! isset($pinned[$person->id]) || $pinned[$person->id] === $requirement['label'])
                && self::eligible($requirement, $person, $levels[$person->id] ?? []))
                ->sortBy(fn ($person) => isset($pinned[$person->id]) ? 0 : 1)->pluck('id')->all();

            for ($i = 0; $i < $requirement['count']; $i++) {
                $places[] = ['requirement' => $index, 'candidates' => $candidates];
            }
        }

        $owners = [];
        foreach (array_keys($places) as $place) {
            $visited = [];
            self::fill($place, $places, $owners, $visited);
        }

        $groups = array_map(fn ($row) => ['label' => $row['label'], 'needed' => $row['count'], 'people' => []], $requirements);
        foreach ($owners as $person => $place) {
            $groups[$places[$place]['requirement']]['people'][] = $person;
        }

        return $groups;
    }

    private static function fill(int $place, array $places, array &$owners, array &$visited): bool
    {
        foreach ($places[$place]['candidates'] as $person) {
            if (isset($visited[$person])) {
                continue;
            }
            $visited[$person] = true;
            if (! isset($owners[$person]) || self::fill($owners[$person], $places, $owners, $visited)) {
                $owners[$person] = $place;

                return true;
            }
        }

        return false;
    }
}
