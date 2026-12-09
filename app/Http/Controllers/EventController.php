<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\EventTemplate;
use App\Models\Semester;
use App\Models\TopicTag;
use App\Services\EventAccessPanel;
use App\Services\EventCatalog;
use App\Services\EventPlacement;
use App\Services\OrganizedEvents;
use App\Services\Powers;
use App\Support\EventListView;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Event pages of the main menu.
 */
class EventController extends Controller
{
    /**
     * All events (Task #40, UC-1.5, UC-2.3): filtered by topic or branch, category and date.
     */
    public function index(Request $request, EventCatalog $catalog): Response
    {
        $filters = $catalog->filters($request->user(), $request->query());

        return Inertia::render('Events/Index', [
            'filters' => $filters,
            // Not "topics": that name is the shared menu flag from HandleInertiaRequests.
            'topicOptions' => $catalog->topicOptions($request->user()),
            // Sprint 5 (U11): an endless list; the next page joins the list as the person scrolls.
            'events' => Inertia::scroll(fn () => $catalog->page($request->user(), $filters)),
        ]);
    }

    /**
     * One event's detail page, also reached by its direct URL (Task #40).
     * It follows the same visibility rules as the catalog (EventPolicy::view);
     * an event the person may not see is "not found", so its existence is not revealed.
     */
    public function show(Request $request, Event $event, EventCatalog $catalog, EventAccessPanel $access): Response
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $event), 404);

        return Inertia::render('Events/Show', [
            'event' => $catalog->detail($request->user(), $event),
            // Task #75: where the event sits in the tree, and who can manage it (null for a viewer
            // who runs no part of it and may not see who has access there).
            'path' => $access->path($request->user(), $event),
            'managers' => $access->managers($request->user(), $event),
        ]);
    }

    /**
     * "My events": someone who runs events sees the events they organise (UC-1.3), someone who earns
     * points the events they applied to (UC-2.3). Someone who does both (Gergő, Ádám in the roles
     * PDF) sees the events they run here and their applications at ?view=applied (Task #171).
     */
    public function mine(Request $request, OrganizedEvents $organized, Powers $powers): Response
    {
        // Only for someone who runs events or takes part in them.
        abort_unless($powers->organises($request->user()) || $powers->earnsPoints($request->user()), 403);

        if ($powers->organises($request->user()) && $request->query('view') !== 'applied') {
            $filter = in_array($request->query('filter'), OrganizedEvents::FILTERS, true)
                ? $request->query('filter')
                : 'upcoming';

            // Search by title and sort (Task #121): both stay in the address, and the tabs keep them.
            $search = EventListView::search($request->query('q'));
            $chosen = EventListView::sort($request->query('sort'), EventListView::SORTS);
            $counts = $organized->counts($request->user(), $search);

            return Inertia::render('Events/Organized', [
                'filter' => $filter,
                'q' => $search,
                'sort' => $chosen ?? OrganizedEvents::defaultSort($filter),
                'sortChosen' => $chosen !== null,
                // The tabs count what matches the search, so a search with no match must not look like "no events".
                'hasEvents' => array_sum($search === '' ? $counts : $organized->counts($request->user())) > 0,
                'counts' => $counts,
                'events' => $organized->list($request->user(), $filter, $search, $chosen),
            ]);
        }

        $now = now();
        $search = EventListView::search($request->query('q'));
        $sort = EventListView::sort($request->query('sort'), ['applied', ...EventListView::SORTS]) ?? 'applied';

        $mine = EventApplication::query()
            ->where('student_id', $request->user()->id)
            // Undone straight after applying (Task #94): not part of the history.
            ->whereNull('undone_at')
            // An event a system admin removed is gone for the student too (Task #58).
            ->whereHas('event', fn ($query) => $query->where('status', '!=', Event::STATUS_REMOVED));

        // Asked before the search, so a search with no match does not look like "you have not applied".
        $hasApplications = $mine->clone()->exists();

        $applications = $mine
            ->when($search !== '', fn (Builder $query) => $query->whereHas('event', fn ($event) => Like::contains($event, ['events.title'], $search)))
            ->with([
                'event.owningTopic:id,title,code',
                'event.topicTag:id,name,category',
            ])
            ->tap(fn (Builder $query) => $this->orderApplications($query, $sort))
            ->get()
            ->map(function (EventApplication $app) use ($now) {
                $event = $app->event;

                return [
                    'id' => $app->id,
                    'status' => $app->status,
                    'applied_at' => $app->applied_at?->toIso8601String(),
                    'decided_at' => $app->decided_at?->toIso8601String(),
                    'withdrawn_at' => $app->withdrawn_at?->toIso8601String(),
                    'completed_at' => $app->completed_at?->toIso8601String(),
                    'scored_at' => $app->scored_at?->toIso8601String(),
                    'is_credited' => $app->isCredited(),
                    'can_withdraw' => in_array($app->status, [
                        EventApplication::PENDING,
                        EventApplication::ACCEPTED,
                        EventApplication::WAITLISTED,
                    ], true)
                        && $app->scored_at === null
                        && $event
                        && $now->lt($event->event_starts_at)
                        && in_array($event->status, [Event::STATUS_PUBLISHED, Event::STATUS_ON_HOLD], true),
                    'can_reapply' => $app->status === EventApplication::WITHDRAWN
                        && $event
                        && $event->status === Event::STATUS_PUBLISHED
                        && $now->lte($event->application_deadline)
                        && $now->lte($event->event_ends_at),
                    'event' => $event ? [
                        'id' => $event->id,
                        'title' => $event->title,
                        'description' => $event->description,
                        'location' => $event->location,
                        'category' => $event->category,
                        'points_value' => $event->points_value,
                        'event_starts_at' => $event->event_starts_at?->toIso8601String(),
                        'event_ends_at' => $event->event_ends_at?->toIso8601String(),
                        'application_deadline' => $event->application_deadline?->toIso8601String(),
                        'status' => $event->status,
                        'application_type' => $event->application_type,
                        'owning_topic' => $event->owningTopic ? [
                            'id' => $event->owningTopic->id,
                            'title' => $event->owningTopic->title,
                            'name' => $event->owningTopic->title,
                            'code' => $event->owningTopic->code,
                        ] : null,
                        'topic_tag' => $event->topicTag ? [
                            'id' => $event->topicTag->id,
                            'name' => $event->topicTag->name,
                            'category' => $event->topicTag->category,
                        ] : null,
                    ] : null,
                ];
            });

        return Inertia::render('Events/Applied', [
            'applications' => $applications,
            'q' => $search,
            'sort' => $sort,
            'hasApplications' => $hasApplications,
        ]);
    }

    /**
     * The order of the student's list (Task #121): the latest application first until they pick another.
     * An application has no title or date of its own, so those come from its event.
     *
     * @param  Builder<EventApplication>  $query
     */
    private function orderApplications(Builder $query, string $sort): void
    {
        $event = fn (string $expression) => Event::query()
            ->selectRaw($expression)
            ->whereColumn('events.id', 'event_applications.event_id');

        match ($sort) {
            'date_asc' => $query->orderBy($event('events.event_starts_at')),
            'date_desc' => $query->orderByDesc($event('events.event_starts_at')),
            'title_asc' => $query->orderBy($event('lower(title)')),
            'title_desc' => $query->orderByDesc($event('lower(title)')),
            default => null,
        };

        $query->orderByDesc('event_applications.applied_at')->orderByDesc('event_applications.id');
    }

    /**
     * The Event Form for a new event (Task #38, UC-1.3). "Create event here" in the explorer
     * sends ?area=: kept only if the person may use that topic, otherwise ignored (Task #73).
     */
    public function create(Request $request, EventPlacement $placement): Response
    {
        Gate::forUser($request->user())->authorize('create', Event::class);

        $owningTopics = $placement->formOptions($request->user());
        $area = $request->integer('area');

        return Inertia::render('Events/Create', [
            'owningTopics' => $owningTopics,
            'initialTopic' => in_array($area, array_column($owningTopics, 'id'), true) ? $area : null,
            // Sprint 5 (U8): "Duplicate" opens this page with ?from=<event>: the copy is a new event
            // with the same details, a week later (or as many weeks as it takes to be ahead). A saved
            // template opens it with ?template=<id>: its details, and the dates left to pick.
            'template' => $request->integer('template') > 0
                ? $this->savedTemplate($request, $request->integer('template'), array_column($owningTopics, 'id'))
                : $this->template($request, $request->integer('from'), array_column($owningTopics, 'id')),
            'templates' => EventTemplate::query()->where('user_id', $request->user()->id)->orderBy('name')->get(['id', 'name'])
                ->map(fn (EventTemplate $template) => ['id' => $template->id, 'name' => $template->name])->all(),
            'tags' => TopicTag::query()
                ->pickable()
                ->orderBy('name')
                ->get(['id', 'name', 'category']),
            'hasActiveSemester' => Semester::where('status', 'active')->exists(),
        ]);
    }

    /**
     * A saved template of the person's own (Sprint 5, U8): its details, no dates, and how long the
     * event and its points last, which the form uses once the organiser picks the start.
     *
     * @param  list<int>  $allowedTopics
     * @return array<string, mixed>|null
     */
    private function savedTemplate(Request $request, int $id, array $allowedTopics): ?array
    {
        $template = EventTemplate::query()->where('user_id', $request->user()->id)->find($id);

        if ($template === null) {
            return null;
        }

        $fields = $template->fields ?? [];
        $owning = in_array($fields['owning_topic_id'] ?? null, $allowedTopics, true) ? $fields['owning_topic_id'] : null;

        return [
            ...collect($fields)->only(EventTemplate::FIELDS)->all(),
            'from_template' => $template->name,
            'owning_topic_id' => $owning,
            'audience_topic_id' => $owning !== null ? ($fields['audience_topic_id'] ?? null) : null,
            'duration_minutes' => $fields['duration_minutes'] ?? null,
            'points_days' => $fields['points_days'] ?? null,
        ];
    }

    /**
     * The details of an event to start a new one from (Sprint 5, U8), for staff of that event only.
     * Every date moves by the same whole number of weeks, so the copy is ahead of now and keeps its
     * weekday and times. An area the person may no longer create events in is left for them to pick.
     *
     * @param  list<int>  $allowedTopics
     * @return array<string, mixed>|null
     */
    private function template(Request $request, int $from, array $allowedTopics): ?array
    {
        if ($from <= 0) {
            return null;
        }

        $source = Event::query()->find($from);

        if ($source === null || ! Gate::forUser($request->user())->allows('staff', $source)) {
            return null;
        }

        $weeks = 1;
        while ($source->event_starts_at->copy()->addWeeks($weeks)->lte(now())) {
            $weeks++;
        }

        $shift = fn (?Carbon $date) => $date?->copy()->addWeeks($weeks)->format('Y-m-d\TH:i');
        $owning = in_array($source->owning_topic_id, $allowedTopics, true) ? $source->owning_topic_id : null;

        return [
            'from_title' => $source->title,
            'title' => $source->title,
            'description' => $source->description,
            'location' => $source->location,
            'topic_tag_id' => $source->topic_tag_id,
            'category' => $source->category,
            'owning_topic_id' => $owning,
            'audience_topic_id' => $owning !== null ? $source->audience_topic_id : null,
            'capacity' => $source->capacity,
            'application_type' => $source->application_type,
            'points_value' => $source->points_value,
            'is_hidden' => (bool) $source->is_hidden,
            'qr_enabled' => (bool) $source->qr_enabled,
            'event_starts_at' => $shift($source->event_starts_at),
            'event_ends_at' => $shift($source->event_ends_at),
            'applications_open_at' => $source->applications_open_at !== null && $source->applications_open_at->copy()->addWeeks($weeks)->isFuture()
                ? $shift($source->applications_open_at)
                : null,
            'application_deadline' => $shift($source->application_deadline),
            'completion_deadline' => $shift($source->completion_deadline),
        ];
    }

    /**
     * Save the Event Form as a draft or publish it (Task #38).
     */
    public function store(StoreEventRequest $request): RedirectResponse
    {
        $semester = Semester::where('status', 'active')->orderByDesc('starts_at')->first();

        if ($semester === null) {
            throw ValidationException::withMessages([
                'title' => __('events.flash.there_is_no_active_semester'),
            ]);
        }

        $data = $request->validated();
        $publish = $data['action'] === 'publish';
        $tag = filled($data['topic_tag_id'] ?? null) ? TopicTag::findOrFail($data['topic_tag_id']) : null;
        $hidden = (bool) ($data['is_hidden'] ?? false);

        Event::create([
            'title' => trim($data['title']),
            'description' => trim($data['description']),
            // Optional free text (Task #77): empty means no location yet.
            'location' => filled($data['location'] ?? null) ? trim($data['location']) : null,
            'topic_tag_id' => $tag?->id,
            // The tag's category, or the one picked without a tag, or none (D10, Task #116).
            // The ledger copies it again when crediting.
            'category' => $tag?->category ?? ($data['category'] ?? null),
            'created_by_id' => $request->user()->id,
            'owning_topic_id' => $data['owning_topic_id'],
            'audience_topic_id' => $data['audience_topic_id'] ?? null,
            'semester_id' => $semester->id,
            'capacity' => $data['capacity'],
            'application_type' => $data['application_type'],
            'points_value' => $data['points_value'],
            'event_starts_at' => $data['event_starts_at'],
            'event_ends_at' => $data['event_ends_at'],
            'applications_open_at' => $data['applications_open_at'] ?? null,
            'application_deadline' => $data['application_deadline'],
            'completion_deadline' => $data['completion_deadline'],
            // A surprise event stays hidden and has no QR codes: it is credited by import (Task #86).
            'is_hidden' => $hidden,
            'qr_enabled' => ! $hidden && (bool) ($data['qr_enabled'] ?? false),
            'status' => $publish ? Event::STATUS_PUBLISHED : Event::STATUS_DRAFT,
            'published_at' => $publish ? now() : null,
        ]);

        return redirect()->route('events.mine')->with(
            'success',
            $publish ? __('events.flash.your_event_is_published') : __('events.flash.your_event_is_saved'),
        );
    }
}
