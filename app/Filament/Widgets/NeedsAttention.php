<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Pages\EventModeration;
use App\Filament\Pages\HallScreen;
use App\Filament\Pages\OrganizerManagement;
use App\Filament\Pages\StudentManagement;
use App\Filament\Pages\TopicTagRequests;
use App\Models\Event;
use App\Models\Leaderboard;
use App\Models\TopicTagRequest;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * What is waiting for the system admin, each box opening the page that deals with it (Task #17,
 * design "Accounts, roles and admins", Dashboard). A count uses the rule of the list it opens, so the
 * two always agree.
 */
class NeedsAttention extends StatsOverviewWidget
{
    // Right under the System overview.
    protected static ?int $sort = 2;

    protected function getHeading(): ?string
    {
        return __('admin.needs_attention.heading');
    }

    protected function getColumns(): int
    {
        return 3;
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        return [
            $this->waiting(
                __('admin.needs_attention.tag_requests'),
                TopicTagRequest::where('status', 'pending')->count(),
                __('admin.needs_attention.tag_requests_help'),
                Heroicon::OutlinedInboxArrowDown,
                TopicTagRequests::getUrl(['filters' => ['status' => ['value' => 'pending']]]),
            ),
            $this->waiting(
                __('admin.needs_attention.events_on_hold'),
                Event::where('status', Event::STATUS_ON_HOLD)->count(),
                __('admin.needs_attention.events_on_hold_help'),
                Heroicon::OutlinedPauseCircle,
                EventModeration::getUrl(['filters' => ['status' => ['value' => Event::STATUS_ON_HOLD]]]),
            ),
            // One box per page: the two lists are still separate (the design merges them into People later).
            $this->waiting(
                __('admin.needs_attention.invited_organizers'),
                User::role(UserRole::Teacher)->where('status', 'invited')->count(),
                __('admin.needs_attention.invited_help'),
                Heroicon::OutlinedUserGroup,
                OrganizerManagement::getUrl(['filters' => ['status' => ['value' => 'invited']]]),
            ),
            $this->waiting(
                __('admin.needs_attention.invited_students'),
                User::role(UserRole::Student)->where('status', 'invited')->count(),
                __('admin.needs_attention.invited_help'),
                Heroicon::OutlinedAcademicCap,
                StudentManagement::getUrl(['filters' => ['status' => ['value' => 'invited']]]),
            ),
            $this->hallStat(),
        ];
    }

    /**
     * A count of things waiting. Zero says so, in a calm colour.
     */
    private function waiting(string $label, int $count, string $help, Heroicon $icon, string $url): Stat
    {
        return Stat::make($label, (string) $count)
            ->description($count > 0 ? $help : __('admin.needs_attention.nothing_waiting'))
            ->color($count > 0 ? 'warning' : 'success')
            ->icon($icon)
            ->url($url);
    }

    /**
     * Whether names reach guests on the hall screen (N13, Task #118). The switch is per leaderboard, so
     * this counts it over the leaderboards that are on the hall screen.
     */
    private function hallStat(): Stat
    {
        $boards = Leaderboard::query()
            ->onHallScreen()
            ->toBase()
            ->selectRaw('count(*) as total, sum(case when hall_show_names then 1 else 0 end) as named')
            ->first();

        $total = (int) $boards->total;
        $named = (int) $boards->named;

        $state = match (true) {
            $total === 0 => __('admin.needs_attention.hall_empty'),
            $named === 0 => __('admin.needs_attention.hall_names_off'),
            $named === $total => __('admin.needs_attention.hall_names_on'),
            default => __('admin.needs_attention.hall_names_some'),
        };

        return Stat::make(__('admin.needs_attention.hall_screen'), $state)
            ->description($total === 0
                ? __('admin.needs_attention.hall_empty_help')
                : __('admin.needs_attention.hall_names_count', ['named' => $named, 'total' => $total]))
            ->icon(Heroicon::OutlinedTv)
            ->url(HallScreen::getUrl());
    }
}
