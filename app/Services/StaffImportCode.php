<?php

namespace App\Services;

class StaffImportCode
{
    public const PATTERN = '[\p{L}][\p{L}\p{Nd}]{0,39}';

    public static function nameKey(string $name): string
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));

        return preg_replace('/^dr\.\s*/u', '', $name);
    }

    public static function lookupKey(string $code): string
    {
        return hash('sha256', mb_strtolower(trim($code)));
    }

    public static function fields(array $input): array
    {
        if (! array_key_exists('import_code', $input)) return [];
        $code = $input['import_code'];
        return ['import_code' => $code, 'import_code_key' => $code === null ? null : self::lookupKey($code)];
    }
}
