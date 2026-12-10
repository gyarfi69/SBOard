<?php

namespace App\Services;

use Carbon\CarbonImmutable as Time;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ShiftRequests
{
    public const KINDS = ['unavailable' => 'Nem elérhető', 'avoid' => 'Inkább nem dolgoznék', 'prefer' => 'Szívesen dolgoznék'];
    public const SCOPES = ['all' => 'Egész nap', 'day' => 'Nappali műszakok', 'night' => 'Éjszakai műszakok'];
    public const MEDICAL_AND_NURSING = ['doctor', 'resident', 'nurse'];

    public function __construct(private DepartmentContext $context) {}

    public function staff(): Builder
    {
        return $this->context->people()->where('active', true)->whereIn('role', self::MEDICAL_AND_NURSING);
    }

    public function ownProfile(int $user): ?object
    {
        return $this->staff()->whereIn('staff_identity_id', DB::table('staff_identities')->where('user_id', $user)->select('id'))->first();
    }

    public function rows(Time $start, Time $end): Builder
    {
        return DB::table('shift_requests')->whereIn('person_id', $this->staff()->select('id'))
            ->where('day', '>=', $start->toDateString())->where('day', '<', $end->toDateString());
    }

    public function planningRows(Time $start, Time $end, ?string $group): Collection
    {
        $staff = $this->staff();
        if ($group !== null) $staff->whereIn('role', DepartmentContext::ROSTER_GROUPS[$group]);
        return $this->rows($start, $end)->whereIn('person_id', $staff->select('id'))
            ->orderBy('day')->orderBy('id')->get();
    }

    public static function scopes(object $shift): array
    {
        return ['shift:'.$shift->id, $shift->night ? 'night' : 'day', 'all'];
    }

    public static function day(object $shift): string
    {
        return Time::parse($shift->starts_at, 'UTC')->tz(RosterRules::ZONE)->toDateString();
    }

    public function forTargets(Collection $targets, Collection $rows): array
    {
        $byDay = $rows->groupBy('day');
        $effects = [];
        foreach ($targets as $id => $shift) {
            $scopes = array_flip(self::scopes($shift));
            $matching = ($byDay[self::day($shift)] ?? collect())
                ->filter(fn ($row) => isset($scopes[$row->scope]) && $row->decision !== 'rejected')
                ->sortBy(fn ($row) => $scopes[$row->scope])->groupBy('person_id');
            foreach ($matching as $person => $items) {
                $approved = $items->where('kind', 'unavailable')->where('decision', 'approved');
                if ($approved->isNotEmpty()) {
                    $effects[$id][$person] = ['blocked' => true, 'priority' => 0, 'requests' => $approved->pluck('id')->all()];
                } else {
                    $first = $items->first();
                    $effects[$id][$person] = ['blocked' => false, 'priority' => $first->kind === 'prefer' ? 1 : -1, 'requests' => [$first->id]];
                }
            }
        }
        return $effects;
    }

    public function outcomes(array $plan, Collection $rows): array
    {
        $targets = collect($plan)->groupBy(fn ($item) => self::day($item['shift']));
        return $rows->map(function ($row) use ($targets) {
            $matching = ($targets[$row->day] ?? collect())->filter(fn ($item) => in_array($row->scope, self::scopes($item['shift']), true));
            $effective = $matching->filter(fn ($item) => in_array($row->id, $item['request_effects'][$row->person_id]['requests'] ?? [], true));
            $assigned = $effective->contains(fn ($item) => in_array((int) $row->person_id, $item['after'], true));
            $status = match (true) {
                $row->kind === 'unavailable' && $row->decision === null => 'Jóváhagyásra vár',
                $row->decision === 'rejected' => 'Elutasítva',
                $matching->isEmpty() => 'Nincs megfelelő célműszak',
                $effective->isEmpty() => 'Másik igény vagy tiltás érvényes',
                $assigned === ($row->kind === 'prefer') => 'Teljesült',
                default => 'Eltérés a tervezetben',
            };
            return ['request' => $row, 'status' => $status];
        })->all();
    }
}
