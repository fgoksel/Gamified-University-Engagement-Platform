<?php

namespace App\Services;

use App\Enums\Capability;
use App\Enums\Feature;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\PointTransaction;
use App\Models\RoleAssignment;
use App\Models\Setting;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\ChallengeReachedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Course challenges (Sprint 5, U27, P5): a shared goal for an area. Whoever makes the area's
 * leaderboards sets one: how many events each student takes part in, what share of the students
 * must get there, and by when. The students of the area are the people with a role there that
 * earns points; taking part means points from an event of the area, not taken back. When the share
 * is reached, everyone in the area is told and wins the challenge's badge together.
 */
class Challenges
{
    public function __construct(private TopicAccess $access) {}

    public function enabled(): bool
    {
        return Setting::isOn(Feature::Challenges);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $actor, Topic $topic, array $data): Challenge
    {
        abort_unless($this->enabled() && app(AreaLeaderboards::class)->canManage($actor, $topic), 403);

        $clean = Validator::make($data, [
            'title' => ['required', 'string', 'max:120'],
            'events_required' => ['required', 'integer', 'min:1', 'max:20'],
            'share_percent' => ['required', 'integer', 'min:10', 'max:100'],
            'ends_on' => ['required', 'date', 'after:today'],
            'badge_name' => ['required', 'string', 'max:60'],
            'badge_icon' => ['nullable', Rule::in(Badge::ICONS)],
        ])->validate();

        return Challenge::create([...$clean, 'topic_id' => $topic->id, 'created_by_id' => $actor->id]);
    }

    /**
     * The challenges a person sees: those of the areas they can open, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function visibleTo(User $user): array
    {
        if (! $this->enabled()) {
            return [];
        }

        return Challenge::query()->with('topic:id,title')->latest()->limit(50)->get()
            ->filter(fn (Challenge $challenge) => $challenge->topic !== null && $this->access->canView($user, $challenge->topic))
            ->map(fn (Challenge $challenge) => $this->present($challenge, $user))
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Challenge $challenge, ?User $viewer = null): array
    {
        $progress = $this->progress($challenge);

        return [
            'id' => $challenge->id,
            'area' => $challenge->topic?->title,
            'title' => $challenge->title,
            'events_required' => $challenge->events_required,
            'share_percent' => $challenge->share_percent,
            'ends_on' => $challenge->ends_on->translatedFormat('j M Y'),
            'badge_name' => $challenge->badge_name,
            'badge_icon' => Badge::iconOf($challenge->badge_icon),
            'achieved' => $challenge->achieved_at !== null,
            ...$progress,
            'mine' => $viewer !== null ? ($progress['done_ids'][$viewer->id] ?? null) : null,
            'done_ids' => null,
            'can_manage' => $viewer !== null && $challenge->topic !== null && app(AreaLeaderboards::class)->canManage($viewer, $challenge->topic),
        ];
    }

    /**
     * Who is in the challenge and how far they are.
     *
     * @return array{students: int, reached: int, share: int, done_ids: array<int, int>}
     */
    public function progress(Challenge $challenge): array
    {
        $students = $this->students($challenge);

        $done = PointTransaction::query()
            ->where('type', PointTransaction::CREDIT)
            ->whereIn('student_id', $students)
            ->whereIn('event_id', DB::table('events')
                ->whereIn('owning_topic_id', DB::table('topic_closure')->where('ancestor_id', $challenge->topic_id)->select('descendant_id'))
                ->select('id'))
            ->where('created_at', '>=', $challenge->created_at)
            ->whereDate('created_at', '<=', $challenge->ends_on)
            ->whereNotExists(fn ($reversal) => $reversal->from('point_transactions as reversals')->whereColumn('reversals.reversal_of_id', 'point_transactions.id'))
            ->selectRaw('student_id, count(distinct event_id) as events')
            ->groupBy('student_id')
            ->pluck('events', 'student_id')
            ->map(fn ($events) => (int) $events)
            ->all();

        $reached = collect($done)->filter(fn (int $events) => $events >= $challenge->events_required)->count();
        $total = count($students);

        return [
            'students' => $total,
            'reached' => $reached,
            'share' => $total > 0 ? (int) floor(100 * $reached / $total) : 0,
            'done_ids' => $done,
        ];
    }

    /**
     * Mark the challenges whose share is reached and tell their students. Run by the scheduler.
     */
    public function checkAll(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $reached = 0;

        Challenge::query()->whereNull('achieved_at')->whereDate('ends_on', '>=', now()->subDay())->get()
            ->each(function (Challenge $challenge) use (&$reached) {
                $progress = $this->progress($challenge);

                if ($progress['students'] > 0 && $progress['share'] >= $challenge->share_percent) {
                    $challenge->update(['achieved_at' => now()]);
                    User::query()->whereIn('id', $this->students($challenge))->get()
                        ->each(fn (User $student) => $student->notify(new ChallengeReachedNotification($challenge->id, $challenge->title, $challenge->badge_name, $challenge->topic?->title ?? '')));
                    $reached++;
                }
            });

        return $reached;
    }

    /**
     * The area's students: active people with a role there that lets them apply to events.
     *
     * @return list<int>
     */
    private function students(Challenge $challenge): array
    {
        return RoleAssignment::query()->active()
            ->where('topic_id', $challenge->topic_id)
            ->with('role', 'user:id,status')
            ->get()
            ->filter(fn (RoleAssignment $assignment) => $assignment->role?->has(Capability::EventsApply) && $assignment->user?->status === 'active')
            ->pluck('user_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * The areas where a person may set a challenge, for the form.
     *
     * @return Collection<int, Topic>
     */
    public function areasFor(User $user): Collection
    {
        $ids = $this->access->isSystemAdmin($user)
            ? Topic::query()->notArchived()->limit(200)->pluck('id')->all()
            : $this->access->topicIdsHolding($user, Capability::LeaderboardsManage);

        return Topic::query()->whereIn('id', $ids)->notArchived()->orderBy('title')->get(['id', 'title']);
    }
}
