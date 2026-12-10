<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Exceptions\EventActionRefused;
use App\Models\Event;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Services\PointLedger;
use App\Services\RoleService;
use Database\Seeders\ReadyMadeRolesSeeder;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #172 ("Accounts, roles and admins", rule 2; professor question P8): each role has a box "takes
 * part in its own events". A student tutor with the box unticked gets no points from the events of the
 * course they help run, and does not apply to them; a team captain with the box ticked plays and earns
 * like the team. Nobody gives themselves points either way (rule 1, already enforced).
 */
class TakesPartTest extends EventTestCase
{
    private Topic $web;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->web = $this->topic('Web Development', $this->faculty);
        $this->teacher = $this->staff([Capability::PointsCredit, Capability::ApplicationsManage], $this->faculty, 'Teacher');
    }

    private function tutorRole(bool $takesPart): RoleDefinition
    {
        $role = $this->role($takesPart ? 'Team captain' : 'Student tutor', [
            Capability::View, Capability::EventsView, Capability::EventsCreate, Capability::ApplicationsManage,
            Capability::PointsCredit, Capability::QrCodesManage,
        ]);
        $role->update(['takes_part_in_own_events' => $takesPart]);

        return $role;
    }

    /**
     * An event run by $area and announced to the whole faculty, where the student role is held.
     */
    private function facultyEvent(Topic $area): Event
    {
        return $this->makeEvent(['owning_topic_id' => $area->id, 'audience_topic_id' => $this->faculty->id]);
    }

    /**
     * Hanna: Student on the faculty, Student tutor on Databases with the box unticked.
     */
    private function hanna(): User
    {
        $hanna = $this->student('Hanna', 'HANNA1');
        $this->assign($hanna, $this->studentRole(), $this->faculty);
        $this->assign($hanna, $this->tutorRole(false), $this->course);

        return $hanna;
    }

    public function test_a_tutor_whose_role_does_not_take_part_gets_no_points_from_the_course_they_help_run(): void
    {
        $hanna = $this->hanna();
        $databases = $this->facultyEvent($this->course);
        $this->accepted($hanna, $databases);

        try {
            app(PointLedger::class)->credit($databases, $hanna, $this->teacher, PointLedger::PASSPORT);
            $this->fail('A tutor who does not take part was credited.');
        } catch (EventActionRefused $refused) {
            $this->assertSame('helps_run', $refused->reason);
        }

        $this->assertFalse($hanna->can('apply', $databases));
    }

    public function test_the_same_tutor_earns_points_everywhere_else_in_the_faculty(): void
    {
        $hanna = $this->hanna();
        $web = $this->facultyEvent($this->web);
        $this->accepted($hanna, $web);

        $credit = app(PointLedger::class)->credit($web, $hanna, $this->teacher, PointLedger::PASSPORT);

        $this->assertSame($hanna->id, $credit->student_id);
        $this->assertTrue($hanna->can('apply', $this->facultyEvent($this->web)));
    }

    public function test_a_captain_whose_role_takes_part_plays_and_earns_but_never_credits_himself(): void
    {
        $adam = $this->student('Ádám', 'ADAM01');
        $this->assign($adam, $this->studentRole(), $this->faculty);
        $this->assign($adam, $this->tutorRole(true), $this->course);
        $training = $this->facultyEvent($this->course);
        $this->accepted($adam, $training);

        $this->assertTrue($adam->can('apply', $this->facultyEvent($this->course)));

        try {
            app(PointLedger::class)->credit($training, $adam, $adam, PointLedger::PASSPORT);
            $this->fail('Someone credited himself.');
        } catch (EventActionRefused $refused) {
            $this->assertSame('self_credit', $refused->reason);
        }

        $this->assertSame($adam->id, app(PointLedger::class)->credit($training, $adam, $this->teacher, PointLedger::PASSPORT)->student_id);
    }

    public function test_the_role_form_saves_the_box_and_the_roles_page_shows_it(): void
    {
        $this->actingAs($this->admin)->post('/topics/roles', [
            'name' => 'Course helper',
            'capabilities' => ['topic.view', 'events.view', 'events.create'],
            'delegable' => [],
            'takes_part_in_own_events' => false,
        ])->assertSessionHasNoErrors();

        $role = RoleDefinition::where('name', 'Course helper')->firstOrFail();
        $this->assertFalse($role->takes_part_in_own_events);

        $this->actingAs($this->admin)->get('/topics/roles')->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'roles',
                fn ($roles) => collect($roles)->firstWhere('name', 'Course helper')['takes_part_in_own_events'] === false,
            ));
    }

    public function test_unticking_the_box_of_a_role_in_use_asks_first_like_a_change_of_power(): void
    {
        $captain = $this->tutorRole(true);
        $this->assign($this->student('Holder'), $captain, $this->course);

        $this->expectException(ValidationException::class);

        app(RoleService::class)->update($this->admin, $captain, [
            'name' => $captain->name,
            'capabilities' => $captain->capabilityList(),
            'delegable' => $captain->delegableList(),
            'takes_part_in_own_events' => false,
        ]);
    }

    public function test_the_ready_made_student_tutor_takes_part_until_the_professor_answers_p8(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        $this->assertTrue(RoleDefinition::where('name', ReadyMadeRolesSeeder::STUDENT_TUTOR)->firstOrFail()->takes_part_in_own_events);
    }

    public function test_going_back_stops_while_a_role_does_not_take_part(): void
    {
        $this->tutorRole(false);
        $migration = require database_path('migrations/2026_12_08_100000_add_takes_part_to_role_definitions.php');

        $this->expectException(RuntimeException::class);

        $migration->down();
    }
}
