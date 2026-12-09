<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "You've been added to Databases as Student" (Task #176, accounts and roles of 11 November): someone
 * who already has an account was given a role on an area, by "Give a role", "Invite a person" or
 * "Import a file". A new person gets the setup e-mail instead, never this as well.
 *
 * One person at a time also gets an e-mail; a whole file is in-app only, so an import of a few
 * hundred people sends no burst of e-mails (as the points import, Task #85). Queued, and written in
 * the person's own language (User::preferredLocale).
 */
class AddedToAreaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $topicId,
        public readonly string $topicTitle,
        public readonly string $roleName,
        // Who gave the role; null when nobody should be named.
        public readonly ?string $actorName,
        public readonly bool $withMail = true,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->withMail && $notifiable->wantsMail('added') ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.added_to_area.subject', ['area' => $this->topicTitle]))
            ->greeting(__('mail.greeting_comma', ['name' => $notifiable->name]))
            ->line($this->actorName !== null
                ? __('mail.added_to_area.given_by', ['actor' => $this->actorName, 'role' => $this->roleName, 'area' => $this->topicTitle])
                : __('mail.added_to_area.given', ['role' => $this->roleName, 'area' => $this->topicTitle]))
            ->line(__('mail.added_to_area.what_next'))
            ->action(__('mail.added_to_area.open'), url('/'))
            ->salutation(__('mail.salutation'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'topic_id' => $this->topicId,
            'topic_title' => $this->topicTitle,
            'role' => $this->roleName,
        ];
    }
}
