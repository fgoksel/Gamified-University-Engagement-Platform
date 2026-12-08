<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\Leaderboard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "20 pts to #1. SQL Joins Workshop on Sunday gives 15." (Sprint 5, U14): the gap on a leaderboard
 * turned into an action. The next event of the board's area that the student can still apply to,
 * one that closes the gap first, otherwise the one that gives the most points.
 */
class NextEventSuggestion
{
    /** Looked at, soonest first: enough to find a good one without reading the whole catalog. */
    private const LOOK_AT = 30;

    /**
     * @return array{id: int, title: string, points: int, starts: string, closes_gap: bool}|null
     */
    public function for(User $student, Leaderboard $board, int $gap): ?array
    {
        $applied = EventApplication::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED])
            ->select('event_id');

        $candidates = Event::query()
            ->where('status', Event::STATUS_PUBLISHED)
            ->where('is_hidden', false)
            ->where('application_deadline', '>=', now())
            ->whereIn('owning_topic_id', DB::table('topic_closure')->where('ancestor_id', $board->topic_id)->select('descendant_id'))
            ->whereNotIn('id', $applied)
            ->orderBy('event_starts_at')
            ->limit(self::LOOK_AT)
            ->get()
            ->filter(fn (Event $event) => ($event->applicationsOpenFrom() === null || now()->gte($event->applicationsOpenFrom()))
                && Gate::forUser($student)->allows('apply', $event));

        $event = $candidates->first(fn (Event $event) => $event->points_value >= $gap)
            ?? $candidates->sortByDesc('points_value')->first();

        return $event === null ? null : [
            'id' => $event->id,
            'title' => $event->title,
            'points' => (int) $event->points_value,
            'starts' => $event->event_starts_at->translatedFormat('D j M, H:i'),
            'closes_gap' => $event->points_value >= $gap,
        ];
    }
}
