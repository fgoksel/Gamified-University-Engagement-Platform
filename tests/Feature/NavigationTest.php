<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Main menu pages of teachers and students (AppLayout): Leaderboard, Events,
 * Profile, and the QR scanner for students.
 */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create()->assignRole($role);

        // A student earns points and a teacher runs events (Task #171): the account type alone
        // no longer says so.
        return match ($role) {
            UserRole::Student => $this->earnPoints($user),
            UserRole::Teacher => $this->runEvents($user),
            default => $user,
        };
    }

    /**
     * @return array<string, array{0: UserRole, 1: string, 2: string}>
     */
    public static function pagesPerRole(): array
    {
        return [
            'teacher today (Sprint 5, U2)' => [UserRole::Teacher, '/', 'Teacher/Today'],
            'teacher all events' => [UserRole::Teacher, '/events', 'Events/Index'],
            'teacher my events' => [UserRole::Teacher, '/my-events', 'Events/Organized'],
            'teacher profile' => [UserRole::Teacher, '/profile', 'Profile/Edit'],
            'teacher topics' => [UserRole::Teacher, '/topics?start=1', 'Topics/Explorer'],
            'student topics' => [UserRole::Student, '/topics?start=1', 'Topics/Explorer'],
            'student home' => [UserRole::Student, '/', 'Home'],
            'student all events' => [UserRole::Student, '/events', 'Events/Index'],
            'student my events' => [UserRole::Student, '/my-events', 'Events/Applied'],
            'student profile' => [UserRole::Student, '/profile', 'Profile/Edit'],
            'student scanner' => [UserRole::Student, '/scan', 'Scan/Index'],
        ];
    }

    #[DataProvider('pagesPerRole')]
    public function test_each_role_opens_its_menu_pages(UserRole $role, string $url, string $component): void
    {
        $this->actingAs($this->userWithRole($role))
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('auth.user.role', $role->value));
    }

    public function test_teachers_cannot_open_the_qr_scanner(): void
    {
        $this->actingAs($this->userWithRole(UserRole::Teacher))
            ->get('/scan')
            ->assertRedirect('/')
            ->assertSessionHas('error', 'You do not have permission to view this page.');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function appPages(): array
    {
        return [
            'all events' => ['/events'],
            'my events' => ['/my-events'],
            'scanner' => ['/scan'],
            'profile' => ['/profile'],
        ];
    }

    #[DataProvider('appPages')]
    public function test_guests_are_sent_to_login(string $url): void
    {
        $this->get($url)->assertRedirect('/login');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function teacherAndStudentPages(): array
    {
        // Pages that need a power (Task #171): taking part, or running events.
        return [
            'my events' => ['/my-events'],
            'scanner' => ['/scan'],
            'passport' => ['/passport'],
            'new event' => ['/events/create'],
        ];
    }

    #[DataProvider('teacherAndStudentPages')]
    public function test_admins_cannot_open_the_pages_of_teachers_and_students(string $url): void
    {
        $this->actingAs($this->userWithRole(UserRole::Admin))->get($url)->assertRedirect('/');
    }

    public function test_everyone_who_signs_in_opens_their_profile_the_system_admin_too(): void
    {
        // Task #171: the app's own pages are for everyone who signs in; the system admin adds a
        // passkey there like anyone else.
        $this->actingAs($this->userWithRole(UserRole::Admin))->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Profile/Edit'));
    }

    /**
     * The system admin sees every event in the app (Task #165, N1); the rest of their work is in the admin panel.
     */
    public function test_admins_open_all_events(): void
    {
        $this->actingAs($this->userWithRole(UserRole::Admin))
            ->get('/events')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Events/Index')
                ->where('auth.user.role', UserRole::Admin->value));
    }

    #[DataProvider('appPages')]
    public function test_a_temporary_password_must_be_changed_first(string $url): void
    {
        $student = User::factory()->create(['must_change_password' => true])
            ->assignRole(UserRole::Student);

        $this->actingAs($student)->get($url)->assertRedirect('/password/change');
    }

    public function test_admins_are_sent_from_the_leaderboard_to_the_admin_panel(): void
    {
        $this->actingAs($this->userWithRole(UserRole::Admin))->get('/')->assertRedirect('/admin');
    }
}
