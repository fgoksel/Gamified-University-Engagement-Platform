<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\User;
use App\Services\CalendarFile;
use App\Services\Powers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * "Add to calendar" (Sprint 5, U17): one event as an iCalendar file, for whoever may see it. And the
 * personal calendar feed: a secret link that a phone or Outlook subscribes to once, which then always
 * holds the events the person has a place at (and the events they organise).
 */
class EventCalendarController extends Controller
{
    /** How far back the feed goes, so last week's events stay in the calendar. */
    private const FEED_DAYS_BACK = 60;

    public function __construct(private CalendarFile $calendar) {}

    public function show(Request $request, Event $event): Response
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $event), 404);

        $file = Str::slug($event->title) ?: 'event';

        return response($this->calendar->document([$event], $request->getHost()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$file.'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The feed behind the secret link. No login: the link itself is the key, so a calendar app can
     * read it; an unknown or switched-off link, or a deactivated account, finds nothing.
     */
    public function feed(Request $request, string $token): Response
    {
        $user = User::query()->where('calendar_token', $token)->where('status', 'active')->first();
        abort_if($user === null || strlen($token) < 40, 404);

        $events = Event::query()
            ->whereIn('status', [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED])
            ->where('event_ends_at', '>=', now()->subDays(self::FEED_DAYS_BACK))
            ->where(function ($query) use ($user) {
                $query->whereIn('id', EventApplication::query()
                    ->where('student_id', $user->id)
                    ->where('status', EventApplication::ACCEPTED)
                    ->select('event_id'));

                if (app(Powers::class)->organises($user)) {
                    $query->orWhere('created_by_id', $user->id);
                }
            })
            ->orderBy('event_starts_at')
            ->get();

        return response($this->calendar->document($events, $request->getHost(), __('calendar.feed_name', ['app' => config('app.name')])), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Cache-Control' => 'private, max-age=900',
        ]);
    }

    /**
     * Make a new link (the old one stops working) or the first one, from Profile.
     */
    public function renew(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => Str::random(48)])->save();

        return back()->with('success', __('calendar.link_made'));
    }

    /**
     * Turn the feed off: the link stops working.
     */
    public function disable(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => null])->save();

        return back()->with('success', __('calendar.link_off'));
    }
}
