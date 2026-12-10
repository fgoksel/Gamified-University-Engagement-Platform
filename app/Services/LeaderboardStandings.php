<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Badge;
use App\Models\Leaderboard;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The ranking of a leaderboard, always worked out from the ledger (Task #89).
 *
 * A leaderboard sums the points from events owned in its topic and every topic below it
 * (L1, 27 October), with no periods or semesters (L3). Only students appear, equal points
 * share a rank (1, 2, 2, 4) and reversed points drop out, because a reversal is a negative
 * ledger row. The sums, and their cache, are in PointCalculationService (#55).
 *
 * The rows of view() and top() also carry the students' badges from this board's events (Task #125,
 * N10). Badges never touch ranked(): they change no point, place or order.
 */
class LeaderboardStandings
{
    /** The top places everybody sees (L5, 27 October). */
    public const TOP = 10;

    /** Places above and below the person, for "about 10 places around the student" (L5). */
    public const AROUND = 5;

    public function __construct(private PointCalculationService $points) {}

    /**
     * Every student on the leaderboard, best first, each with the points per category (one
     * property per category of the list, by slug, Task #116). Worked out, and kept for a moment,
     * by PointCalculationService (Task #55).
     *
     * @return Collection<int, object{student_id: int, name: string, neptun_code: ?string, points: int, position: int, rank: int}>
     */
    public function ranked(Leaderboard $board): Collection
    {
        return collect($this->points->areaStandings($board->topic_id))->map(fn (array $row) => (object) $row);
    }

    /**
     * Last week's ranks on this board, while the movement switch is on (Task #179, P2); null when off.
     *
     * @return array<int, int>|null
     */
    private function lastWeek(Leaderboard $board): ?array
    {
        return Setting::isOn(Feature::Movement) ? $this->points->ranksAsOf($board->topic_id, now()->subWeek()) : null;
    }

    /**
     * What the hall screen shows: the top places and how many students are listed. The hall screen
     * needs no login, so its rows carry the columns of Leaderboard::hallColumns(): a Neptun code
     * always, a name only where the system admin switched names on (N13).
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function top(Leaderboard $board): array
    {
        $ranked = $this->ranked($board);
        $columns = $board->hallColumns();
        $shown = $ranked->take(self::TOP);
        // Whatever the name columns: with names off (N13), the badges still show (Task #125).
        $badges = $this->badgesFor($board, $shown);
        $before = $this->lastWeek($board);

        return [
            'total' => $ranked->count(),
            'rows' => $shown->map(fn (object $row) => $this->row($board, $row, null, $columns, $badges, $before))->values()->all(),
        ];
    }

    /**
     * What a signed-in person sees (L5): the top 10, about 10 places around their own
     * position when they are further down, and how many students are listed. With $everyone,
     * the whole list instead ("Show all" on the Leaderboards page).
     *
     * @return array{total: int, top: list<array<string, mixed>>, around: list<array<string, mixed>>, places_skipped: bool, everyone: bool, you: array{rank: int, points: int, to_next: ?int, next_rank: ?int}|null}
     */
    public function view(Leaderboard $board, User $viewer, bool $everyone = false): array
    {
        $ranked = $this->ranked($board)->values();
        $position = $ranked->search(fn (object $row) => $row->student_id === $viewer->id);

        $from = self::TOP;
        $around = collect();

        if (! $everyone && $position !== false) {
            $from = max(self::TOP, $position - self::AROUND);
            $around = $ranked->slice($from, max(0, $position + self::AROUND + 1 - $from));
        }

        $top = $everyone ? $ranked : $ranked->take(self::TOP);
        // One query for the badges of every row that leaves, not one per row (Task #125).
        $badges = $this->badgesFor($board, $top->concat($around));
        $before = $this->lastWeek($board);
        $present = fn (Collection $rows) => $rows->map(fn (object $row) => $this->row($board, $row, $viewer, null, $badges, $before))->values()->all();

        return [
            'total' => $ranked->count(),
            'top' => $present($top),
            'around' => $present($around),
            'places_skipped' => $around->isNotEmpty() && $from > self::TOP,
            'everyone' => $everyone || $ranked->count() <= self::TOP,
            'you' => $this->place($ranked, $viewer),
        ];
    }

    /**
     * A student's own place on a leaderboard, and how many points draw level with the next
     * place up. "to_next" and "next_rank" are null in first place, which equal points share.
     * Null when the student is not listed.
     *
     * @param  Collection<int, object>  $ranked  what ranked() gave
     * @return array{rank: int, points: int, to_next: ?int, next_rank: ?int}|null
     */
    public function place(Collection $ranked, User $student): ?array
    {
        $mine = $ranked->firstWhere('student_id', $student->id);

        if ($mine === null) {
            return null;
        }

        // The list is best first, so the last one above is the next place up.
        $next = $ranked->where('points', '>', $mine->points)->last();

        return [
            'rank' => $mine->rank,
            'points' => $mine->points,
            'to_next' => $next === null ? null : $next->points - $mine->points,
            'next_rank' => $next?->rank,
        ];
    }

    /**
     * Who leads a leaderboard, with only the columns its creator chose, or null when nobody
     * has points there yet. Staff see it on the boxes of the Leaderboards page.
     *
     * @param  Collection<int, object>  $ranked  what ranked() gave
     * @return array<string, mixed>|null
     */
    public function leader(Leaderboard $board, Collection $ranked): ?array
    {
        $first = $ranked->first();

        return $first === null ? null : $this->row($board, $first);
    }

    /**
     * One row as people see it. Only the columns the creator chose leave the server (L6), or the
     * given $columns where the caller has narrower rules, as the hall screen has; a student's
     * account id never leaves.
     *
     * @param  list<string>|null  $columns  null: the columns the creator chose
     * @param  array<int, list<array{name: string, icon: string}>>|null  $badges  by student id, from badgesFor(); null: no badges
     * @return array<string, mixed>
     */
    private function row(Leaderboard $board, object $row, ?User $viewer = null, ?array $columns = null, ?array $badges = null, ?array $before = null): array
    {
        $columns ??= $board->columns();
        [$first, $last] = $this->nameParts($row->name);

        $shown = ['position' => $row->position, 'rank' => $row->rank, 'points' => $row->points];

        if (in_array('neptun_code', $columns, true)) {
            $shown['neptun_code'] = $row->neptun_code;
        }
        if (in_array('first_name', $columns, true)) {
            $shown['first_name'] = $first;
        }
        if (in_array('last_name', $columns, true)) {
            $shown['last_name'] = $last;
        }
        if ($viewer !== null) {
            $shown['is_you'] = $row->student_id === $viewer->id;
        }
        if ($badges !== null) {
            $shown['badges'] = $badges[$row->student_id] ?? [];
        }
        // Places climbed since last week (Sprint 5, U14, P2): positive is up, null is new here.
        if ($before !== null) {
            $shown['movement'] = isset($before[$row->student_id]) ? $before[$row->student_id] - $row->rank : null;
        }

        return $shown;
    }

    /**
     * The badges of these students that come from this board's events, newest first, in one query
     * (Task #125). "This board's events" is the board's own scope: events owned in its area or
     * below, as PointCalculationService::areaStandings counts their points. A badge from an event
     * elsewhere is not shown here.
     *
     * @param  Collection<int, object>  $rows  rows of ranked()
     * @return array<int, list<array{name: string, icon: string}>> by student id
     */
    private function badgesFor(Leaderboard $board, Collection $rows): array
    {
        $students = $rows->pluck('student_id')->unique()->values()->all();

        if ($students === []) {
            return [];
        }

        return DB::table('badge_awards')
            ->join('badges', 'badges.id', '=', 'badge_awards.badge_id')
            ->join('events', 'events.id', '=', 'badges.event_id')
            ->join('topic_closure', 'topic_closure.descendant_id', '=', 'events.owning_topic_id')
            ->where('topic_closure.ancestor_id', $board->topic_id)
            ->whereIn('badge_awards.student_id', $students)
            ->orderByDesc('badge_awards.awarded_at')
            ->orderByDesc('badge_awards.id')
            ->get(['badge_awards.student_id', 'badges.name', 'badges.icon'])
            ->groupBy('student_id')
            ->map(fn (Collection $held) => $held
                ->map(fn (object $badge) => ['name' => $badge->name, 'icon' => Badge::iconOf($badge->icon)])
                ->values()
                ->all())
            ->all();
    }

    /**
     * Accounts hold one full name, as in the import file, so it is split at the last space.
     *
     * @return array{0: string, 1: string}
     */
    private function nameParts(string $name): array
    {
        $name = trim($name);

        return str_contains($name, ' ')
            ? [Str::beforeLast($name, ' '), Str::afterLast($name, ' ')]
            : [$name, ''];
    }
}
