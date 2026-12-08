<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Services\Powers;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #171, step 5: the teacher and student account types go. The migration refuses while a
 * student account would stop being a student without anyone deciding so; its rollback gives the
 * account types back from the powers.
 */
class AccountTypesRemovalTest extends TopicTestCase
{
    private function migration(): object
    {
        return include database_path('migrations/2026_12_08_210000_remove_teacher_and_student_account_types.php');
    }

    /**
     * The account types as a database from before #171 has them.
     */
    private function oldTypes(): void
    {
        Role::findOrCreate('teacher', 'web')->givePermissionTo(Permission::findOrCreate('topic_tags.request', 'web'));
        Role::findOrCreate('student', 'web')->givePermissionTo(Permission::findOrCreate('events.apply', 'web'));
    }

    public function test_it_refuses_while_a_student_with_a_role_holds_no_earn_points(): void
    {
        $this->oldTypes();
        $anna = $this->makeUser('Anna')->assignRole('student');
        // Anna is somewhere: she reads an area, through a role without Earn points.
        $this->assign($anna, $this->viewer(), $this->topic('Databases'));
        $this->earnPoints($this->makeUser('Béla')->assignRole('student'));

        try {
            $this->migration()->up();
            $this->fail('The migration removed the account types although Anna earns no points.');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString($anna->email, $refused->getMessage());
        }

        // Nothing changed.
        $this->assertTrue(Role::query()->where('name', 'student')->exists());
        $this->assertTrue($anna->fresh()->hasRole('student'));
    }

    public function test_it_removes_the_types_and_the_rollback_gives_them_back_from_the_powers(): void
    {
        $this->oldTypes();
        $anna = $this->earnPoints($this->makeUser('Anna')->assignRole('student'));
        $olga = $this->runEvents($this->makeUser('Olga')->assignRole('teacher'));
        // A deactivated student without a role does not stop it, nor one who is nowhere yet
        // (no role, no points: Nóra waits for an import in the Sprint 3 demo).
        $this->makeUser('Gone', 'inactive')->assignRole('student');
        $nora = $this->makeUser('Nóra')->assignRole('student');

        $this->migration()->up();

        $this->assertSame(['admin'], Role::query()->pluck('name')->all());
        $this->assertFalse(Permission::query()->where('name', 'events.apply')->exists());
        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
        // What people do does not change: it comes from their roles.
        $this->assertTrue(app(Powers::class)->earnsPoints($anna));
        $this->assertTrue(app(Powers::class)->organises($olga));

        $this->migration()->down();

        $this->assertTrue($anna->fresh()->hasRole('student'));
        $this->assertTrue($olga->fresh()->hasRole('teacher'));
        // Nóra earned nothing and ran nothing: no type comes back for her.
        $this->assertSame([], $nora->fresh()->getRoleNames()->all());
        $this->assertFalse($this->admin->fresh()->hasRole('student'));
        $this->assertTrue(Role::findByName('student')->hasPermissionTo('events.apply'));
        $this->assertTrue(Role::findByName('teacher')->hasPermissionTo('topic_tags.request'));
    }

    public function test_someone_who_earns_points_and_runs_events_gets_the_student_type_back(): void
    {
        $gergo = $this->runEvents($this->earnPoints($this->makeUser('Gergő')));

        $this->migration()->down();

        $this->assertSame(['student'], $gergo->fresh()->getRoleNames()->all());
        $this->assertSame(Capability::EarnPoints->value, 'points.earn');
    }
}
