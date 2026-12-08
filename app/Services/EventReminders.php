<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventApplication;
use App\Models\User;
use App\Notifications\EventReminderNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Reminders that bring people back (Sprint 5, U16): a day before and an hour before an event, and the
 * moment its check-in opens, to every active student with a place. Each one goes once per student
 * (event_reminders keeps them), in the app always, by e-mail as the student chose (User::wantsMail).
 */
class EventReminders
{
    public const DAY = 'day';

    public const HOUR = 'hour';

    public const CHECKIN = 'checkin';

    /**
     * Send what is due now. Run every few minutes by the scheduler (events:remind).
     *
     * @return int how many reminders went out
     */
    public function sendDue(): int
    {
        $sent = 0;

        foreach ([self::DAY => now()->addDay(), self::HOUR => now()->addHour()] as $kind => $until) {
            $events = Event::query()
                ->where('status', Event::STATUS_PUBLISHED)
                ->where('event_starts_at', '>', now())
                ->where('event_starts_at', '<=', $until)
                ->get();

            foreach ($events as $event) {
                // The day reminder is no use an hour before: the hour reminder says it then.
                if ($kind === self::DAY && $event->event_starts_at->lte(now()->addHour())) {
                    continue;
                }

                $sent += $this->send($event, $kind);
            }
        }

        return $sent;
    }

    /**
     * Tell every student with a place, once each.
     */
    public function send(Event $event, string $kind): int
    {
        $students = User::query()
            ->where('status', 'active')
            ->whereIn('id', EventApplication::query()
                ->where('event_id', $event->id)
                ->where('status', EventApplication::ACCEPTED)
                ->select('student_id'))
            ->get();

        $sent = 0;

        foreach ($students as $student) {
            try {
                DB::table('event_reminders')->insert([
                    'event_id' => $event->id, 'student_id' => $student->id, 'kind' => $kind, 'sent_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $student->notify(new EventReminderNotification($event->id, $event->title, $kind, $event->event_starts_at->toIso8601String(), $event->location));
            $sent++;
        }

        return $sent;
    }
}
