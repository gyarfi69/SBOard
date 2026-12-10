<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DepartmentContext
{
    public ?object $department = null;
    public ?string $role = null;

    public function canPlan(): bool
    {
        return in_array($this->role, ['planner', 'manager'], true);
    }

    public const ROSTER_GROUPS = [
        'medical' => ['doctor', 'resident'],
        'nursing' => ['nurse'],
    ];

    public function rosterGroup(): ?string
    {
        return match ($this->role) {
            'medical_lead' => 'medical',
            'nursing_lead' => 'nursing',
            default => null,
        };
    }

    public function canAssign(string $role): bool
    {
        $group = $this->rosterGroup();
        return $this->canPlan() || ($group !== null && in_array($role, self::ROSTER_GROUPS[$group], true));
    }

    public function canManagePairing(): bool
    {
        return $this->role === 'manager';
    }

    public function id(): int
    {
        return $this->department->id ?? throw new LogicException('Department context must be set.');
    }

    public function people(): Builder
    {
        return DB::table('people')->where('department_id', $this->id());
    }

    public function shifts(): Builder
    {
        return DB::table('shifts')->where('department_id', $this->id());
    }

    public function templates(): Builder
    {
        return DB::table('shift_templates')->where('department_id', $this->id());
    }

    public function personRows(string $table): Builder
    {
        return DB::table($table)->whereIn('person_id', $this->people()->select('id'));
    }

    public function ruleForPerson(bool $active = false): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('people', 'id')->where(function ($query) use ($active) {
            $query->where('department_id', $this->id());
            if ($active) {
                $query->where('active', true);
            }
        });
    }
}
