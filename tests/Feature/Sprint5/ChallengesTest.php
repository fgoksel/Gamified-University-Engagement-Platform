<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\Feature;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ChallengeReachedNotification;
use App\Services\Challenges;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U27 (#161, P5): a course challenge is a shared goal for an area. Whoever makes the
 * area's leaderboards sets one; the board and Home show how far the area is; when the share is
 * reached, everyone in the area is told and wins the badge together. Off until the professor says yes.
 */
class ChallengesTest extends EventTestCase
{
    private User $organiser;

    private User $anna;

    private User $bela;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->organiser = $this->staff([Capability::LeaderboardsManage], name: 'Olga');
        $this->anna = $this->student('Anna', 'ANNA01');
        $this->bela = $this->student('Béla', 'BELA01');
        $this->assign($this->anna, $this->studentRole(), $this->course);
        $this->assign($this->bela, $this->studentRole(), $this->course);
    }

    /**
     * @return array<string, mixed>
     */
    private function goal(array $data = []): array
    {
        return [
            'topic_id' => $this->course->id, 'title' => 'Databases together', 'events_required' => 2,
            'share_percent' => 50, 'ends_on' => now()->addWeeks(3)->toDateString(), 'badge_name' => 'Team players',
            ...$data,
        ];
    }

    private function credit(User $student, Event $event): void
    {
        PointTransaction::create([
            'student_id' => $student->id, 'event_id' => $event->id, 'semester_id' => $event->semester_id,
            'credited_by_id' => $this->organiser->id, 'points' => 10, 'type' => PointTransaction::CREDIT,
            'source' => 'qr_poster', 'category' => 'academic',
        ]);
    }

    public function test_challenges_wait_for_the_professor(): void
    {
        // A refused page request goes back to Home with "no permission" (bootstrap/app.php).
        $this->actingAs($this->organiser)->post('/challenges', $this->goal())->assertRedirect('/')->assertSessionHas('error');
        $this->assertSame(0, Challenge::query()->count());
        $this->assertSame([], app(Challenges::class)->visibleTo($this->anna));
    }

    public function test_the_area_reaches_its_challenge_and_everyone_is_told(): void
    {
        Setting::turn(Feature::Challenges, true);

        $this->actingAs($this->organiser)->post('/challenges', $this->goal())->assertSessionHas('success');
        $challenge = Challenge::query()->sole();

        $this->credit($this->anna, $this->event);
        $this->credit($this->anna, $this->makeEvent());
        $this->credit($this->bela, $this->makeEvent());

        $shown = app(Challenges::class)->visibleTo($this->bela)[0];
        $this->assertSame(['students' => 2, 'reached' => 1, 'share' => 50, 'mine' => 1, 'achieved' => false], [
            'students' => $shown['students'], 'reached' => $shown['reached'], 'share' => $shown['share'],
            'mine' => $shown['mine'], 'achieved' => $shown['achieved'],
        ]);

        $this->artisan('challenges:check')->assertSuccessful();

        $this->assertNotNull($challenge->fresh()->achieved_at);
        Notification::assertSentTo([$this->anna, $this->bela], ChallengeReachedNotification::class);
        Notification::assertNotSentTo($this->organiser, ChallengeReachedNotification::class);

        // Told once: the next check finds nothing new.
        $this->artisan('challenges:check');
        Notification::assertSentToTimes($this->anna, ChallengeReachedNotification::class, 1);
    }

    public function test_points_taken_back_or_from_before_the_challenge_do_not_count(): void
    {
        Setting::turn(Feature::Challenges, true);
        $this->credit($this->anna, $this->event);

        $this->travel(1)->minutes();
        $challenge = app(Challenges::class)->create($this->organiser, $this->course, $this->goal(['events_required' => 1]));

        $this->assertSame(0, app(Challenges::class)->progress($challenge)['reached']);

        // A credit after it counts, until it is taken back.
        $later = $this->makeEvent();
        $this->credit($this->anna, $later);
        $this->assertSame(1, app(Challenges::class)->progress($challenge)['reached']);

        $credit = PointTransaction::query()->where(['student_id' => $this->anna->id, 'event_id' => $later->id])->sole();
        PointTransaction::create([
            'student_id' => $this->anna->id, 'event_id' => $later->id, 'semester_id' => $later->semester_id,
            'credited_by_id' => $this->organiser->id, 'points' => -10, 'type' => PointTransaction::REVERSAL,
            'source' => 'manual', 'category' => 'academic', 'reversal_of_id' => $credit->id, 'reversal_reason' => 'Scanned by mistake',
        ]);
        $this->assertSame(0, app(Challenges::class)->progress($challenge)['reached']);
    }

    public function test_only_whoever_makes_the_boards_sets_or_ends_a_challenge(): void
    {
        Setting::turn(Feature::Challenges, true);

        $this->actingAs($this->anna)->post('/challenges', $this->goal())->assertRedirect('/')->assertSessionHas('error');
        $this->actingAs($this->organiser)->post('/challenges', $this->goal(['share_percent' => 5]))->assertSessionHasErrors('share_percent');
        $this->actingAs($this->organiser)->post('/challenges', $this->goal(['ends_on' => now()->subDay()->toDateString()]))->assertSessionHasErrors('ends_on');

        $challenge = app(Challenges::class)->create($this->organiser, $this->course, $this->goal());
        $this->actingAs($this->anna)->delete("/challenges/{$challenge->id}")->assertRedirect('/')->assertSessionHas('error');
        $this->assertModelExists($challenge);
        $this->actingAs($this->organiser)->delete("/challenges/{$challenge->id}")->assertSessionHas('success');
        $this->assertModelMissing($challenge);
    }

    public function test_the_board_and_home_show_the_challenge(): void
    {
        Setting::turn(Feature::Challenges, true);
        app(Challenges::class)->create($this->organiser, $this->course, $this->goal());

        $this->actingAs($this->organiser)->get('/leaderboards')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('challenges.0.title', 'Databases together')
                ->where('challenges.0.can_manage', true)
                ->where('challengeAreas.0.title', 'Databases'));

        $this->actingAs($this->anna)->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('challenges.0.title', 'Databases together')
                ->where('challenges.0.can_manage', false));
    }
}
