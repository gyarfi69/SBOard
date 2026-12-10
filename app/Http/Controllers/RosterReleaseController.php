<?php

namespace App\Http\Controllers;

use App\Services\DepartmentContext;
use App\Services\RosterRelease;
use App\Services\RosterRules;
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RosterReleaseController
{
    public function __construct(private DepartmentContext $context, private RosterRelease $release) {}

    public function review(Request $request)
    {
        $this->authorizeReview();
        $month = $this->month($request);
        $group = $this->context->rosterGroup();
        $latest = $this->release->rows($month)->latest('id')->first();
        $draft = $latest?->published_at === null ? $latest : null;
        $working = $this->release->snapshot($month);
        $signature = $this->release->signature($working);
        $snapshot = $draft ? json_decode($draft->snapshot, true, flags: JSON_THROW_ON_ERROR) : null;
        $trial = $snapshot['trial'] ?? null;
        $current = $draft && $trial === null && hash_equals($draft->signature, $signature);
        $canPrepare = $working['has_month_shifts'] && $latest?->signature !== $signature;
        $canPublish = $this->context->role === 'manager' || $request->user()->is_superadmin;
        $versions = $this->release->rows($month)->whereNotNull('published_at')->orderByDesc('version')->get(['version', 'published_at']);
        $actors = $draft ? DB::table('users')->whereIn('id', array_filter([$draft->prepared_by, $draft->medical_by, $draft->nursing_by]))
            ->pluck('name', 'id') : collect();
        return response()->view('roster-release', compact('month', 'group', 'draft', 'snapshot', 'trial', 'current', 'canPrepare', 'canPublish', 'versions', 'actors'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function prepare(Request $request)
    {
        $this->authorizeReview();
        $month = $this->month($request);
        $this->release->prepare($month, $request->user()->id);
        return to_route('roster.release', ['month' => $month->format('Y-m')])->with('status', 'A havi piszkozat jóváhagyásra vár.');
    }

    public function approve(Request $request)
    {
        $group = $this->context->rosterGroup();
        abort_unless($group !== null, 403);
        $month = $this->month($request);
        $input = $request->validate(['revision' => 'required|integer|min:1']);
        $this->release->approve($month, $input['revision'], $request->user()->id, $group);
        return to_route('roster.release', ['month' => $month->format('Y-m')])->with('status', 'Szakmai jóváhagyás rögzítve.');
    }

    public function publish(Request $request)
    {
        abort_unless($this->context->role === 'manager' || $request->user()->is_superadmin, 403);
        $month = $this->month($request);
        $input = $request->validate([
            'revision' => 'required|integer|min:1', 'confirmed' => 'accepted', 'acknowledge_gaps' => 'sometimes|accepted',
        ]);
        $version = $this->release->publish($month, $input['revision'], $request->user()->id, $request->boolean('acknowledge_gaps'));
        return to_route('roster.release', ['month' => $month->format('Y-m')])->with('status', 'A v'.$version.' beosztás közzétéve.');
    }

    public function published(Request $request)
    {
        $month = $this->month($request, false);
        $version = $request->validate(['version' => 'nullable|integer|min:1'])['version'] ?? null;
        $query = $this->release->rows($month)->whereNotNull('published_at');
        $versions = (clone $query)->orderByDesc('version')->get(['version', 'published_at']);
        $selected = $version === null ? $query->orderByDesc('version')->first() : ($query->where('version', $version)->first() ?? abort(404));
        $snapshot = $selected ? json_decode($selected->snapshot, true, flags: JSON_THROW_ON_ERROR) : null;
        return response()->view('published-roster', compact('month', 'versions', 'selected', 'snapshot'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function authorizeReview(): void
    {
        abort_unless($this->context->canPlan() || $this->context->rosterGroup() !== null, 403);
    }

    private function month(Request $request, bool $next = true): Time
    {
        $selected = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? null;
        $current = Time::now(RosterRules::ZONE)->startOfMonth();
        return $selected ? Time::parse($selected.'-01', RosterRules::ZONE) : ($next ? $current->addMonth() : $current);
    }
}
