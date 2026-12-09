<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\EventModeration;
use App\Filament\Pages\People;
use App\Filament\Pages\Semesters;
use App\Models\Event;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only statistics on the admin Dashboard (Task #17, UC-3.0):
 * organizers, students, the days left in the current semester and the active events (Task #123).
 * Each figure opens the page it counts (Sprint 5, roles PDF step 7): People filtered to what the
 * people do, Semesters and Event moderation.
 */
class SystemOverview extends StatsOverviewWidget
{
    protected function getHeading(): ?string
    {
        return __('admin.overview.heading');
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
        return [
            // People who run events and people who earn points (Task #171), not account types.
            $this->accountsStat(__('admin.overview.organizers'), User::query()->organising(), Heroicon::OutlinedUserGroup, 'organises'),
            $this->accountsStat(__('admin.overview.students'), User::query()->earningPoints(), Heroicon::OutlinedAcademicCap, 'earns_points'),
            $this->semesterStat(),
            $this->eventsStat(),
        ];
    }

    /**
     * Events people can still take part in: published and not over yet, running now or still to
     * start. A draft, an event on hold, a cancelled or removed one and a completed one are not
     * active. Neither is one whose end has passed but that is still waiting to be marked completed
     * (events:complete), or one in an archived area, which is frozen and which students do not
     * see (Task #66).
     */
    private function eventsStat(): Stat
    {
        $now = now();

        $counts = Event::query()
            ->where('status', Event::STATUS_PUBLISHED)
            ->where('event_ends_at', '>=', $now)
            ->whereIn('owning_topic_id', Topic::query()->notArchived()->select('topics.id'))
            ->toBase()
            ->selectRaw('count(*) as total, sum(case when event_starts_at <= ? then 1 else 0 end) as running', [$now])
            ->first();

        $total = (int) $counts->total;
        $running = (int) $counts->running;

        return Stat::make(__('admin.overview.active_events'), (string) $total)
            ->description(__('admin.overview.running_and_upcoming', ['running' => $running, 'upcoming' => $total - $running]))
            ->icon(Heroicon::OutlinedCalendar)
            ->url(EventModeration::getUrl());
    }

    /**
     * How many people do this, with the active / invited split; opens People filtered to them.
     *
     * @param  Builder<User>  $people
     */
    private function accountsStat(string $label, Builder $people, Heroicon $icon, string $does): Stat
    {
        $counts = $people
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Stat::make($label, (string) $counts->sum())
            ->description(__('admin.overview.active_and_invited', ['active' => $counts['active'] ?? 0, 'invited' => $counts['invited'] ?? 0]))
            ->icon($icon)
            ->url(People::getUrl(['tableFilters' => ['does' => ['value' => $does]]]));
    }

    /**
     * Days left until the active semester ends.
     */
    private function semesterStat(): Stat
    {
        $semester = Semester::query()->where('status', 'active')->latest('starts_at')->first();

        if (! $semester) {
            return Stat::make(__('admin.overview.current_semester'), __('admin.overview.none'))
                ->description(__('admin.overview.no_active_semester'))
                ->color('warning')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->url(Semesters::getUrl());
        }

        $daysLeft = max(0, (int) today()->diffInDays($semester->ends_at, false));

        return Stat::make($semester->name, trans_choice('admin.overview.days_left', $daysLeft))
            ->description(__('admin.overview.ends_on', ['date' => $semester->ends_at->format('Y. m. d.')]))
            ->icon(Heroicon::OutlinedCalendarDays)
            ->url(Semesters::getUrl());
    }
}
