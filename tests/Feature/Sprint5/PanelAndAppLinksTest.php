<?php

namespace Tests\Feature\Sprint5;

use App\Filament\Pages\EventModeration;
use App\Models\Event;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Livewire\Livewire;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #169 (N1 and the Filament split of 9 November): the admin panel is for the whole system and
 * the app for everything in the tree, so each links to the other. The panel's "In the app" group opens
 * the app's pages; "Admin panel" in the app's menu and the system admin's banner open the panel.
 */
class PanelAndAppLinksTest extends EventTestCase
{
    public function test_the_admin_panel_groups_its_links_to_the_app(): void
    {
        $inTheApp = collect(Filament::getPanel('admin')->getNavigationItems())
            ->filter(fn (NavigationItem $item) => $item->getGroup() === __('admin.navigation.in_the_app'))
            ->sortBy(fn (NavigationItem $item) => $item->getSort())
            ->map(fn (NavigationItem $item) => $item->getUrl())
            ->values()
            ->all();

        $this->assertSame(['/topics', '/topics/roles', '/events', '/leaderboards?show=all', '/categories'], $inTheApp);
    }

    public function test_the_admin_panel_shows_the_group(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee(__('admin.navigation.in_the_app'))
            ->assertSee(__('admin.navigation.events'))
            ->assertSee(__('admin.navigation.categories'));
    }

    public function test_event_moderation_opens_an_event_in_the_app(): void
    {
        $removed = $this->makeEvent(['status' => Event::STATUS_REMOVED, 'removed_at' => now()]);

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->assertTableActionVisible('openInApp', $this->event)
            ->assertTableActionHasUrl('openInApp', route('events.show', $this->event), $this->event)
            // A removed event is gone in the app too (Task #58).
            ->assertTableActionHidden('openInApp', $removed);

        $this->actingAs($this->admin)->get(route('events.show', $this->event))->assertOk();
    }
}
