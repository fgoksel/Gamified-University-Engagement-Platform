<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use App\Models\BadgeAward;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Services\Powers;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The badge gallery (Sprint 5, U13): the badges a student won, with the day, and the ones still to
 * win from the events they can see, each with how to win it and how rare it is ("12% of the students
 * of Databases have it"). A near goal moves people (the head-start studies in the UX plan).
 */
class BadgeGalleryController extends Controller
{
    /** Badges to win, soonest first; more would turn a gallery into a catalogue. */
    private const TO_WIN = 24;

    public function index(Request $request, Powers $powers): Response
    {
        $user = $request->user();
        abort_unless($powers->earnsPoints($user), 403);

        $won = BadgeAward::query()
            ->where('student_id', $user->id)
            ->with('badge.event:id,title,audience_topic_id,owning_topic_id')
            ->orderByDesc('awarded_at')
            ->get();

        $wonIds = $won->pluck('badge_id')->all();

        $toWin = Badge::query()
            ->whereNotIn('id', $wonIds)
            ->whereHas('event', fn ($events) => $events
                ->where('status', Event::STATUS_PUBLISHED)
                ->where('is_hidden', false)
                ->where('event_ends_at', '>=', now()))
            ->with('event')
            ->get()
            ->filter(fn (Badge $badge) => Gate::forUser($user)->allows('view', $badge->event))
            ->sortBy(fn (Badge $badge) => $badge->event->event_starts_at)
            ->take(self::TO_WIN)
            ->values();

        $rarity = $this->rarity($won->pluck('badge')->filter()->concat($toWin));

        return Inertia::render('Badges/Index', [
            'won' => $won->filter(fn (BadgeAward $award) => $award->badge !== null)->map(fn (BadgeAward $award) => [
                ...$this->card($award->badge, $rarity),
                'won_on' => $award->awarded_at?->translatedFormat('j M Y'),
            ])->values()->all(),
            'toWin' => $toWin->map(fn (Badge $badge) => [
                ...$this->card($badge, $rarity),
                'event_id' => $badge->event->id,
                'event_title' => $badge->event->title,
                'event_starts' => $badge->event->event_starts_at->translatedFormat('D j M, H:i'),
            ])->all(),
        ]);
    }

    /**
     * @param  array<int, ?int>  $rarity
     * @return array{id: int, name: string, description: ?string, icon: string, rarity: ?int, area: ?string}
     */
    private function card(Badge $badge, array $rarity): array
    {
        return [
            'id' => $badge->id,
            'name' => $badge->name,
            'description' => $badge->description,
            'icon' => Badge::iconOf($badge->icon),
            'rarity' => $rarity[$badge->id] ?? null,
            'area' => $badge->event?->audienceTopic?->title ?? $badge->event?->owningTopic?->title,
        ];
    }

    /**
     * How many of the students of the event's area have each badge, in percent: the awards over the
     * people with a role there. Null when the area has nobody yet.
     *
     * @param  Collection<int, Badge>  $badges
     * @return array<int, ?int>
     */
    private function rarity(Collection $badges): array
    {
        $badges = $badges->filter(fn (?Badge $badge) => $badge?->event !== null)->unique('id');
        $awards = BadgeAward::query()->whereIn('badge_id', $badges->pluck('id'))
            ->selectRaw('badge_id, count(*) as holders')->groupBy('badge_id')->pluck('holders', 'badge_id');

        return $badges->mapWithKeys(function (Badge $badge) use ($awards) {
            $area = $badge->event->audience_topic_id ?? $badge->event->owning_topic_id;
            $people = RoleAssignment::query()->active()->where('topic_id', $area)->distinct()->count('user_id');

            return [$badge->id => $people > 0 ? (int) round(100 * min(1, ($awards[$badge->id] ?? 0) / $people)) : null];
        })->all();
    }
}
