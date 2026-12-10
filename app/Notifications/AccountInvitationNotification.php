<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The setup e-mail of a new person (Task #171): one for everyone, since what a person does comes
 * from their roles, not from an account type. The link works once and for LINK_HOURS.
 */
class AccountInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $activationToken,
        public readonly int $expiresInHours = 24,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('mail.invitation.subject'))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.invitation.invited'));

        if (filled($notifiable->neptun_code ?? null)) {
            $mail->line(__('mail.invitation.neptun_code', ['code' => $notifiable->neptun_code]));
        }

        return $mail
            ->line(__('mail.invitation.set_up'))
            ->action(__('mail.invitation.action'), url('/auth/activate/'.$this->activationToken))
            ->line(trans_choice('mail.invitation.valid', $this->expiresInHours))
            ->line(__('mail.invitation.ignore'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'activation_token' => $this->activationToken,
            'expires_in_hours' => $this->expiresInHours,
        ];
    }
}
