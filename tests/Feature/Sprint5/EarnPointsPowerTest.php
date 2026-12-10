<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Services\AssignmentService;
use App\Services\TopicAccess;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #171, step 2: the "Earn points" power. Every current student account gets it through its
 * student role (the migration), and whoever may pass on Apply to events may pass it on without
 * holding it, so an area admin makes people students without becoming one.
 */
class EarnPointsPowerTest extends TopicTestCase
{
    private Topic $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = $this->topic('Databases');
    }

    private function migration(): object
    {
        return include database_path('migrations/2026_12_08_200000_add_earn_points_to_student_roles.php');
    }

    /**
     * A role as it was before #171: without Earn points.
     *
     * @param  list<Capability>  $capabilities
     */
    private function oldRole(string $name, array $capabilities): RoleDefinition
    {
        $role = $this->role($name, $capabilities);
        $without = array_values(array_diff($role->capabilityList(), [Capability::EarnPoints->value]));
        DB::table('role_definitions')->where('id', $role->id)->update(['capabilities' => json_encode($without), 'delegable' => json_encode($without)]);

        return $role->refresh();
    }

    public function test_every_student_role_gets_earn_points_and_the_rollback_takes_it_away(): void
    {
        // A database from before #171: the student account type still exists (step 5 removes it).
        $student = $this->makeUser('Anna')->assignRole(Role::findOrCreate('student', 'web'));
        $teacher = $this->makeUser('Olga')->assignRole(Role::findOrCreate('teacher', 'web'));

        $plain = $this->oldRole('Event student', [Capability::View, Capability::EventsView, Capability::EventsApply]);
        $captain = $this->oldRole('Team captain', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::ApplicationsManage]);
        $mixed = $this->oldRole('Helper', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::PointsCredit]);
        $areaAdmin = $this->oldRole('Area admin', RoleDefinition::areaAdminCapabilities());
        $viewer = $this->oldRole('Viewer', [Capability::View, Capability::EventsView]);

        $this->assign($student, $captain, $this->course);
        $this->assign($student, $mixed, $this->course);
        $this->assign($teacher, $mixed, $this->course);
        $this->assign($teacher, $areaAdmin, $this->course);

        $this->migration()->up();

        $this->assertTrue($plain->refresh()->has(Capability::EarnPoints), 'a plain student role earns points');
        $this->assertTrue($captain->refresh()->has(Capability::EarnPoints), 'a role only students hold earns points');
        $this->assertFalse($mixed->refresh()->has(Capability::EarnPoints), 'a role a teacher holds too does not');
        $this->assertFalse($areaAdmin->refresh()->has(Capability::EarnPoints), 'running an area does not make a student');
        $this->assertFalse($viewer->refresh()->has(Capability::EarnPoints), 'without Apply to events, nothing changes');

        $this->migration()->down();

        $this->assertFalse($plain->refresh()->has(Capability::EarnPoints));
        $this->assertFalse($captain->refresh()->has(Capability::EarnPoints));
    }

    public function test_an_area_admin_passes_on_earn_points_without_holding_it(): void
    {
        $areaAdmin = $this->makeUser('Rita');
        $this->assign($areaAdmin, $this->role('Area admin', RoleDefinition::areaAdminCapabilities()), $this->course);
        $student = $this->role('Student', RoleDefinition::plainStudentCapabilities(), []);

        $access = app(TopicAccess::class);
        $this->assertFalse($access->can($areaAdmin, Capability::EarnPoints, $this->course));
        $this->assertContains(Capability::EarnPoints->value, $access->delegable($areaAdmin, $this->course));

        $anna = $this->makeUser('Anna');
        app(AssignmentService::class)->grant($areaAdmin, $this->course, $student, $anna);
        $this->assertTrue(app(TopicAccess::class)->can($anna->fresh(), Capability::EarnPoints, $this->course));
    }

    public function test_someone_who_cannot_pass_on_apply_to_events_cannot_pass_on_earn_points(): void
    {
        $organiser = $this->makeUser('Csilla');
        $powers = [Capability::View, Capability::AccessView, Capability::AccessAssign, Capability::EventsView, Capability::EventsCreate];
        $this->assign($organiser, $this->role('Organiser', $powers), $this->course);

        $this->assertNotContains(Capability::EarnPoints->value, app(TopicAccess::class)->delegable($organiser, $this->course));
    }
}
