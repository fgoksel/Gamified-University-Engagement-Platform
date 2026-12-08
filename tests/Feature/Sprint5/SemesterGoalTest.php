<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U26 (#160): a student sets their own points goal for the active semester, sees it as a
 * ring on Home with the points earned in that semester, changes it or drops it. Nobody else sees it.
 */
class SemesterGoalTest extends EventTestCase
{
    private User $anna;

    private Semester $semester;

    protected function setUp(): void
    {
        parent::setUp();

        Semester::query()->update(['status' => 'archived']);
        $this->semester = Semester::create(['name' => '2026 Fall', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonths(2), 'status' => 'active']);
        $this->event->update(['semester_id' => $this->semester->id]);

        $this->anna = $this->student('Anna', 'ANNA01');
        PointTransaction::create([
            'student_id' => $this->anna->id, 'event_id' => $this->event->id, 'semester_id' => $this->semester->id,
            'credited_by_id' => $this->admin->id, 'points' => 30, 'type' => PointTransaction::CREDIT,
            'source' => 'import', 'category' => 'academic',
        ]);
    }

    public function test_home_offers_a_goal_and_shows_the_ring_once_it_is_set(): void
    {
        $this->actingAs($this->anna)->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('goal.semester', '2026 Fall')
                ->where('goal.points', null)
                ->where('goal.earned', 30));

        $this->actingAs($this->anna)->put('/home/goal', ['points' => 100])->assertSessionHas('success');

        $this->actingAs($this->anna)->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('goal.points', 100)->where('goal.earned', 30));
    }

    public function test_a_goal_is_between_1_and_1000_and_can_be_removed(): void
    {
        $this->actingAs($this->anna)->put('/home/goal', ['points' => 0])->assertSessionHasErrors('points');
        $this->actingAs($this->anna)->put('/home/goal', ['points' => 5000])->assertSessionHasErrors('points');

        $this->actingAs($this->anna)->put('/home/goal', ['points' => 50]);
        $this->actingAs($this->anna)->delete('/home/goal')->assertSessionHas('success');

        $this->actingAs($this->anna)->get('/')->assertInertia(fn (Assert $page) => $page->where('goal.points', null));
    }

    public function test_only_people_who_earn_points_set_a_goal(): void
    {
        $this->actingAs($this->makeUser(UserRole::Teacher))->put('/home/goal', ['points' => 50])->assertRedirect('/');
    }
}
