<?php

namespace App\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether the parts that run in the background work (Sprint 5, U29), on the admin Dashboard: the queue
 * (imports, e-mails, notifications), the jobs that failed, the scheduler (events marked completed,
 * reminders) and where e-mails go. Read only; the system admin sees at a glance what to fix.
 */
class SystemHealth extends StatsOverviewWidget
{
    /** Written every minute by the scheduler (routes/console.php). */
    public const HEARTBEAT = 'system.scheduler.heartbeat';

    /** Minutes without a heartbeat before the scheduler counts as stopped. */
    public const LATE_AFTER_MINUTES = 3;

    /** Waiting jobs above this many mean the queue worker is behind or stopped. */
    public const QUEUE_BEHIND = 50;

    protected static ?int $sort = 3;

    protected function getHeading(): ?string
    {
        return __('admin.health.heading');
    }

    protected function getColumns(): int
    {
        return 4;
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        return [$this->queue(), $this->failed(), $this->scheduler(), $this->mail()];
    }

    private function queue(): Stat
    {
        $waiting = $this->count('jobs');

        return Stat::make(__('admin.health.queue'), (string) $waiting)
            ->description($waiting > self::QUEUE_BEHIND ? __('admin.health.queue_behind') : __('admin.health.queue_ok'))
            ->color($waiting > self::QUEUE_BEHIND ? 'warning' : 'success')
            ->icon(Heroicon::OutlinedQueueList);
    }

    private function failed(): Stat
    {
        $failed = $this->count('failed_jobs');

        return Stat::make(__('admin.health.failed'), (string) $failed)
            ->description($failed > 0 ? __('admin.health.failed_some') : __('admin.health.failed_none'))
            ->color($failed > 0 ? 'danger' : 'success')
            ->icon(Heroicon::OutlinedExclamationTriangle);
    }

    private function scheduler(): Stat
    {
        $beat = Cache::get(self::HEARTBEAT);
        $last = is_string($beat) ? Carbon::parse($beat) : null;
        $late = $last === null || $last->lt(now()->subMinutes(self::LATE_AFTER_MINUTES));

        return Stat::make(__('admin.health.scheduler'), $late ? __('admin.health.scheduler_stopped') : __('admin.health.scheduler_running'))
            ->description($last === null ? __('admin.health.scheduler_never') : __('admin.health.scheduler_last', ['when' => $last->diffForHumans()]))
            ->color($late ? 'danger' : 'success')
            ->icon(Heroicon::OutlinedClock);
    }

    private function mail(): Stat
    {
        $mailer = (string) config('mail.default');
        $delivers = ! in_array($mailer, ['log', 'array'], true);
        $host = config("mail.mailers.{$mailer}.host");

        return Stat::make(__('admin.health.mail'), $mailer)
            ->description($delivers
                ? ($host ? __('admin.health.mail_via', ['host' => $host]) : __('admin.health.mail_sent'))
                : __('admin.health.mail_not_sent'))
            ->color($delivers ? 'success' : 'warning')
            ->icon(Heroicon::OutlinedEnvelope);
    }

    /**
     * Rows in a queue table; 0 when the table is not there (another queue driver).
     */
    private function count(string $table): int
    {
        try {
            return Schema::hasTable($table) ? DB::table($table)->count() : 0;
        } catch (Throwable) {
            return 0;
        }
    }
}
