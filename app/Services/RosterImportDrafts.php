<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class RosterImportDrafts
{
    public function __construct(private DepartmentContext $context) {}

    public function query(int $owner, string $month): Builder
    {
        return DB::table('roster_import_drafts')->where([
            'department_id' => $this->context->id(), 'user_id' => $owner, 'month' => $month,
        ]);
    }

    public function read(object $draft): array
    {
        try {
            return json_decode(Crypt::decryptString($draft->payload), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new UnexpectedValueException('A mentett piszkozat nem olvasható.');
        }
    }

    public function save(int $owner, string $month, int $version, array $payload): void
    {
        $record = ['payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'updated_at' => now()];
        try {
            if ($version === 0) {
                DB::table('roster_import_drafts')->insert($record + [
                    'department_id' => $this->context->id(), 'user_id' => $owner, 'month' => $month,
                    'version' => 1, 'created_at' => now(),
                ]);

                return;
            }
            if ($this->query($owner, $month)->where('version', $version)->update($record + ['version' => $version + 1])) {
                return;
            }
        } catch (UniqueConstraintViolationException) {
            // Egy másik ablakból időközben már mentettek piszkozatot.
        }

        throw new UnexpectedValueException('A piszkozat időközben változott. Nyisd meg újra a mentett piszkozatot.');
    }
}
