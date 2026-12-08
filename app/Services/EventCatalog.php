<?php

namespace App\Services;

use App\Enums\Capability;
use App\Models\Badge;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\Topic;
use App\Models\User;
use App\Support\Like;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "All events" (Task #40, UC-1.5 / UC-2.3): the published events a person may see,
 * filtered by topic or branch, category and date, plus each event's detail page.
 *
 * The query follows EventPolicy::view so the list never shows more than the
 * policy allows:
 *   - announced to an audience topic where the person is assigned with events.view
 *     (a surprise event is never announced, Task #86), or
 *   - owned at a topic where the person is event staff (staff see surprise events).
 * Drafts, events on hold and cancelled events never appear here; organisers
 * find those under "Organized by me". The detail page uses the policy itself, so it
 * also opens for the students a surprise event gave points to.
 */
class EventCatalog
{
    /** "any" = no upcoming/past limit, e.g. when a date range is chosen. */
    public const WHEN = ['upcoming', 'past', 'any'];

    public const PER_PAGE = 12;

    public function __construct(
        private TopicAccess $access,
        private OrganizedEvents $organized,
        private EventApplicationService $applications,
    ) {}

    /**
     * Topics whose events the person may see: the ones they are assigned to themselves, with
     * the right to view events there (Task #71). A topic above or below does not count.
     *
     * @return list<int>
     */
    public function audienceTopicIds(User $user): array
    {
        // Topics inside an archived branch are left out, like EventPolicy does (one query, not one per topic).
        $topics = Topic::query()->notArchived()->whereNotIn('topics.id', DB::table('topic_closure as c')
            ->join('topics as a', 'a.id', '=', 'c.ancestor_id')
            ->whereNotNull('a.archived_at')
            ->select('c.descendant_id'));

        if (! $this->access->isSystemAdmin($user)) {
            $topics->whereIn('topics.id', $this->access->topicIdsHolding($user, Capability::EventsView));
        }

        return $topics->pluck('topics.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @return Builder<Event>
     */
    public function query(User $user): Builder
    {
        $audience = $this->audienceTopicIds($user);
        $staff = $this->organized->staffTopicIds($user);

        // Completed events are the ended ones (Task #101), so the Past tab still lists them.
        return Event::query()
            ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q
                    ->whereIn('audience_topic_id', $audience)
                    // Frozen while its own topic is archived (Task #66), like EventPolicy::view.
                    ->whereIn('owning_topic_id', Topic::query()->notArchived()->select('topics.id'))
                    ->where('is_hidden', false))
                ->orWhereIn('owning_topic_id', $staff));
    }

    /**
     * The events of a topic and everything below it that this person may see (Task #73),
     * in one query. Staff see every event of their topics. Everybody else sees what is
     * announced to them, as in EventPolicy::view, once it really went out: published and
     * completed events, and cancelled ones only if they had been published, so a draft that
     * was dropped never shows. A surprise event is for staff only, so the students it gave
     * points to open it from their points, not from here. A removed event (Task #58) is nobody's,
     * not even its staff's.
     *
     * @return Builder<Event>
     */
    public function inBranch(User $user, Topic $topic): Builder
    {
        return Event::query()
            ->where('status', '!=', Event::STATUS_REMOVED)
            ->whereIn('owning_topic_id', Topic::query()->notArchived()->withinBranch($topic)->select('topics.id'))
            ->where(fn (Builder $q) => $q
                ->whereIn('owning_topic_id', $this->organized->staffTopicIds($user))
                ->orWhere(fn (Builder $q) => $q
                    ->whereIn('audience_topic_id', $this->audienceTopicIds($user))
                    ->where('is_hidden', false)
                    ->where(fn (Builder $q) => $q
                        ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
                        ->orWhere(fn (Builder $q) => $q->where('status', Event::STATUS_CANCELLED)->whereNotNull('published_at')))));
    }

    /**
     * The topics offered in the "Area or branch" filter: every topic the person
     * can see events in, in tree order. Picking one shows the events run or
     * announced anywhere in that branch.
     *
     * @return list<array{id: int, title: string, depth: int}>
     */
    public function topicOptions(User $user): array
    {
        $ids = array_values(array_unique([
            ...$this->audienceTopicIds($user),
            ...$this->organized->staffTopicIds($user),
        ]));

        $topics = Topic::query()->whereIn('id', $ids)->get(['id', 'title', 'depth'])->keyBy('id');

        // Tree order: sort by the titles on the way down from the root, so every
        // topic is listed right under its parent ("University › Faculty › Course").
        $paths = DB::table('topic_closure')
            ->join('topics', 'topics.id', '=', 'topic_closure.ancestor_id')
            ->whereIn('topic_closure.descendant_id', $ids)
            ->orderByDesc('topic_closure.distance')
            ->get(['topic_closure.descendant_id', 'topics.title'])
            ->groupBy('descendant_id')
            ->map(fn ($rows) => $rows->pluck('title')->map(fn ($t) => mb_strtolower($t))->implode("\u{1}"));

        return $topics
            ->sortBy(fn (Topic $topic) => $paths[$topic->id] ?? '', SORT_STRING)
            ->map(fn (Topic $topic) => ['id' => $topic->id, 'title' => $topic->title, 'depth' => $topic->depth])
            ->values()
            ->all();
    }

    /**
     * Clean the filters from the address bar: unknown values are dropped, never errors.
     *
     * @param  array<string, mixed>  $input
     * @return array{q: string, category: ?string, when: string, topic: ?int, from: ?string, to: ?string, places: bool}
     */
    public function filters(User $user, array $input): array
    {
        $date = function ($value): ?string {
            if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }

            try {
                $parsed = Carbon::createFromFormat('!Y-m-d', $value);
            } catch (\Throwable) {
                return null;
            }

            // Rejects dates that roll over, such as 2026-02-31.
            return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
        };

        $from = $date($input['from'] ?? null);
        $to = $date($input['to'] ?? null);
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $topic = (int) ($input['topic'] ?? 0);
        $allowedTopics = array_column($this->topicOptions($user), 'id');

        $when = in_array($input['when'] ?? null, self::WHEN, true) ? $input['when'] : null;

        return [
            'q' => trim((string) ($input['q'] ?? '')),
            // Any category of the list (Task #116), a retired one too: old events still have it.
            'category' => is_string($input['category'] ?? null) && app(CategoryList::class)->find($input['category']) !== null
                ? $input['category']
                : null,
            // A chosen date range replaces the upcoming/past default.
            'when' => $when ?? ($from || $to ? 'any' : 'upcoming'),
            'topic' => in_array($topic, $allowedTopics, true) ? $topic : null,
            'from' => $from,
            'to' => $to,
            // Sprint 5 (U5): only events with a free place, for the "Has places" chip.
            'places' => ($input['places'] ?? null) === '1',
        ];
    }

    /**
     * @param  array{q: string, category: ?string, when: string, topic: ?int, from: ?string, to: ?string, places?: bool}  $filters
     */
    public function page(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->query($user)
            ->with(['owningTopic:id,title', 'audienceTopic:id,title', 'tag:id,name'])
            ->withCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)])
            ->when($filters['category'], fn (Builder $q, string $category) => $q->where('category', $category))
            // Same escaping on MySQL and SQLite (% and _ are searched literally).
            ->when($filters['q'] !== '', fn (Builder $q) => Like::contains($q, ['title', 'description'], $filters['q']))
            // Topic or branch: run or announced anywhere at or below the chosen topic.
            ->when($filters['topic'], fn (Builder $q, int $topic) => $q->where(function (Builder $q) use ($topic) {
                $branch = DB::table('topic_closure')->select('descendant_id')->where('ancestor_id', $topic);
                $q->whereIn('owning_topic_id', $branch)->orWhereIn('audience_topic_id', $branch);
            }))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->where('event_starts_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->where('event_starts_at', '<=', Carbon::parse($to)->endOfDay()))
            // "Has places" (Sprint 5, U5): fewer accepted students than places, applications still open.
            ->when($filters['places'] ?? false, fn (Builder $q) => $q
                ->where('is_hidden', false)
                ->where('application_deadline', '>=', now())
                ->whereRaw('capacity > (select count(*) from event_applications where event_applications.event_id = events.id and event_applications.status = ?)', [EventApplication::ACCEPTED]));

        match ($filters['when']) {
            'past' => $query->where('event_ends_at', '<', now())->orderByDesc('event_starts_at'),
            'any' => $query->orderBy('event_starts_at'),
            default => $query->where('event_ends_at', '>=', now())->orderBy('event_starts_at'),
        };

        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        // The person's own application on each event shown, in one query.
        $mine = EventApplication::query()
            ->where('student_id', $user->id)
            ->whereIn('event_id', $page->getCollection()->pluck('id'))
            ->get()
            ->keyBy('event_id');

        return $page->through(fn (Event $event) => $this->present($user, $event, $mine[$event->id] ?? null));
    }

    /**
     * Everything the detail page shows about one event.
     *
     * @return array<string, mixed>
     */
    public function detail(User $user, Event $event): array
    {
        $event->load(['owningTopic:id,title', 'audienceTopic:id,title', 'tag:id,name', 'badge'])
            ->loadCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)]);

        $mine = EventApplication::query()
            ->where('event_id', $event->id)
            ->where('student_id', $user->id)
            ->first();

        $starts = $event->event_starts_at;
        $ends = $event->event_ends_at;

        return [
            ...$this->present($user, $event, $mine),
            'status' => $event->status,
            // Sprint 5 (U9): the date once when the event starts and ends on the same day.
            'when' => $starts->isSameDay($ends)
                ? __('events.show.same_day', ['day' => $starts->translatedFormat('l j F Y'), 'start' => $starts->format('H:i'), 'end' => $ends->format('H:i')])
                : __('events.show.from_to', ['starts' => $starts->translatedFormat('D j M Y, H:i'), 'ends' => $ends->translatedFormat('D j M Y, H:i')]),
            // Sprint 5 (U13): the badge this event gives, shown with its reward.
            'badge' => $event->badge ? [
                'name' => $event->badge->name,
                'description' => $event->badge->description,
                'icon' => Badge::iconOf($event->badge->icon),
            ] : null,
            'ends_full' => $event->event_ends_at->translatedFormat('D j M Y, H:i'),
            'applications_open_full' => $event->applicationsOpenFrom()?->translatedFormat('D j M Y, H:i'),
            'applications_close_full' => $event->application_deadline->translatedFormat('D j M Y, H:i'),
            'completion_deadline' => $event->completion_deadline->translatedFormat('D j M Y, H:i'),
        ];
    }

    /**
     * One event as the catalog card and the detail page show it.
     *
     * @return array<string, mixed>
     */
    private function present(User $user, Event $event, ?EventApplication $mine): array
    {
        $open = $this->isOpen($event);
        // An undone application (Task #94) counts as never sent.
        $myStatus = $mine && ! $mine->isUndone() ? $mine->status : null;

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'category' => $event->category,
            'tag' => $event->tag?->name,
            'owning_topic' => $event->owningTopic?->title,
            'audience_topic' => $event->audienceTopic?->title,
            // Formatted here: the dates are stored as typed, so the browser must not shift them.
            'starts' => $event->event_starts_at->translatedFormat('D j M Y, H:i'),
            'ends' => $event->event_ends_at->format('H:i'),
            // Sprint 5 (U5): the card's date block and its time range.
            'date' => [
                'day' => $event->event_starts_at->format('j'),
                'month' => $event->event_starts_at->translatedFormat('M'),
                'weekday' => $event->event_starts_at->translatedFormat('D'),
            ],
            'time' => $event->event_starts_at->format('H:i').'–'.$event->event_ends_at->format('H:i'),
            'applications_close' => $event->application_deadline->translatedFormat('j M, H:i'),
            'capacity' => $event->capacity,
            'places_left' => max(0, $event->capacity - (int) $event->accepted_count),
            'application_type' => $event->application_type,
            'points' => $event->points_value,
            'qr_enabled' => $event->qr_enabled,
            // Only staff and the students it gave points to ever see a surprise event.
            'is_surprise' => $event->is_hidden,
            'is_open' => $open,
            'my_status' => $myStatus,
            // Undo stays possible until this moment (Task #94), also after a reload; the server checks it again.
            'undo_until' => $this->undoUntil($mine),
            // Students may leave an event until it starts (EventApplicationService::withdraw).
            'has_started' => now()->gte($event->event_starts_at),
            // Already applied (UC-2.3): an open application blocks applying again.
            'already_applied' => in_array($myStatus, [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED], true),
            // Used by the Apply button (Task #49): exactly the server's own checks.
            'can_apply' => $canApply = (
                $open
                && ! in_array($myStatus, [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED, EventApplication::REJECTED], true)
                && $this->applications->mayApply($user, $event)
            ),
            // Time-conflict warning (UC-2.3): the title of an event the student already
            // has a place at that overlaps this one.
            'overlaps_with' => $canApply ? $this->applications->conflictingEvent($user, $event)?->title : null,
        ];
    }

    /**
     * When the student's own active application can no longer be undone, or null
     * when it cannot be undone at all (Task #94).
     */
    private function undoUntil(?EventApplication $mine): ?string
    {
        if (! $mine
            || ! in_array($mine->status, [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED], true)
            || $mine->isCredited()
            || $mine->applied_at === null) {
            return null;
        }

        $until = $mine->applied_at->copy()->addSeconds(EventApplication::UNDO_SECONDS);

        return $until->isFuture() ? $until->toIso8601String() : null;
    }

    /**
     * Still taking applications: the same timing rules as EventApplicationService.
     */
    private function isOpen(Event $event): bool
    {
        // A surprise event takes no applications (Task #86).
        if ($event->is_hidden) {
            return false;
        }

        // Applications run in their own window, which may reach into the event (Task #78).
        if (now()->lt($event->applicationsOpenFrom() ?? now()) || now()->gt($event->event_ends_at)) {
            return false;
        }

        return now()->lte($event->application_deadline);
    }
}
