<?php

namespace App\Services;

use App\Enums\Capability;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\Topic;
use App\Models\User;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * The "Organized by me" list (Task #37, UC-1.3): every event owned at a topic
 * where the person holds an event staff capability (Task #65), whoever created
 * it (Task #64). Which buttons they get is decided per event by EventPolicy.
 */
class OrganizedEvents
{
    /** The tabs of the page, in order. */
    public const FILTERS = ['upcoming', 'drafts', 'past', 'on_hold', 'cancelled'];

    /** Any of these at the owning topic makes the person staff of its events (EventPolicy::staff). */
    private const STAFF = [
        Capability::EventsCreate,
        Capability::EventsManage,
        Capability::ApplicationsManage,
        Capability::PointsCredit,
        Capability::QrCodesManage,
    ];

    /** @var array<int, list<int>> */
    private array $staffTopicIds = [];

    public function __construct(private TopicAccess $access) {}

    /**
     * @return list<int>
     */
    public function staffTopicIds(User $user): array
    {
        return $this->staffTopicIds[$user->id] ??= $this->access->visibleTopics($user)
            ->notArchived()
            ->get()
            ->filter(fn (Topic $topic) => collect(self::STAFF)
                ->contains(fn (Capability $capability) => $this->access->can($user, $capability, $topic)))
            ->pluck('id')
            ->values()
            ->all();
    }

    /**
     * @return Builder<Event>
     */
    public function query(User $user): Builder
    {
        return Event::query()->whereIn('owning_topic_id', $this->staffTopicIds($user));
    }

    /**
     * @param  Builder<Event>  $query
     */
    private function applyFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'upcoming' => $query->where('status', Event::STATUS_PUBLISHED)->where('event_ends_at', '>=', now()),
            'drafts' => $query->where('status', Event::STATUS_DRAFT),
            'past' => $query->where(fn (Builder $q) => $q
                ->where('status', Event::STATUS_COMPLETED)
                ->orWhere(fn (Builder $q) => $q->where('status', Event::STATUS_PUBLISHED)->where('event_ends_at', '<', now()))),
            'on_hold' => $query->where('status', Event::STATUS_ON_HOLD),
            'cancelled' => $query->where('status', Event::STATUS_CANCELLED),
        };
    }

    /**
     * Only the events whose title contains the search (Task #121). No search leaves them all.
     *
     * @param  Builder<Event>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        if ($search !== '') {
            Like::contains($query, ['events.title'], $search);
        }
    }

    /**
     * The order a tab has until the person picks another one (Task #121): soonest first while the
     * events are still ahead, most recent first afterwards.
     */
    public static function defaultSort(string $filter): string
    {
        return in_array($filter, ['past', 'cancelled'], true) ? 'date_desc' : 'date_asc';
    }

    /**
     * @param  Builder<Event>  $query
     */
    private function applySort(Builder $query, string $sort): void
    {
        // Titles are compared in lower case, so "apple" does not come after "Zebra" on any database.
        // Events that tie keep a steady order.
        match ($sort) {
            'date_desc' => $query->orderByDesc('events.event_starts_at')->orderByRaw('lower(title)'),
            'title_asc' => $query->orderByRaw('lower(title)')->orderBy('events.event_starts_at'),
            'title_desc' => $query->orderByRaw('lower(title) desc')->orderBy('events.event_starts_at'),
            default => $query->orderBy('events.event_starts_at')->orderByRaw('lower(title)'),
        };

        $query->orderBy('events.id');
    }

    /**
     * Number of events behind each tab. With a search, the events of each tab whose title matches it
     * (Task #121), so the tabs show where the matches are.
     *
     * @return array<string, int>
     */
    public function counts(User $user, string $search = ''): array
    {
        return collect(self::FILTERS)->mapWithKeys(function (string $filter) use ($user, $search) {
            $query = $this->query($user);
            $this->applyFilter($query, $filter);
            $this->applySearch($query, $search);

            return [$filter => $query->count()];
        })->all();
    }

    /**
     * The events of one tab, matching the search if there is one, in the order asked for (Task #121).
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $user, string $filter, string $search = '', ?string $sort = null): array
    {
        $query = $this->query($user)
            ->with(['owningTopic:id,title', 'audienceTopic:id,title', 'tag:id,name'])
            ->withCount([
                'applications as accepted_count' => fn (Builder $q) => $q->where('status', EventApplication::ACCEPTED),
                'applications as waiting_count' => fn (Builder $q) => $q->whereIn('status', [EventApplication::PENDING, EventApplication::WAITLISTED]),
                'applications',
            ]);

        $this->applyFilter($query, $filter);
        $this->applySearch($query, $search);
        $this->applySort($query, $sort ?? self::defaultSort($filter));

        $gate = Gate::forUser($user);

        return $query->get()->map(fn (Event $event) => [
            'id' => $event->id,
            'title' => $event->title,
            'status' => $event->status,
            'location' => $event->location,
            'category' => $event->category,
            'tag' => $event->tag?->name,
            'owning_topic' => $event->owningTopic?->title,
            'audience_topic' => $event->audienceTopic?->title,
            // Formatted here: the dates are stored as typed, so the browser must not shift them.
            'starts' => $event->event_starts_at->translatedFormat('D j M Y, H:i'),
            'ends' => $event->event_ends_at->format('H:i'),
            'applications_close' => $event->application_deadline->translatedFormat('j M, H:i'),
            'capacity' => $event->capacity,
            'accepted' => $event->accepted_count,
            'waiting' => $event->waiting_count,
            'points' => $event->points_value,
            'application_type' => $event->application_type,
            'is_hidden' => $event->is_hidden,
            'qr_enabled' => $event->qr_enabled,
            // Sprint 5 (U3): the card's main action follows the event's moment.
            'running' => $event->event_starts_at->lte(now()) && $event->event_ends_at->gte(now()),
            'ended' => $event->event_ends_at->lt(now()),
            'cancellation_reason' => $event->cancellation_reason,
            // An event with applicants is never deleted; it can be cancelled instead.
            'can_delete' => $event->applications_count === 0,
            // What this person may do here (Task #65): buttons follow their capabilities.
            'can_manage' => $gate->allows('manage', $event),
            // Edit (Task #68): open for a draft, a published or a held event, for whoever may update it.
            'can_edit' => in_array($event->status, EventEditor::EDITABLE, true) && $gate->allows('update', $event),
            'can_review' => $gate->allows('manageApplicants', $event),
            'can_credit' => $gate->allows('credit', $event),
            'can_qr' => $gate->allows('manageQr', $event),
            // Sprint 5 (U8): a new draft from this event, for whoever may create events in its area.
            'can_duplicate' => $event->owningTopic !== null
                && $this->access->can($user, Capability::EventsCreate, $event->owningTopic),
        ])->all();
    }
}
