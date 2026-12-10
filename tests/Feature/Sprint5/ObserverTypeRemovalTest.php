<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Task #168 (N12, 9 November): guests watch the hall screen without a login, so there is no observer
 * account type any more. An older database loses the type, unless an account still holds it.
 */
class ObserverTypeRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_03_100000_remove_the_observer_account_type.php');
    }

    public function test_the_only_account_type_left_is_the_system_admin_flag(): void
    {
        // Task #171 removed the teacher and student account types after the observer (Task #168).
        $this->assertSame(['admin'], array_map(fn (UserRole $type) => $type->value, UserRole::cases()));

        $this->seed(RolePermissionSeeder::class);

        $this->assertFalse(Role::query()->where('name', 'observer')->exists());
    }

    public function test_the_migration_removes_the_unused_observer_type_of_an_older_database(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $observer = Role::create(['name' => 'observer', 'guard_name' => 'web']);
        $observer->givePermissionTo('leaderboard.view');

        $this->migration()->up();

        $this->assertFalse(Role::query()->where('name', 'observer')->exists());
        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $observer->id]);
    }

    public function test_the_migration_stops_while_an_account_still_has_the_observer_type(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Role::create(['name' => 'observer', 'guard_name' => 'web']);
        User::factory()->create()->assignRole('observer');

        try {
            $this->migration()->up();
            $this->fail('The migration did not stop.');
        } catch (RuntimeException $stopped) {
            $this->assertStringContainsString('1 account(s) still have the observer account type', $stopped->getMessage());
        }

        $this->assertTrue(Role::query()->where('name', 'observer')->exists());
    }

    public function test_going_back_brings_the_type_back_with_its_permission(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->migration()->down();

        $this->assertTrue(Role::findByName('observer', 'web')->hasPermissionTo('leaderboard.view'));
    }

    public function test_the_hall_screen_still_opens_without_a_login(): void
    {
        $this->get('/hall')->assertOk();
        $this->getJson('/hall/leaderboards')->assertOk();
    }
}
