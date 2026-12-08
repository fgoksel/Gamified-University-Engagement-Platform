<?php

namespace App\Notifications;

use App\Services\EventReminders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * "Tomorrow at 14:00: SQL Joins Workshop, Room 2.14" (Sprint 5, U16): a reminder a day or an hour
 * before an event, or the alert that its check-in is open. In the app always; by e-mail as the
 * student chose in Profile.
 */
class EventReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $eventId,
        public readonly string $eventTitle,
        // EventReminders::DAY, HOUR or CHECKIN
        public readonly string $kind,
        public readonly string $startsAt,
        public readonly ?string $location,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $type = $this->kind === EventReminders::CHECKIN ? 'checkin' : 'reminders';

        return $notifiable->wantsMail($type) ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = Carbon::parse($this->startsAt)->timezone(config('app.timezone'))->translatedFormat('D j M, H:i');

        $mail = (new MailMessage)
            ->subject(match ($this->kind) {
                EventReminders::CHECKIN => __('mail.reminder.checkin_subject', ['event' => $this->eventTitle]),
                EventReminders::HOUR => __('mail.reminder.hour_subject', ['event' => $this->eventTitle]),
                default => __('mail.reminder.day_subject', ['event' => $this->eventTitle]),
            })
            ->greeting(__('mail.greeting_comma', ['name' => $notifiable->name]))
            ->line($this->kind === EventReminders::CHECKIN
                ? __('mail.reminder.checkin_line', ['event' => $this->eventTitle])
                : __('mail.reminder.line', ['event' => $this->eventTitle, 'when' => $when]));

        if ($this->location !== null) {
            $mail->line(__('mail.reminder.where', ['location' => $this->location]));
        }

        return $mail
            ->action(__('mail.reminder.open'), url($this->kind === EventReminders::CHECKIN ? '/scan' : "/events/{$this->eventId}"))
            ->line(__('mail.reminder.turn_off'))
            ->salutation(__('mail.salutation'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_id' => $this->eventId,
            'event_title' => $this->eventTitle,
            'kind' => $this->kind,
            'starts_at' => $this->startsAt,
            'location' => $this->location,
        ];
    }
}
