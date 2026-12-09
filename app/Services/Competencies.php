<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class Competencies
{
    public static function encode(mixed $text, string $field, bool $requirements = false): string
    {
        if (is_array($text) && count($text) <= 100) {
            $lines = [];
            foreach ($text as $row) {
                if (! is_array($row) || ! is_string($row['name'] ?? '') || ! is_scalar($row['level'] ?? '')
                    || ($requirements && ! is_scalar($row['count'] ?? '')) || preg_match('/[,|\r\n]/u', $row['name'] ?? '')) {
                    throw ValidationException::withMessages([$field => 'Ellenőrizd a kompetenciasorokat.']);
                }
                $name = trim($row['name'] ?? '');
                if ($name !== '') {
                    $lines[] = $name.' | '.($row['level'] ?? '').($requirements ? ' | '.($row['count'] ?? '') : '');
                }
            }
            $text = implode("\n", $lines);
        }
        if ($text !== null && (! is_string($text) || mb_strlen($text) > 4000)) {
            throw ValidationException::withMessages([$field => 'Ellenőrizd a kompetencialista méretét és formátumát.']);
        }
        $entries = [];
        foreach (preg_split('/[,\r\n]+/u', $text ?? '') as $line) {
            $parts = array_map('trim', explode('|', $line));
            $name = mb_strtolower($parts[0]);
            if ($name === '') {
                if (count($parts) === 1) continue;
                throw ValidationException::withMessages([$field => 'A kompetencia neve kötelező.']);
            }
            $limit = $requirements ? 3 : 2;
            if (mb_strlen($name) > 120 || count($parts) > $limit
                || (isset($parts[1]) && ! preg_match('/^(?:[1-9]|10)$/D', $parts[1]))
                || (isset($parts[2]) && ! preg_match('/^(?:[1-9][0-9]?|100)$/D', $parts[2]))) {
                throw ValidationException::withMessages([$field => $requirements
                    ? 'Válassz 1–10 közötti minimumszintet és 1–100 közötti létszámot.'
                    : 'Minden megadott kompetenciához válassz 1–10 közötti szintet.']);
            }
            $entry = isset($parts[1]) ? ['name' => $name, 'level' => (int) $parts[1]] : $name;
            if (is_array($entry) && $requirements) {
                $entry['count'] = (int) ($parts[2] ?? 1);
            }
            $key = $requirements ? $name.'|'.($entry['level'] ?? 1) : $name;
            if (isset($entries[$key]) && $entries[$key] !== $entry) {
                throw ValidationException::withMessages([$field => ($requirements ? 'A kompetencia ugyanazon a szinten csak egyszer adható meg: '
                    : 'Egy kompetenciához egy szint adható meg: ').$name.'.']);
            }
            $entries[$key] = $entry;
        }
        ksort($entries);
        return json_encode(array_values($entries), JSON_THROW_ON_ERROR);
    }

    public static function levels(string $json): array
    {
        $levels = [];
        foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $entry) {
            $levels[is_string($entry) ? $entry : $entry['name']] = is_string($entry) ? 1 : $entry['level'];
        }
        return $levels;
    }

    public static function requirements(string $json): array
    {
        $rules = [];
        foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $entry) {
            $rules[] = is_string($entry) ? ['name' => $entry, 'level' => 1, 'count' => 1, 'graded' => false]
                : ['name' => $entry['name'], 'level' => $entry['level'], 'count' => $entry['count'], 'graded' => true];
        }
        return $rules;
    }

}
