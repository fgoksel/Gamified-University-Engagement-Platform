<?php

namespace App\Console\Commands;

use App\Services\EventReminders;
use Illuminate\Console\Command;

/**
 * Sprint 5 (U16): send the reminders that are due, a day and an hour before events. Run by the
 * scheduler every five minutes; each reminder goes once per student.
 */
class SendEventReminders extends Command
{
    protected $signature = 'events:remind';

    protected $description = 'Send event reminders a day and an hour before';

    public function handle(EventReminders $reminders): int
    {
        $this->info($reminders->sendDue().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
