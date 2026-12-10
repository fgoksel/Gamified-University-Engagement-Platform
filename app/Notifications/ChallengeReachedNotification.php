<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * "Databases reached its challenge: everyone wins the Team Players badge" (Sprint 5, U27). In the
 * app only: a whole area is told at once.
 */
class ChallengeReachedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $challengeId,
        public readonly string $title,
        public readonly string $badge,
        public readonly string $area,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['challenge_id' => $this->challengeId, 'title' => $this->title, 'badge' => $this->badge, 'area' => $this->area];
    }
}
