<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\EventApplicationDecisionNotification;
use App\Notifications\EventStatusChangedNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Task #53: in-app notifications about the person's applications.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function student(): User
    {
        $student = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
        $student->assignRole(UserRole::Student);

        // A student earns points (Task #171): the account type alone no longer says so.
        return $this->earnPoints($student);
    }

    private int $minute = 0;

    private function notify(User $user, string $decision, string $title = 'SQL Workshop'): string
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventApplicationDecisionNotification::class,
            'data' => ['decision' => $decision, 'event_id' => 1, 'event_title' => $title],
            // Each one a minute after the last, so "newest first" is unambiguous.
            'created_at' => now()->subHour()->addMinutes(++$this->minute),
        ]);

        return $user->notifications()->latest()->first()->id;
    }

    private function notifyEvent(User $user, string $change, string $title, ?string $reason = null): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => EventStatusChangedNotification::class,
            'data' => ['change' => $change, 'event_id' => 1, 'event_title' => $title, 'reason' => $reason],
            'created_at' => now()->subHour()->addMinutes(++$this->minute),
        ]);
    }

    public function test_the_page_lists_only_my_notifications_with_readable_text(): void
    {
        $me = $this->student();
        $other = $this->student();
        $this->notify($me, EventApplicationDecisionNotification::ACCEPTED, 'SQL Workshop');
        $this->notify($me, EventApplicationDecisionNotification::REJECTED, 'Chess Night');
        $this->notify($me, EventApplicationDecisionNotification::REMOVED, 'Hack Day');
        $this->notify($other, EventApplicationDecisionNotification::ACCEPTED, 'Secret Event');

        $this->actingAs($me)->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index')
                ->has('notifications.data', 3)
                ->where('notifications.data.0.title', 'You were removed from the selection for Hack Day')
                ->where('notifications.data.1.title', 'Your application was not accepted')
                ->where('notifications.data.2.title', 'You were selected for SQL Workshop')
                ->where('notifications.data.2.read', false)
                ->where('notifications.data.2.link', '/my-events'));
    }

    public function test_waitlist_and_event_changes_have_readable_text_too(): void
    {
        $me = $this->student();
        $this->notify($me, EventApplicationDecisionNotification::CONFIRMED, 'SQL Workshop');
        $this->notify($me, EventApplicationDecisionNotification::WAITLISTED, 'Chess Night');
        $this->notify($me, EventApplicationDecisionNotification::PROMOTED, 'Chess Night');
        $this->notifyEvent($me, EventStatusChangedNotification::ON_HOLD, 'Hack Day');
        $this->notifyEvent($me, EventStatusChangedNotification::RESTORED, 'Hack Day');
        $this->notifyEvent($me, EventStatusChangedNotification::CANCELLED, 'Hack Day', 'Speaker is ill');

        $this->actingAs($me)->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifications.data', 6)
                ->where('notifications.data.0.title', 'Hack Day is cancelled')
                ->where('notifications.data.0.body', 'The organizer cancelled the event. It will not take place. Reason: Speaker is ill')
                ->where('notifications.data.1.title', 'Hack Day is back')
                ->where('notifications.data.2.title', 'Hack Day is on hold')
                ->where('notifications.data.3.title', 'A place opened up: you are in for Chess Night')
                ->where('notifications.data.4.title', 'You are on the waitlist for Chess Night')
                ->where('notifications.data.5.title', 'Your place at SQL Workshop is confirmed')
                ->where('notifications.data.5.link', '/my-events'));
    }

    public function test_the_menu_badge_counts_unread_ones(): void
    {
        $me = $this->student();
        $this->notify($me, EventApplicationDecisionNotification::ACCEPTED);
        $this->notify($me, EventApplicationDecisionNotification::REJECTED);

        $this->actingAs($me)->get('/my-events')
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 2));

        $me->notifications()->first()->markAsRead();

        $this->actingAs($me)->get('/my-events')
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 1));
    }

    public function test_reading_one_marks_only_that_one(): void
    {
        $me = $this->student();
        $first = $this->notify($me, EventApplicationDecisionNotification::ACCEPTED);
        $this->notify($me, EventApplicationDecisionNotification::REJECTED);

        $this->actingAs($me)->from('/notifications')->post("/notifications/{$first}/read")
            ->assertRedirect('/notifications');

        $this->assertNotNull($me->notifications()->whereKey($first)->first()->read_at);
        $this->assertSame(1, $me->unreadNotifications()->count());
    }

    public function test_nobody_can_read_someone_elses_notification(): void
    {
        $me = $this->student();
        $other = $this->student();
        $theirs = $this->notify($other, EventApplicationDecisionNotification::ACCEPTED);

        $this->actingAs($me)->post("/notifications/{$theirs}/read")->assertNotFound();
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_mark_all_as_read_touches_only_my_notifications(): void
    {
        $me = $this->student();
        $other = $this->student();
        $this->notify($me, EventApplicationDecisionNotification::ACCEPTED);
        $this->notify($me, EventApplicationDecisionNotification::REJECTED);
        $this->notify($other, EventApplicationDecisionNotification::ACCEPTED);

        $this->actingAs($me)->post('/notifications/read-all')->assertRedirect();

        $this->assertSame(0, $me->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_guests_cannot_use_the_page_and_everyone_who_signs_in_can(): void
    {
        $this->get('/notifications')->assertRedirect('/login');
        $this->post('/notifications/read-all')->assertRedirect('/login');

        // The app's pages are for everyone who signs in (Task #171), the system admin included.
        $admin = User::factory()->create(['status' => 'active', 'must_change_password' => false]);
        $admin->assignRole(UserRole::Admin);
        $this->actingAs($admin)->get('/notifications')->assertOk();
    }

    public function test_an_empty_page_is_fine(): void
    {
        $this->actingAs($this->student())->get('/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('notifications.data', 0));
    }
}
