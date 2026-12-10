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

    /**
     * A person by what they do (Task #171): 'admin' (the system admin flag), 'organiser' (runs
     * events), 'student' (earns points) or 'both' (Gergő and Ádám in the roles PDF).
     */
    private function person(string $kind): User
    {
        $user = User::factory()->create();

        return match ($kind) {
            'admin' => $user->assignRole(UserRole::Admin),
            'organiser' => $this->runEvents($user),
            'student' => $this->earnPoints($user),
            'both' => $this->runEvents($this->earnPoints($user)),
        };
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function pagesPerRole(): array
    {
        return [
            'organiser today (Sprint 5, U2)' => ['organiser', '/', 'Teacher/Today'],
            'organiser all events' => ['organiser', '/events', 'Events/Index'],
            'organiser my events' => ['organiser', '/my-events', 'Events/Organized'],
            'organiser profile' => ['organiser', '/profile', 'Profile/Edit'],
            'organiser topics' => ['organiser', '/topics?start=1', 'Topics/Explorer'],
            'student topics' => ['student', '/topics?start=1', 'Topics/Explorer'],
            'student home' => ['student', '/', 'Home'],
            'student all events' => ['student', '/events', 'Events/Index'],
            'student my events' => ['student', '/my-events', 'Events/Applied'],
            'student profile' => ['student', '/profile', 'Profile/Edit'],
            'student scanner' => ['student', '/scan', 'Scan/Index'],
            // Task #171: someone who does both gets both.
            'both home' => ['both', '/', 'Home'],
            'both today' => ['both', '/today', 'Teacher/Today'],
            'both organised events' => ['both', '/my-events', 'Events/Organized'],
            'both applications' => ['both', '/my-events?view=applied', 'Events/Applied'],
            'both scanner' => ['both', '/scan', 'Scan/Index'],
        ];
    }

    #[DataProvider('pagesPerRole')]
    public function test_each_role_opens_its_menu_pages(string $kind, string $url, string $component): void
    {
        $this->actingAs($this->person($kind))
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('auth.user.powers.earnsPoints', in_array($kind, ['student', 'both'], true))
                ->where('auth.user.powers.organises', in_array($kind, ['organiser', 'both'], true)));
    }

    public function test_only_people_who_run_events_open_today_on_its_own_address(): void
    {
        $this->actingAs($this->person('student'))->get('/today')->assertRedirect('/');
    }

    public function test_teachers_cannot_open_the_qr_scanner(): void
    {
        $this->actingAs($this->person('organiser'))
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
        $this->actingAs($this->person('admin'))->get($url)->assertRedirect('/');
    }

    public function test_everyone_who_signs_in_opens_their_profile_the_system_admin_too(): void
    {
        // Task #171: the app's own pages are for everyone who signs in; the system admin adds a
        // passkey there like anyone else.
        $this->actingAs($this->person('admin'))->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Profile/Edit'));
    }

    /**
     * The system admin sees every event in the app (Task #165, N1); the rest of their work is in the admin panel.
     */
    public function test_admins_open_all_events(): void
    {
        $this->actingAs($this->person('admin'))
            ->get('/events')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Events/Index')
                ->where('auth.user.powers.systemAdmin', true));
    }

    #[DataProvider('appPages')]
    public function test_a_temporary_password_must_be_changed_first(string $url): void
    {
        $student = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($student)->get($url)->assertRedirect('/password/change');
    }

    public function test_admins_are_sent_from_the_leaderboard_to_the_admin_panel(): void
    {
        $this->actingAs($this->person('admin'))->get('/')->assertRedirect('/admin');
    }
}
