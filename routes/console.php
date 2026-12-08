<?php

use App\Filament\Widgets\SystemHealth;
use App\Mail\TestMail;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:test {email}', function (string $email) {
    if (Validator::make(['email' => $email], ['email' => 'email'])->fails()) {
        $this->error("Not a valid email address: {$email}");

        return 1;
    }

    $mailer = config('mail.default');
    $host = config("mail.mailers.{$mailer}.host");

    try {
        // Sent straight away (not queued) so connection problems show up here.
        Mail::to($email)->send(new TestMail);
    } catch (Throwable $e) {
        $this->error("The email could not be sent ({$mailer}".($host ? " via {$host}" : '').'): '.$e->getMessage());

        return 1;
    }

    $this->info("Test email sent to {$email} ({$mailer}".($host ? " via {$host}" : '').').');

    return 0;
})->purpose('Send a test email to check the mail settings');

// Sprint 5 (U29): the scheduler says it is running, for the health card on the admin Dashboard.
Schedule::call(fn () => Cache::forever(SystemHealth::HEARTBEAT, now()->toIso8601String()))
    ->everyMinute()
    ->name('scheduler-heartbeat')
    ->withoutOverlapping();

// Sprint 5 (U27): course challenges that are reached are marked, and their students told.
Schedule::command('challenges:check')->hourly()->withoutOverlapping();

// Sprint 5 (U16): reminders a day and an hour before events, each sent once.
Schedule::command('events:remind')->everyFiveMinutes()->withoutOverlapping();

// Task #101: an event becomes Completed when it ends. Run by the scheduler container
// (docker-compose.yml) or, on a server, by cron calling `php artisan schedule:run` every minute.
Schedule::command('events:complete')->everyMinute()->withoutOverlapping();

// Task #62 (GDPR): a failed job keeps the text of its error, and a mail error can name the person
// the mail was for. A record is deleted three days after it failed; until then it can be retried.
Schedule::command('queue:prune-failed --hours=72')->daily();
