<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\PointTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * A teacher's Home (Sprint 5, U2): the day's work instead of the leaderboard list. Every event
 * comes from OrganizedEvents, so a teacher sees exactly the events of "Organized by me", and every
 * button follows EventPolicy like there.
 *
 * - today: events running now or starting later today, with their check-in state and turnout;
 * - decide: events whose applicants wait for the organiser's choice;
 * - drafts: events saved as drafts;
 * - points: ended events whose points can still be given in the next DUE_DAYS days;
 * - upcoming: the next events after today;
 * - turnout: the last ended event, checked in of accepted.
 */
class OrganiserToday
{
    public const DUE_DAYS = 7;

    public const LIST_LIMIT = 4;

    public function __construct(
        private OrganizedEvents $organized,
        private LiveAttendanceQr $live,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $gate = Gate::forUser($user);

        $today = $this->published($user)
            ->where('event_ends_at', '>=', now())
            ->where('event_starts_at', '<=', now()->endOfDay())
            ->orderBy('event_starts_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        $decide = $this->published($user)
            ->where('application_type', 'teacher_select')
            ->where('event_ends_at', '>=', now())
            ->whereHas('applications', fn (Builder $q) => $q->where('status', EventApplication::PENDING))
            ->withCount(['applications as pending_count' => fn (Builder $q) => $q->where('status', EventApplication::PENDING)])
            ->orderBy('event_starts_at')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->filter(fn (Event $event) => $gate->allows('manageApplicants', $event))
            ->values();

        $drafts = $this->organized->query($user)
            ->where('status', Event::STATUS_DRAFT)
            ->with(['owningTopic:id,title'])
            ->orderBy('event_starts_at');

        $points = $this->organized->query($user)
            ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
            ->where('event_ends_at', '<', now())
            ->where('completion_deadline', '>=', now())
            ->where('completion_deadline', '<=', now()->addDays(self::DUE_DAYS))
            ->with(['owningTopic:id,title'])
            ->withCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)])
            ->orderBy('completion_deadline')
            ->limit(self::LIST_LIMIT)
            ->get()
            ->filter(fn (Event $event) => $gate->allows('credit', $event))
            ->values();

        $upcoming = $this->published($user)
            ->where('event_starts_at', '>', now()->endOfDay())
            ->withCount(['applications as waiting_count' => fn (Builder $q) => $q->whereIn('status', [EventApplication::PENDING, EventApplication::WAITLISTED])])
            ->orderBy('event_starts_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        $last = $this->organized->query($user)
            ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
            ->where('event_ends_at', '<', now())
            ->withCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)])
            ->orderByDesc('event_ends_at')
            ->first();

        $credited = $this->creditedCounts($today->concat($points)->push($last)->filter());

        return [
            'today' => $today->map(fn (Event $event) => [
                ...$this->row($event),
                'running' => $event->event_starts_at->lte(now()),
                'checked_in' => $credited[$event->id] ?? 0,
                'checkin_open' => $event->qr_enabled && $this->live->isOpen($event),
                'can_qr' => $event->qr_enabled && $gate->allows('manageQr', $event),
                'can_scan' => $gate->allows('credit', $event),
            ])->all(),
            'decide' => $decide->map(fn (Event $event) => [
                ...$this->row($event),
                'pending' => (int) $event->pending_count,
            ])->all(),
            'drafts' => [
                'count' => (clone $drafts)->count(),
                'items' => $drafts->limit(self::LIST_LIMIT)->get()->map(fn (Event $event) => $this->row($event))->all(),
            ],
            'points_due' => $points->map(fn (Event $event) => [
                ...$this->row($event),
                'until' => $event->completion_deadline->translatedFormat('D j M, H:i'),
                'credited' => $credited[$event->id] ?? 0,
            ])->all(),
            'upcoming' => $upcoming->map(fn (Event $event) => [
                ...$this->row($event),
                'waiting' => (int) $event->waiting_count,
            ])->all(),
            'turnout' => $last === null ? null : [
                ...$this->row($last),
                'checked_in' => $credited[$last->id] ?? 0,
            ],
        ];
    }

    /**
     * Published events this person is staff of, with the counts every row shows.
     *
     * @return Builder<Event>
     */
    private function published(User $user): Builder
    {
        return $this->organized->query($user)
            ->where('status', Event::STATUS_PUBLISHED)
            ->with(['owningTopic:id,title'])
            ->withCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)]);
    }

    /**
     * Students credited per event, one query for all the events on the page.
     *
     * @param  Collection<int, Event>  $events
     * @return array<int, int>
     */
    private function creditedCounts(Collection $events): array
    {
        $ids = $events->pluck('id')->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return PointTransaction::query()
            ->counting()
            ->whereIn('event_id', $ids)
            ->selectRaw('event_id, count(distinct student_id) as students')
            ->groupBy('event_id')
            ->pluck('students', 'event_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Event $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'category' => $event->category,
            'area' => $event->owningTopic?->title,
            'location' => $event->location,
            'when' => __('home.now.when', [
                'day' => $event->event_starts_at->translatedFormat('D j M'),
                'start' => $event->event_starts_at->format('H:i'),
                'end' => $event->event_ends_at->format('H:i'),
            ]),
            'points' => $event->points_value,
            'capacity' => $event->capacity,
            'accepted' => (int) ($event->accepted_count ?? 0),
        ];
    }
}
