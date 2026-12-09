<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\Feature;
use App\Models\EventApplication;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\EventReminderNotification;
use App\Services\EventReminders;
use App\Services\LiveAttendanceQr;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U16 (#150): reminders a day and an hour before an event and the alert that check-in is
 * open, each once per student with a place; an e-mail switch per kind of message in Profile, with
 * reminder e-mails off by default until the professor says yes to P6.
 */
class RemindersTest extends EventTestCase
{
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->anna = $this->student('Anna', 'ANNA01');
        $this->assign($this->anna, $this->studentRole(), $this->course);
    }

    private function startsIn(int $minutes): void
    {
        $this->event->update([
            'event_starts_at' => now()->addMinutes($minutes), 'event_ends_at' => now()->addMinutes($minutes + 90),
            'application_deadline' => now()->addMinutes($minutes - 10), 'completion_deadline' => now()->addDays(14),
        ]);
    }

    public function test_a_reminder_goes_a_day_before_and_an_hour_before_once_each(): void
    {
        $this->startsIn(23 * 60);
        $this->accepted($this->anna);
        $pending = $this->student('Pending', 'PEND01');
        $this->accepted($pending, status: EventApplication::PENDING);

        $this->artisan('events:remind')->assertSuccessful();
        $this->artisan('events:remind')->assertSuccessful();

        Notification::assertSentToTimes($this->anna, EventReminderNotification::class, 1);
        Notification::assertNotSentTo($pending, EventReminderNotification::class);

        $this->startsIn(50);
        $this->artisan('events:remind');

        Notification::assertSentTo($this->anna, EventReminderNotification::class, fn ($sent) => $sent->kind === EventReminders::HOUR);
        Notification::assertSentToTimes($this->anna, EventReminderNotification::class, 2);
    }

    public function test_reminder_emails_wait_for_the_professor_unless_the_student_asked_for_them(): void
    {
        $this->startsIn(50);
        $this->accepted($this->anna);

        app(EventReminders::class)->sendDue();
        Notification::assertSentTo($this->anna, EventReminderNotification::class, fn ($sent, array $channels) => $channels === ['database']);

        Setting::turn(Feature::RemindersOn, true);
        $this->assertTrue($this->anna->fresh()->wantsMail('reminders'));

        $this->anna->forceFill(['email_reminders' => false])->save();
        $this->assertFalse($this->anna->fresh()->wantsMail('reminders'));
    }

    public function test_opening_check_in_tells_the_students_with_a_place_once(): void
    {
        $this->accepted($this->anna);
        $organiser = $this->staff([Capability::PointsCredit, Capability::QrCodesManage], name: 'Olga');

        app(LiveAttendanceQr::class)->open($organiser, $this->event);
        app(LiveAttendanceQr::class)->open($organiser, $this->event);

        Notification::assertSentToTimes($this->anna, EventReminderNotification::class, 1);
        Notification::assertSentTo($this->anna, EventReminderNotification::class, fn ($sent) => $sent->kind === EventReminders::CHECKIN);
    }

    public function test_profile_has_an_email_switch_for_each_kind_of_message(): void
    {
        $this->actingAs($this->anna)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailChoices.reminders', false)
                ->where('mailChoices.decisions', true));

        $this->actingAs($this->anna)->put('/profile/notifications', [
            'reminders' => true, 'checkin' => false, 'decisions' => true, 'messages' => false, 'added' => true,
        ])->assertSessionHas('success');

        $anna = $this->anna->fresh();
        $this->assertTrue($anna->wantsMail('reminders'));
        $this->assertFalse($anna->wantsMail('checkin'));
        $this->assertFalse($anna->wantsMail('messages'));
        $this->assertTrue($anna->wantsMail('decisions'));
    }
}
