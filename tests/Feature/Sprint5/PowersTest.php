<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\Powers;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5: one place answers what a person does in the app (App\Services\Powers), so the screens
 * never ask for the account type. Since Task #171 earning points comes from the Earn points power,
 * not from the student account type.
 */
class PowersTest extends TopicTestCase
{
    public function test_a_student_earns_points_and_does_not_organise(): void
    {
        $student = $this->earnPoints($this->makeUser(UserRole::Student));

        $this->assertSame(
            ['earnsPoints' => true, 'organises' => false, 'systemAdmin' => false],
            app(Powers::class)->shared($student),
        );
    }

    public function test_a_teacher_organises_and_does_not_earn_points(): void
    {
        // Running events comes from a role (Task #171): a teacher account alone does neither.
        $this->assertSame(
            ['earnsPoints' => false, 'organises' => false, 'systemAdmin' => false],
            app(Powers::class)->shared($this->makeUser(UserRole::Teacher)),
        );

        $teacher = $this->runEvents($this->makeUser(UserRole::Teacher));

        $this->assertSame(
            ['earnsPoints' => false, 'organises' => true, 'systemAdmin' => false],
            app(Powers::class)->shared($teacher),
        );
    }

    public function test_the_system_admin_is_neither(): void
    {
        $this->assertSame(
            ['earnsPoints' => false, 'organises' => false, 'systemAdmin' => true],
            app(Powers::class)->shared($this->admin),
        );
    }

    public function test_the_screens_get_the_powers_of_the_signed_in_person(): void
    {
        $student = $this->earnPoints($this->makeUser(UserRole::Student));

        $this->actingAs($student)->get('/events')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.powers.earnsPoints', true)
                ->where('auth.user.powers.organises', false)
                ->where('auth.user.powers.systemAdmin', false));
    }

    public function test_the_people_who_earn_points_hold_the_power(): void
    {
        $anna = $this->earnPoints($this->makeUser(UserRole::Student, 'Anna'));
        $this->makeUser(UserRole::Teacher, 'Ivan');
        // A student account without the power does not earn points (Task #171).
        $bela = $this->makeUser(UserRole::Student, 'Béla');

        $this->assertSame([$anna->id], User::query()->earningPoints()->pluck('id')->all());
        $this->assertFalse(app(Powers::class)->earnsPoints($bela));

        // A role that has ended no longer counts.
        RoleAssignment::query()->where('user_id', $anna->id)->update(['ended_at' => now()]);
        $this->assertFalse(app(Powers::class)->earnsPoints($anna));
        $this->assertSame([], User::query()->earningPoints()->pluck('id')->all());
    }

    public function test_only_people_who_earn_points_close_the_first_steps(): void
    {
        $teacher = $this->makeUser(UserRole::Teacher);

        $this->actingAs($teacher)->post('/home/first-steps/dismiss')->assertRedirect('/');
        $this->assertNull($teacher->fresh()->onboarding_dismissed_at);
    }
}
