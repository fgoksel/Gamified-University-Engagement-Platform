<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReadyMadeRolesSeeder;
use Database\Seeders\Sprint4DemoSeeder;
use Database\Seeders\Sprint5DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task #154: the Sprint 5 demo, step by step, on the real demo data (DatabaseSeeder, then
 * Sprint5DemoSeeder, which runs the Sprint 2 to 4 data first). Each test is one step of the demo
 * script and opens the pages that step shows, as the person who shows them. Run it before a
 * presentation: a step that fails here would fail in the room.
 */
class Sprint5DemoWalkthroughTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(Sprint5DemoSeeder::class);
    }

    private function person(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function event(string $title): Event
    {
        return Event::where('title', $title)->firstOrFail();
    }

    public function test_step_1_the_front_door_works_without_signing_in(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
        $this->get('/hall')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Screen/Hall'));
    }

    public function test_step_2_anna_sees_the_running_lab_as_her_next_step(): void
    {
        $anna = $this->person('sprint2.anna@example.test');
        $lab = $this->event('Indexing Lab');

        $this->actingAs($anna)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('now.kind', 'running')
            ->where('now.event.id', $lab->id)
            ->where('auth.user.powers.earnsPoints', true)
            ->where('auth.user.powers.organises', false));

        $this->actingAs($anna)->get('/events')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Events/Index'));
        $this->actingAs($anna)->get("/events/{$lab->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('Events/Show'));
        $this->actingAs($anna)->get('/my-events')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Events/Applied'));
    }

    public function test_step_3_rita_runs_check_in_from_today_and_anna_can_scan(): void
    {
        $rita = $this->person('sprint4.rita@example.test');
        $anna = $this->person('sprint2.anna@example.test');
        $lab = $this->event('Indexing Lab');

        $this->actingAs($rita)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Teacher/Today')
            ->where('today.0.id', $lab->id)
            ->where('today.0.running', true));

        $this->actingAs($rita)->get("/events/{$lab->id}/checkin/screen")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Screen/AttendanceQr'));
        $this->actingAs($rita)->get("/events/{$lab->id}/applicants")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Events/Applicants'));
        $this->actingAs($rita)->get("/events/{$lab->id}/applicants/export")->assertOk();

        $this->actingAs($anna)->get('/scan')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Scan/Index'));
        $this->actingAs($anna)->get('/leaderboards')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Leaderboards/Index'));
    }

    public function test_step_4_olga_gives_anna_an_organiser_role_and_anna_gets_both_menus(): void
    {
        $olga = $this->person(Sprint4DemoSeeder::PEOPLE['olga'][1]);
        $anna = $this->person('sprint2.anna@example.test');
        $web = Topic::where('title', Sprint4DemoSeeder::WEB)->firstOrFail();
        $organiser = RoleDefinition::where('name', ReadyMadeRolesSeeder::ORGANISER)->whereNull('topic_id')->firstOrFail();

        $this->actingAs($olga)->post("/topics/{$web->id}/invitations", [
            'name' => $anna->name,
            'email' => $anna->email,
            'role_definition_id' => $organiser->id,
            'parent_topic_ids' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($anna)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.powers.earnsPoints', true)
            ->where('auth.user.powers.organises', true));
        $this->actingAs($anna)->get('/today')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Teacher/Today'));
    }

    public function test_step_4_the_people_of_the_design_sign_in_to_the_right_home(): void
    {
        $homes = [
            'peter' => ['Teacher/Today', false, true],
            'dora' => ['Home', true, true],
            'gabor' => ['Home', true, true],
            'kata' => ['Home', true, true],
            'judit' => ['Teacher/Today', false, true],
            'laszlo' => ['Teacher/Today', false, true],
        ];

        foreach ($homes as $key => [$component, $earnsPoints, $organises]) {
            $this->actingAs($this->person(Sprint5DemoSeeder::PEOPLE[$key][1]))->get('/')->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('auth.user.powers.earnsPoints', $earnsPoints)
                    ->where('auth.user.powers.organises', $organises));
        }
    }

    public function test_step_5_ivan_opens_organized_by_me_and_duplicates_an_event(): void
    {
        $ivan = $this->person('sprint2.ivan@example.test');
        $joins = $this->event('SQL Joins Workshop');

        $this->actingAs($ivan)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Teacher/Today'));
        // Organized by me is /my-events for an organiser (/events is All events).
        $this->actingAs($ivan)->get('/my-events')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Events/Organized'));
        // Duplicate opens the new-event form filled in from the workshop.
        $this->actingAs($ivan)->get("/events/create?from={$joins->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Events/Create'));
    }

    public function test_step_6_the_system_admin_opens_the_panel_pages(): void
    {
        $admin = User::role(UserRole::Admin)->orderBy('id')->firstOrFail();
        // In the room the system admin chooses a new password at the first sign-in (see Before the demo).
        $admin->forceFill(['must_change_password' => false])->save();

        foreach (['/admin', '/admin/people', '/admin/semesters', '/admin/optional-features', '/admin/event-moderation'] as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }

        $this->actingAs($admin)->get('/events/'.$this->event('Indexing Lab')->id)->assertOk();
    }
}
