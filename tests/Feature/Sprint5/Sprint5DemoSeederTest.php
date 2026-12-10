<?php

namespace Tests\Feature\Sprint5;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\RoleAssignment;
use App\Models\Topic;
use App\Models\User;
use App\Services\EventApplicationService;
use App\Services\Powers;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReadyMadeRolesSeeder;
use Database\Seeders\Sprint4DemoSeeder;
use Database\Seeders\Sprint5DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Task #176: the people of the design "Accounts, roles and admins" in the demo data. One rule
 * covers every case: what a person sees and earns comes from their roles on areas (Task #171),
 * and the "takes part in its own events" box decides whether people who run events take part in
 * them (Task #172).
 */
class Sprint5DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private Powers $powers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(Sprint5DemoSeeder::class);
        $this->powers = app(Powers::class);
    }

    private function person(string $key): User
    {
        return User::where('email', Sprint5DemoSeeder::PEOPLE[$key][1])->firstOrFail();
    }

    private function holds(User $user, string $area, string $role): bool
    {
        return RoleAssignment::query()->active()
            ->where('user_id', $user->id)
            ->whereHas('topic', fn ($topic) => $topic->where('title', $area))
            ->whereHas('role', fn ($definition) => $definition->where('name', $role))
            ->exists();
    }

    public function test_the_lecturer_organises_and_earns_no_points(): void
    {
        $peter = $this->person('peter');

        $this->assertTrue($this->holds($peter, 'Databases', ReadyMadeRolesSeeder::ORGANISER));
        $this->assertTrue($this->powers->organises($peter));
        $this->assertFalse($this->powers->earnsPoints($peter));
    }

    public function test_the_phd_student_is_a_student_and_an_organiser_with_one_account(): void
    {
        $dora = $this->person('dora');

        $this->assertTrue($this->holds($dora, Sprint5DemoSeeder::DOCTORAL_SCHOOL, ReadyMadeRolesSeeder::STUDENT));
        $this->assertTrue($this->holds($dora, Sprint4DemoSeeder::WEB, ReadyMadeRolesSeeder::ORGANISER));
        $this->assertTrue($this->powers->earnsPoints($dora));
        $this->assertTrue($this->powers->organises($dora));
    }

    public function test_the_student_tutor_takes_no_part_in_the_events_of_the_course_they_help_run(): void
    {
        $gabor = $this->person('gabor');
        $draft = Event::where('title', Sprint5DemoSeeder::TUTOR_EVENT)->firstOrFail();
        $hackathon = Event::where('title', 'Database Design Hackathon')->firstOrFail();
        $csilla = User::where('email', 'sprint2.csilla@example.test')->firstOrFail();

        $this->assertSame(Event::STATUS_DRAFT, $draft->status, 'A tutor\'s event waits for an organiser to publish it.');
        $this->assertTrue($this->powers->earnsPoints($gabor));
        $this->assertFalse($this->powers->takesPartIn($gabor, $hackathon));
        $this->assertFalse(app(EventApplicationService::class)->mayApply($gabor, $hackathon));
        // An ordinary student of the same course may apply: only the tutor role keeps Gábor out.
        $this->assertTrue(app(EventApplicationService::class)->mayApply($csilla, $hackathon));
    }

    public function test_the_team_captain_runs_the_teams_events_and_still_takes_part(): void
    {
        $kata = $this->person('kata');
        $training = Event::where('title', Sprint5DemoSeeder::TEAM_EVENT)->firstOrFail();

        $this->assertSame($kata->id, $training->created_by_id);
        $this->assertTrue($this->powers->takesPartIn($kata, $training));
        $this->assertTrue(EventApplication::where('event_id', $training->id)->where('student_id', $kata->id)->exists());
    }

    public function test_the_office_member_runs_the_faculty_events_without_earning_points(): void
    {
        $judit = $this->person('judit');

        $this->assertTrue($this->holds($judit, 'Faculty of Informatics', Sprint5DemoSeeder::OFFICE_ROLE));
        $this->assertTrue($this->powers->organises($judit));
        $this->assertFalse($this->powers->earnsPoints($judit));
    }

    public function test_the_faculty_area_admin_is_appointed_by_the_top_area_admin(): void
    {
        $laszlo = $this->person('laszlo');
        $olga = User::where('email', Sprint4DemoSeeder::PEOPLE['olga'][1])->firstOrFail();
        $sport = Topic::where('title', 'Faculty of Sport')->firstOrFail();

        $assignment = RoleAssignment::query()->active()
            ->where('user_id', $laszlo->id)
            ->where('topic_id', $sport->id)
            ->firstOrFail();

        $this->assertSame(ReadyMadeRolesSeeder::AREA_ADMIN, $assignment->role->name);
        $this->assertSame($olga->id, $assignment->granted_by_id);
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $users = User::count();
        $assignments = RoleAssignment::count();
        $events = Event::count();

        $this->seed(Sprint5DemoSeeder::class);

        $this->assertSame($users, User::count());
        $this->assertSame($assignments, RoleAssignment::count());
        $this->assertSame($events, Event::count());
    }

    public function test_a_tutor_cannot_apply_to_the_course_events_they_run(): void
    {
        $this->expectException(ValidationException::class);

        app(EventApplicationService::class)->apply(
            $this->person('gabor'),
            Event::where('title', 'Database Design Hackathon')->firstOrFail(),
        );
    }
}
