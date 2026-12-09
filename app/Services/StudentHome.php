<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Badge;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The student's home page (Task #92, 26 Oct, section 4): their points in total and per category
 * (N7, 9 November), the next event they have a place at, events open for applications and their
 * recent points. The leaderboard boxes come from OwnLeaderboards (leaderboards redesign,
 * 9 November). Each part is one query (open events add eligibility checks, stopping once
 * OPEN_LIMIT pass), and every rule comes from where it already lives: the ledger for points,
 * the category list for the categories, the catalog for what the student may see, the
 * application service for who may apply.
 */
class StudentHome
{
    /** How many open events and recent points the page lists; each part links to the full page. */
    public const OPEN_LIMIT = 3;

    public const RECENT_LIMIT = 5;

    /** Sprint 5 (U1): how many open events are checked for the Now card's deadline and suggestions. */
    public const SUGGEST_POOL = 9;

    /** The Now card shows an event that starts within this many hours as "today / soon". */
    public const SOON_HOURS = 24;

    /** The Now card warns about applications that close within this many hours. */
    public const DEADLINE_HOURS = 48;

    public function __construct(
        private PointLedger $ledger,
        private CategoryList $categories,
        private EventCatalog $catalog,
        private EventApplicationService $applications,
        private BadgeAwards $badges,
        private LiveAttendanceQr $live,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $student): array
    {
        $points = $this->points($student);
        $eligible = $this->eligibleOpen($student);
        $next = $this->nextEvent($student);

        return [
            'points' => $points,
            'next' => $this->next($student, $next),
            'open' => $eligible->take(self::OPEN_LIMIT)->map(fn (Event $event) => $this->openRow($event))->values()->all(),
            'recent' => $this->recent($student),
            'badges' => $this->badges($student),
            'now' => $this->now($student, $points, $eligible, $next),
            'next_badge' => $this->nextBadge($student, $eligible),
            'first_steps' => $this->firstSteps($student),
            'goal' => $this->goal($student),
            // Sprint 5 (U24, U25): the recap and the summary, once the professor said yes to P4.
            'recap' => Setting::isOn(Feature::Recap),
            // Sprint 5 (U27, P5): the challenges of the student's areas that are still running.
            'challenges' => collect(app(Challenges::class)->visibleTo($student))->where('achieved', false)->take(3)->values()->all(),
        ];
    }

    /**
     * The student's own goal for the active semester (Sprint 5, U26), with the points earned in it
     * so far; null without an active semester. "points" is null while they set no goal.
     *
     * @return array{semester: string, points: ?int, earned: int}|null
     */
    private function goal(User $student): ?array
    {
        $semester = app(SemesterCalendar::class)->active();

        if ($semester === null) {
            return null;
        }

        $points = DB::table('semester_goals')->where(['user_id' => $student->id, 'semester_id' => $semester->id])->value('points');

        return [
            'semester' => $semester->name,
            'points' => $points === null ? null : (int) $points,
            'earned' => app(PointCalculationService::class)->studentTotals($student->id, $semester->id)['total'] ?? 0,
        ];
    }

    /**
     * The one next step at the top of Home (Sprint 5, U1), the first that applies:
     *
     * 1. checkin: check-in is open at an event the student has a place at, and they are not credited yet;
     * 2. checked_in: they were just credited at an event that is still running;
     * 3. running / soon: their next event is on now, or starts within SOON_HOURS;
     * 4. deadline: applications close within DEADLINE_HOURS for an event they may apply to;
     * 5. explore: events they may apply to, those of the categories where they have no points first (N7);
     * 6. empty: nothing to do.
     *
     * @param  array{categories: list<array{slug: string, points: int}>}  $points
     * @param  Collection<int, Event>  $eligible
     * @return array<string, mixed>
     */
    private function now(User $student, array $points, Collection $eligible, ?Event $next): array
    {
        $attending = Event::query()
            ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
            ->where('qr_enabled', true)
            ->where('event_starts_at', '<=', now()->addMinutes(30))
            ->where('completion_deadline', '>=', now())
            ->whereHas('applications', fn (Builder $q) => $q
                ->where('student_id', $student->id)
                ->where('status', EventApplication::ACCEPTED))
            ->with(['tag:id,name', 'badge'])
            ->orderByDesc('event_starts_at')
            ->limit(5)
            ->get();

        $credited = PointTransaction::query()
            ->counting()
            ->where('student_id', $student->id)
            ->whereIn('event_id', $attending->pluck('id'))
            ->pluck('event_id')
            ->all();

        $open = $attending->first(fn (Event $event) => ! in_array($event->id, $credited, true) && $this->live->isOpen($event));
        if ($open !== null) {
            return ['kind' => 'checkin', 'event' => $this->nowEvent($open)];
        }

        $done = $attending->first(fn (Event $event) => in_array($event->id, $credited, true) && $event->event_ends_at->gte(now()));
        if ($done !== null) {
            return ['kind' => 'checked_in', 'event' => $this->nowEvent($done)];
        }

        if ($next !== null && $next->event_starts_at->lte(now())) {
            return ['kind' => 'running', 'event' => $this->nowEvent($next)];
        }

        if ($next !== null && $next->event_starts_at->lte(now()->addHours(self::SOON_HOURS))) {
            return ['kind' => 'soon', 'event' => $this->nowEvent($next)];
        }

        $closing = $eligible->first(fn (Event $event) => $event->application_deadline->lte(now()->addHours(self::DEADLINE_HOURS)));
        if ($closing !== null) {
            return ['kind' => 'deadline', 'event' => $this->nowEvent($closing)];
        }

        if ($eligible->isNotEmpty()) {
            $empty = collect($points['categories'])->where('points', 0)->pluck('slug')->all();
            $suggestions = $eligible
                ->sortBy(fn (Event $event) => [in_array($event->category, $empty, true) ? 0 : 1, $event->event_starts_at->getTimestamp()])
                ->take(self::OPEN_LIMIT)
                ->values();

            return [
                'kind' => 'explore',
                // The categories at 0 that the suggestions can fill, in list order.
                'categories' => array_values(array_intersect($empty, $suggestions->pluck('category')->all())),
                'events' => $suggestions->map(fn (Event $event) => $this->nowEvent($event))->all(),
            ];
        }

        return ['kind' => 'empty'];
    }

    /**
     * What the Now card shows of an event. Seconds are counted on the server, like the countdown.
     *
     * @return array<string, mixed>
     */
    private function nowEvent(Event $event): array
    {
        return [
            ...$this->summary($event),
            'location' => $event->location,
            'start_time' => $event->event_starts_at->format('H:i'),
            'when' => __('home.now.when', [
                'day' => $event->event_starts_at->translatedFormat('l j M'),
                'start' => $event->event_starts_at->format('H:i'),
                'end' => $event->event_ends_at->format('H:i'),
            ]),
            'today' => $event->event_starts_at->isToday(),
            'tomorrow' => $event->event_starts_at->isTomorrow(),
            'starts_in' => max(0, (int) now()->diffInSeconds($event->event_starts_at, false)),
            'ends_in' => max(0, (int) now()->diffInSeconds($event->event_ends_at, false)),
            'closes_in' => max(0, (int) now()->diffInSeconds($event->application_deadline, false)),
            'badge' => $event->badge ? ['name' => $event->badge->name, 'icon' => Badge::iconOf($event->badge->icon)] : null,
        ];
    }

    /**
     * The next badge the student can earn (Sprint 5, U13): the badge of an event they have a place
     * at, or else of an event they may apply to. A badge never changes points or rank.
     *
     * @param  Collection<int, Event>  $eligible
     * @return array<string, mixed>|null
     */
    private function nextBadge(User $student, Collection $eligible): ?array
    {
        $attending = Event::query()
            ->where('status', Event::STATUS_PUBLISHED)
            ->where('event_ends_at', '>=', now())
            ->whereHas('badge')
            ->whereHas('applications', fn (Builder $q) => $q
                ->where('student_id', $student->id)
                ->where('status', EventApplication::ACCEPTED))
            ->with('badge')
            ->orderBy('event_starts_at')
            ->first();

        $event = $attending ?? $eligible->first(fn (Event $event) => $event->badge !== null);

        if ($event === null) {
            return null;
        }

        return [
            'name' => $event->badge->name,
            'description' => $event->badge->description,
            'icon' => Badge::iconOf($event->badge->icon),
            'event_id' => $event->id,
            'event' => $event->title,
            'starts' => $event->event_starts_at->translatedFormat('D j M, H:i'),
            // "attend": they have a place, so going is enough; "apply": they still need a place.
            'how' => $attending !== null ? 'attend' : 'apply',
        ];
    }

    /**
     * First steps for a new student (Sprint 5, U23), each done when the database says so. Null once
     * every step is done or the student closed the list.
     *
     * @return array{steps: list<array{key: string, done: bool}>, done: int, total: int}|null
     */
    private function firstSteps(User $student): ?array
    {
        if ($student->onboarding_dismissed_at !== null) {
            return null;
        }

        $steps = [
            'apply' => EventApplication::query()->where('student_id', $student->id)->exists(),
            'check_in' => PointTransaction::query()->counting()->where('student_id', $student->id)->exists(),
            'pin' => $student->highlightedLeaderboards()->exists(),
            'photo' => $student->avatar !== null,
        ];

        $done = count(array_filter($steps));

        if ($done === count($steps)) {
            return null;
        }

        return [
            'steps' => collect($steps)->map(fn (bool $done, string $key) => ['key' => $key, 'done' => $done])->values()->all(),
            'done' => $done,
            'total' => count($steps),
        ];
    }

    /**
     * The badges the student holds (Task #103, N10): the latest few and how many there are in all.
     * A badge is only a mark. It adds nothing to the points above and changes no leaderboard.
     *
     * @return array{total: int, latest: list<array<string, mixed>>}
     */
    private function badges(User $student): array
    {
        return [
            'total' => $this->badges->countHeldBy($student),
            'latest' => $this->badges->heldBy($student, BadgeAwards::HOME_LIMIT),
        ];
    }

    /**
     * "Your points" (N7, 9 November): what the student has earned, in total and per category,
     * so they see where they are lacking. Everything the ledger holds, with no period, the same
     * points the leaderboards add up (L3, 27 October; reset only by hand, #102).
     *
     * One entry per category of the list (Task #116), in list order: every category in use, and
     * a retired one only while it holds points. Points of events without a category are in
     * "uncategorised", so the entries always add up to the total.
     *
     * @return array{total: int, categories: list<array{slug: string, points: int}>, uncategorised: int}
     */
    private function points(User $student): array
    {
        $totals = $this->ledger->totals($student);

        $categories = $this->categories->all()
            // "?? 0": totals cached a moment before a category was added do not have it yet.
            ->map(fn (Category $category) => ['category' => $category, 'points' => (int) ($totals[$category->slug] ?? 0)])
            ->filter(fn (array $row) => ! $row['category']->isRetired() || $row['points'] !== 0)
            ->map(fn (array $row) => ['slug' => $row['category']->slug, 'points' => $row['points']])
            ->values()
            ->all();

        return [
            'total' => $totals['total'],
            'categories' => $categories,
            'uncategorised' => $totals['total'] - array_sum(array_column($categories, 'points')),
        ];
    }

    /**
     * The soonest event the student has a place at that has not ended yet, or null.
     * Seconds are counted on the server, so the countdown never depends on the browser's clock or zone.
     *
     * @return array<string, mixed>|null
     */
    private function next(User $student, ?Event $event): ?array
    {
        if ($event === null) {
            return null;
        }

        return [
            ...$this->summary($event),
            'location' => $event->location,
            'running' => $event->event_starts_at->lte(now()),
            'starts_in' => max(0, (int) now()->diffInSeconds($event->event_starts_at, false)),
            'ends_in' => max(0, (int) now()->diffInSeconds($event->event_ends_at, false)),
        ];
    }

    /**
     * The soonest event the student has a place at that has not ended yet.
     */
    private function nextEvent(User $student): ?Event
    {
        return Event::query()
            ->where('status', Event::STATUS_PUBLISHED)
            ->where('event_ends_at', '>=', now())
            ->whereHas('applications', fn (Builder $q) => $q
                ->where('student_id', $student->id)
                ->where('status', EventApplication::ACCEPTED))
            ->with(['tag:id,name', 'badge'])
            ->orderBy('event_starts_at')
            ->first();
    }

    /**
     * One row of "Open for applications".
     *
     * @return array<string, mixed>
     */
    private function openRow(Event $event): array
    {
        return [
            ...$this->summary($event),
            'application_type' => $event->application_type,
            'capacity' => $event->capacity,
            'places_left' => max(0, $event->capacity - (int) $event->accepted_count),
            'applications_close' => $event->application_deadline->translatedFormat('D j M, H:i'),
        ];
    }

    /**
     * Up to SUGGEST_POOL events the student could apply to right now, soonest first: the
     * catalog's visibility, the application window open, no application of theirs, and the
     * application service's own eligibility check. "Open for applications" shows the first
     * OPEN_LIMIT; the Now card looks at all of them (Sprint 5, U1).
     *
     * @return Collection<int, Event>
     */
    private function eligibleOpen(User $student): Collection
    {
        $candidates = $this->catalog->query($student)
            ->where('is_hidden', false)
            ->where('event_ends_at', '>=', now())
            ->where('application_deadline', '>=', now())
            ->where(fn (Builder $q) => $q
                ->where('applications_open_at', '<=', now())
                ->orWhere(fn (Builder $q) => $q->whereNull('applications_open_at')->where('published_at', '<=', now())))
            ->whereDoesntHave('applications', fn (Builder $q) => $q
                ->where('student_id', $student->id)
                ->whereIn('status', [EventApplication::PENDING, EventApplication::ACCEPTED, EventApplication::WAITLISTED, EventApplication::REJECTED]))
            ->with(['tag:id,name', 'badge'])
            ->withCount(['applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED)])
            ->orderBy('event_starts_at')
            // A few spare: an event the student may not apply to (e.g. it overlaps a rule) is skipped.
            ->limit(self::SUGGEST_POOL * 2)
            ->get();

        // lazy(): stop checking eligibility once SUGGEST_POOL events pass, instead of checking
        // every candidate first (a plain Collection filter runs over all of them).
        return $candidates
            ->lazy()
            ->filter(fn (Event $event) => $this->applications->mayApply($student, $event))
            ->take(self::SUGGEST_POOL)
            ->values()
            ->collect();
    }

    /**
     * The student's latest point rows, credits and corrections alike, newest first. Only rows that
     * count, so after a points reset the list starts again with the total (Task #102).
     *
     * @return list<array<string, mixed>>
     */
    private function recent(User $student): array
    {
        return PointTransaction::query()
            ->counting()
            ->where('student_id', $student->id)
            ->with('event:id,title')
            ->latest('created_at')
            ->latest('id')
            ->limit(self::RECENT_LIMIT)
            ->get()
            ->map(fn (PointTransaction $row) => [
                'id' => $row->id,
                'event_id' => $row->event_id,
                'event' => $row->event?->title,
                'category' => $row->category,
                'points' => $row->points,
                'correction' => $row->type === PointTransaction::REVERSAL,
                'at' => $row->created_at?->translatedFormat('D j M Y'),
            ])
            ->all();
    }

    /**
     * What every event on the page shows.
     *
     * @return array<string, mixed>
     */
    private function summary(Event $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'category' => $event->category,
            'tag' => $event->tag?->name,
            'points' => $event->points_value,
            'starts' => $event->event_starts_at->translatedFormat('D j M Y, H:i'),
        ];
    }
}
