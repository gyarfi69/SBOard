<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StaffTablePage
{
    private const PAGE_SIZE = 25;

    public const MIN_SEARCH_LENGTH = 3;
    public const ROLE_LABELS = ['doctor' => 'Szakorvos', 'resident' => 'Rezidens', 'nurse' => 'Szakdolgozó', 'other' => 'Egyéb'];

    public static function filters(Request $request, string $table, array $columns): array
    {
        return array_filter($request->validate([
            $table.'_role' => 'nullable|in:'.implode(',', array_keys(self::ROLE_LABELS)),
            $table.'_sort' => 'nullable|in:'.implode(',', $columns),
            $table.'_direction' => 'nullable|in:asc,desc',
        ]));
    }

    public static function ordered(Collection $people, string $table, array $filters, array $metrics = []): Collection
    {
        if (isset($filters[$table.'_role'])) $people = $people->where('role', $filters[$table.'_role']);
        $column = $filters[$table.'_sort'] ?? 'name';
        $descending = ($filters[$table.'_direction'] ?? 'asc') === 'desc' && isset($filters[$table.'_sort']);
        return $people->sortBy([
            function ($first, $second) use ($column, $metrics, $descending) {
                $value = fn ($person) => match ($column) {
                    'role' => self::searchKey(self::ROLE_LABELS[$person->role] ?? ''),
                    'name' => self::searchKey($person->name),
                    default => $metrics[$column]($person),
                };
                return ($value($first) <=> $value($second)) * ($descending ? -1 : 1);
            },
            fn ($first, $second) => [self::searchKey($first->name), $first->id] <=> [self::searchKey($second->name), $second->id],
        ]);
    }

    public static function term(Request $request, string $table): string
    {
        $field = $table.'_q';
        $term = trim($request->validate([$field => 'nullable|string|max:120'])[$field] ?? '');
        return mb_strlen($term) >= self::MIN_SEARCH_LENGTH ? $term : '';
    }

    public static function matching(Collection $people, string $term, bool $nameOnly = false): Collection
    {
        if ($term === '') return $people;

        $search = self::searchKey($term);
        if ($search === '') return $people->take(0);

        return $people->filter(fn ($person) =>
            str_contains(self::searchKey($person->name), $search)
            || (! $nameOnly && str_contains(self::searchKey($person->import_code ?? ''), $search)));
    }

    private static function searchKey(string $value): string
    {
        return Str::lower(Str::ascii($value, 'hu'));
    }

    public static function profileContext(LengthAwarePaginator $page, string $term): array
    {
        $query = $page->getOptions()['query'];
        $prefix = substr($page->getPageName(), 0, -5);
        $context = array_filter([
            'staff_q' => $term, 'staff_size' => ($query[$prefix.'_size'] ?? null) === 'all' ? 'all' : null,
            'staff_page' => $page->currentPage() > 1 ? $page->currentPage() : null,
        ]);
        foreach (['role', 'sort', 'direction'] as $field) {
            if (isset($query[$prefix.'_'.$field])) $context['staff_'.$field] = $query[$prefix.'_'.$field];
        }
        return $context;
    }

    public static function for(Request $request, Collection $people, string $table, string $fragment, array $context = []): LengthAwarePaginator
    {
        $size = $table.'_size';
        $pageName = $table.'_page';
        $input = $request->validate([
            $size => 'nullable|in:25,all',
            $pageName => 'nullable|integer|min:1',
        ]);
        $all = ($input[$size] ?? null) === 'all';
        $total = $people->count();
        $perPage = $all ? max(1, $total) : self::PAGE_SIZE;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = $all ? 1 : min((int) ($input[$pageName] ?? 1), $lastPage);
        return new LengthAwarePaginator($people->forPage($page, $perPage), $total, $perPage, $page, [
            'path' => $request->url(), 'pageName' => $pageName, 'query' => $context + [$size => $all ? 'all' : '25'],
            'fragment' => $fragment,
        ]);
    }
}
