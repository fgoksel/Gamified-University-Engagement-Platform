<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message an organiser e-mails to the accepted students of an event (Sprint 5, U19), for example
 * "Bring your laptop" or "We meet in room 2.14 instead". Queued; the student can reply to the
 * organiser. Also kept on the Notifications page.
 */
class MessageFromOrganiserNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $eventId,
        public readonly string $eventTitle,
        public readonly string $subject,
        public readonly string $message,
        public readonly string $organiserName,
        public readonly ?string $organiserEmail,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->wantsMail('messages') ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('mail.organiser_message.subject', ['event' => $this->eventTitle, 'subject' => $this->subject]))
            ->greeting(__('mail.greeting_comma', ['name' => $notifiable->name]))
            ->line(__('mail.organiser_message.from', ['name' => $this->organiserName, 'event' => $this->eventTitle]));

        foreach (preg_split('/\R{2,}/u', trim($this->message)) ?: [] as $paragraph) {
            $mail->line($paragraph);
        }

        if ($this->organiserEmail !== null) {
            $mail->replyTo($this->organiserEmail, $this->organiserName);
        }

        return $mail
            ->action(__('mail.organiser_message.open_event'), url("/events/{$this->eventId}"))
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
            'subject' => $this->subject,
            'message' => $this->message,
            'from' => $this->organiserName,
        ];
    }
}
