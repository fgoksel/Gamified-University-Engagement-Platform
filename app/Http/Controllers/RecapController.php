<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\BadgeAward;
use App\Models\Event;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use App\Services\AreaLeaderboards;
use App\Services\CategoryList;
use App\Services\LeaderboardStandings;
use App\Services\PointCalculationService;
use App\Services\Powers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The semester recap (Sprint 5, U24) and the activity summary to print (U25), both waiting for the
 * professor's answer to P4 and switched off until then (Task #179). Neither ever looks like an
 * official transcript: they say Campus Engage and list only what the ledger verified.
 */
class RecapController extends Controller
{
    public function recap(Request $request, Powers $powers): Response
    {
        $user = $this->student($request, $powers);
        $semester = $request->filled('semester')
            ? Semester::query()->find($request->integer('semester'))
            : Semester::query()->where('status', 'active')->orderByDesc('starts_at')->first();
        abort_if($semester === null, 404);

        $credits = $this->credits($user)->where('semester_id', $semester->id);
        $totals = app(PointCalculationService::class)->studentTotals($user->id, $semester->id);
        $categories = app(CategoryList::class);

        return Inertia::render('Recap/Show', [
            'name' => $user->name,
            'semester' => ['id' => $semester->id, 'name' => $semester->name],
            'semesters' => Semester::query()->whereIn('status', ['active', 'archived'])->orderByDesc('starts_at')->get(['id', 'name'])->toArray(),
            'events' => $credits->count(),
            'points' => (int) ($totals['total'] ?? 0),
            'byCategory' => collect($totals)->except('total')->filter()->map(fn (int $points, string $slug) => [
                'name' => $categories->name($slug) ?? $slug, 'points' => $points,
            ])->values()->all(),
            'badges' => BadgeAward::query()->where('student_id', $user->id)
                ->whereBetween('awarded_at', [$semester->starts_at->startOfDay(), $semester->ends_at->endOfDay()])
                ->with('badge:id,name')->get()->pluck('badge.name')->filter()->values()->all(),
            'bestPlace' => $this->bestPlace($user),
        ]);
    }

    public function summary(Request $request, Powers $powers): Response
    {
        $user = $this->student($request, $powers);
        $reflections = DB::table('reflections')->where('user_id', $user->id)->pluck('text', 'event_id');
        $badges = BadgeAward::query()->where('student_id', $user->id)->with('badge:id,event_id,name')->get()
            ->filter(fn (BadgeAward $award) => $award->badge !== null)
            ->mapWithKeys(fn (BadgeAward $award) => [$award->badge->event_id => $award->badge->name]);

        return Inertia::render('Recap/Summary', [
            'name' => $user->name,
            'neptun' => $user->neptun_code,
            'printedOn' => now()->translatedFormat('j F Y'),
            'rows' => $this->credits($user)->map(fn (PointTransaction $credit) => [
                'event_id' => $credit->event_id,
                'title' => $credit->event?->title,
                'area' => $credit->event?->owningTopic?->title,
                'date' => $credit->event?->event_starts_at?->translatedFormat('j M Y'),
                'points' => (int) $credit->points,
                'badge' => $badges[$credit->event_id] ?? null,
                'reflection' => $reflections[$credit->event_id] ?? null,
            ])->values()->all(),
            'total' => (int) $this->credits($user)->sum('points'),
        ]);
    }

    public function reflect(Request $request, Event $event, Powers $powers): RedirectResponse
    {
        $user = $this->student($request, $powers);
        abort_unless($this->credits($user)->contains('event_id', $event->id), 404);

        $data = $request->validate(['text' => ['nullable', 'string', 'max:500']]);
        $text = trim((string) ($data['text'] ?? ''));

        $text === ''
            ? DB::table('reflections')->where(['user_id' => $user->id, 'event_id' => $event->id])->delete()
            : DB::table('reflections')->updateOrInsert(['user_id' => $user->id, 'event_id' => $event->id], ['text' => $text, 'updated_at' => now(), 'created_at' => now()]);

        return back()->with('success', __('recap.summary.reflection_saved'));
    }

    private function student(Request $request, Powers $powers): User
    {
        abort_unless(Setting::isOn(Feature::Recap), 404);
        abort_unless($powers->earnsPoints($request->user()), 403);

        return $request->user();
    }

    /**
     * The verified credits of a student that still count: not taken back, oldest first.
     *
     * @return Collection<int, PointTransaction>
     */
    private function credits(User $user): Collection
    {
        return PointTransaction::query()
            ->where('student_id', $user->id)
            ->where('type', PointTransaction::CREDIT)
            ->whereNotExists(fn ($reversal) => $reversal->from('point_transactions as reversals')->whereColumn('reversals.reversal_of_id', 'point_transactions.id'))
            ->with('event.owningTopic:id,title')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * The student's best place on any leaderboard they can see, with its name.
     *
     * @return array{rank: int, board: string}|null
     */
    private function bestPlace(User $user): ?array
    {
        $best = null;

        foreach (app(AreaLeaderboards::class)->openTo($user) as $board) {
            $standings = app(LeaderboardStandings::class);
            $place = $standings->place($standings->ranked($board), $user);

            if ($place !== null && ($best === null || $place['rank'] < $best['rank'])) {
                $best = ['rank' => $place['rank'], 'board' => $board->name];
            }
        }

        return $best;
    }
}
