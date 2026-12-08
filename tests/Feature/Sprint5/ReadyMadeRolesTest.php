<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\RoleDefinition;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReadyMadeRolesSeeder;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #166: every school starts with the roles Area admin, Organiser, Student and Student tutor,
 * full by default. They are ordinary global roles; for less, someone makes a lighter copy.
 */
class ReadyMadeRolesTest extends TopicTestCase
{
    private function ready(string $name): RoleDefinition
    {
        return RoleDefinition::query()->whereNull('topic_id')->where('name', $name)->sole();
    }

    public function test_the_main_seeder_makes_the_four_ready_made_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (array_keys(ReadyMadeRolesSeeder::roles()) as $name) {
            $role = $this->ready($name);
            $this->assertNull($role->archived_at, "{$name} should be in use");
            $this->assertNotEmpty($role->description);
        }

        // Area admin: everything in the area except earning points there (Task #171); the Student
        // role earns them.
        $allButEarning = array_map(fn (Capability $capability) => $capability->value, RoleDefinition::areaAdminCapabilities());
        $this->assertSame($allButEarning, $this->ready(ReadyMadeRolesSeeder::AREA_ADMIN)->capabilityList());
        $this->assertSame($allButEarning, $this->ready(ReadyMadeRolesSeeder::AREA_ADMIN)->delegableList());
        $this->assertNotContains(Capability::EarnPoints->value, $allButEarning);
        $this->assertTrue($this->ready(ReadyMadeRolesSeeder::STUDENT)->has(Capability::EarnPoints));
    }

    public function test_every_ready_made_role_holds_what_its_powers_need_and_passes_on_only_what_it_has(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        foreach (array_keys(ReadyMadeRolesSeeder::roles()) as $name) {
            $role = $this->ready($name);
            $has = $role->capabilityList();

            foreach ($has as $value) {
                foreach (Capability::from($value)->requires() as $needed) {
                    $this->assertContains($needed->value, $has, "{$name}: {$value} needs {$needed->value}");
                }
            }

            $this->assertSame([], array_values(array_diff($role->delegableList(), $has)), "{$name} passes on more than it has");
        }
    }

    public function test_the_area_admin_runs_everything_and_the_others_pass_nothing_on(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        // An area admin invites and imports people and appoints area admins below (Tasks #104, #166).
        $areaAdmin = $this->ready(ReadyMadeRolesSeeder::AREA_ADMIN);
        foreach ([Capability::AccessAssign, Capability::InvitePeople, Capability::DefineRoles, Capability::CategoriesManage] as $power) {
            $this->assertTrue($areaAdmin->has($power), $power->value);
        }

        foreach ([ReadyMadeRolesSeeder::ORGANISER, ReadyMadeRolesSeeder::STUDENT, ReadyMadeRolesSeeder::STUDENT_TUTOR] as $name) {
            $this->assertSame([], $this->ready($name)->delegableList(), $name);
        }
    }

    public function test_the_student_role_is_a_plain_student_role_for_general_areas(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        $student = $this->ready(ReadyMadeRolesSeeder::STUDENT);

        // Task #133: a general area gives only a plain student role.
        $this->assertTrue($student->isPlainStudentRole());
        $this->assertTrue($student->has(Capability::EventsApply));
    }

    public function test_a_student_tutor_makes_drafts_and_helps_run_events_but_does_not_publish(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        $tutor = $this->ready(ReadyMadeRolesSeeder::STUDENT_TUTOR);

        $this->assertTrue($tutor->has(Capability::EventsCreate));
        $this->assertTrue($tutor->has(Capability::PointsCredit));
        $this->assertTrue($tutor->has(Capability::QrCodesManage));
        $this->assertFalse($tutor->has(Capability::EventsManage));
        $this->assertFalse($tutor->has(Capability::AccessAssign));
    }

    public function test_the_organiser_runs_events_and_makes_leaderboards_but_gives_no_roles(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        $organiser = $this->ready(ReadyMadeRolesSeeder::ORGANISER);

        foreach ([Capability::EventsCreate, Capability::EventsManage, Capability::ApplicationsManage, Capability::PointsCredit, Capability::QrCodesManage, Capability::LeaderboardsManage] as $power) {
            $this->assertTrue($organiser->has($power), $power->value);
        }
        $this->assertFalse($organiser->has(Capability::AccessAssign));
        $this->assertFalse($organiser->has(Capability::EventsApply));
    }

    public function test_running_again_adds_nothing_and_keeps_what_people_changed(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);
        $this->ready(ReadyMadeRolesSeeder::ORGANISER)->update(['description' => 'Our own words']);
        $this->ready(ReadyMadeRolesSeeder::STUDENT_TUTOR)->update(['archived_at' => now()]);
        $count = RoleDefinition::count();

        $this->seed(ReadyMadeRolesSeeder::class);

        $this->assertSame($count, RoleDefinition::count());
        $this->assertSame('Our own words', $this->ready(ReadyMadeRolesSeeder::ORGANISER)->description);
        $this->assertNotNull($this->ready(ReadyMadeRolesSeeder::STUDENT_TUTOR)->archived_at);
    }

    public function test_a_global_role_someone_already_made_with_that_name_is_kept(): void
    {
        $this->role(ReadyMadeRolesSeeder::STUDENT, [Capability::View]);

        $this->seed(ReadyMadeRolesSeeder::class);

        $this->assertSame([Capability::View->value], $this->ready(ReadyMadeRolesSeeder::STUDENT)->capabilityList());
        $this->assertSame(4, RoleDefinition::query()->whereNull('topic_id')->count());
    }

    public function test_the_roles_are_marked_as_made_by_the_first_system_admin(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);

        $this->assertSame($this->admin->id, $this->ready(ReadyMadeRolesSeeder::AREA_ADMIN)->created_by_id);
    }

    public function test_an_area_admin_makes_a_lighter_copy_for_their_own_area(): void
    {
        $this->seed(ReadyMadeRolesSeeder::class);
        $university = $this->topic('University');
        $faculty = $this->topic('Faculty of Informatics', $university);
        $bela = $this->makeUser(UserRole::Teacher, 'Béla');
        $this->assign($bela, $this->ready(ReadyMadeRolesSeeder::AREA_ADMIN), $faculty);

        // The PDF's example: "Area admin, no imports" for someone who should not bring people in.
        $lighter = array_values(array_diff(Capability::values(), [Capability::InvitePeople->value]));

        $this->actingAs($bela)
            ->post('/topics/roles', [
                'name' => 'Area admin, no imports',
                'scope_topic_id' => $faculty->id,
                'capabilities' => $lighter,
                'delegable' => $lighter,
            ])
            ->assertRedirect(route('topics.roles.index'))
            ->assertSessionHasNoErrors();

        $copy = RoleDefinition::query()->where('name', 'Area admin, no imports')->sole();
        $this->assertSame($faculty->id, $copy->topic_id);
        $this->assertFalse($copy->has(Capability::InvitePeople));
        $this->assertTrue($this->ready(ReadyMadeRolesSeeder::AREA_ADMIN)->has(Capability::InvitePeople));
    }
}
