<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Pages\EventModeration;
use App\Filament\Pages\HallScreen;
use App\Filament\Pages\People;
use App\Filament\Widgets\NeedsAttention;
use App\Models\Event;
use App\Models\Leaderboard;
use App\Models\Topic;
use App\Models\TopicTagRequest;
use App\Models\User;
use App\Services\TopicService;
use Database\Seeders\RolePermissionSeeder;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Task #17, design "Accounts, roles and admins" (Dashboard): the "Needs attention" boxes on the admin
 * dashboard show a count, say so when nothing is waiting, and open the page that deals with it. A count
 * must equal the rows of the list it opens.
 */
class NeedsAttentionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create()->assignRole(UserRole::Admin);
        $this->actingAs($this->admin);
    }

    /** One box of the widget, by its label. */
    private function stat(string $label): Stat
    {
        $stats = (new ReflectionMethod(NeedsAttention::class, 'getStats'))->invoke(app(NeedsAttention::class));

        return collect($stats)->sole(fn (Stat $stat) => (string) $stat->getLabel() === $label);
    }

    private function tagRequest(string $status): void
    {
        TopicTagRequest::create([
            'proposed_name' => "Tag $status ".fake()->unique()->word(),
            'category' => 'academic',
            'justification' => 'Because.',
            'status' => $status,
            'requested_by_id' => User::factory()->create()->id,
        ]);
    }

    public function test_the_dashboard_shows_the_widget(): void
    {
        $this->get('/admin')->assertOk()->assertSeeLivewire(NeedsAttention::class);
    }

    public function test_with_nothing_waiting_every_box_says_so(): void
    {
        foreach (['Tag requests waiting', 'Events on hold', 'Invited accounts'] as $label) {
            $stat = $this->stat($label);

            $this->assertSame('0', (string) $stat->getValue(), $label);
            $this->assertSame('Nothing waiting', (string) $stat->getDescription(), $label);
        }

        Livewire::test(NeedsAttention::class)->assertSee('Needs attention')->assertSee('Nothing waiting');
    }

    public function test_tag_requests_count_the_pending_ones_and_match_the_list(): void
    {
        $this->tagRequest('pending');
        $this->tagRequest('pending');
        $this->tagRequest('approved');
        $this->tagRequest('rejected');

        $stat = $this->stat('Tag requests waiting');

        $this->assertSame('2', (string) $stat->getValue());
        $this->assertSame('Waiting for a decision', (string) $stat->getDescription());
        $this->assertSame(route('categories.index'), $stat->getUrl());

        // The page it opens lists the same pending requests.
        $this->get('/categories')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('tagRequests', 2));
    }

    public function test_events_on_hold_match_the_list_and_ignore_other_statuses(): void
    {
        $university = app(TopicService::class)->create($this->admin, null, ['title' => 'University']);
        $make = fn (string $state) => Event::factory()->{$state}()
            ->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);

        $make('onHold');
        $make('onHold');
        $make('draft');
        $make('cancelled');
        Event::factory()->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);

        $stat = $this->stat('Events on hold');

        $this->assertSame('2', (string) $stat->getValue());
        $this->assertSame(EventModeration::getUrl(['tableFilters' => ['status' => ['value' => Event::STATUS_ON_HOLD]]]), $stat->getUrl());

        Livewire::test(EventModeration::class)->filterTable('status', Event::STATUS_ON_HOLD)->assertCountTableRecords(2);
    }

    public function test_invited_accounts_are_counted_and_match_the_people_list(): void
    {
        User::factory()->count(3)->invited()->create();
        User::factory()->count(2)->create();

        $stat = $this->stat('Invited accounts');

        $this->assertSame('3', (string) $stat->getValue());
        $this->assertSame('Invited, not active yet', (string) $stat->getDescription());
        $this->assertSame(People::getUrl(['tableFilters' => ['status' => ['value' => 'invited']]]), $stat->getUrl());

        Livewire::test(People::class)->filterTable('status', 'invited')->assertCountTableRecords(3);
    }

    public function test_each_link_opens_its_list_already_filtered(): void
    {
        User::factory()->invited()->create();
        User::factory()->create();
        $university = app(TopicService::class)->create($this->admin, null, ['title' => 'University']);
        Event::factory()->onHold()->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);
        Event::factory()->draft()->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);

        // The address the box links to, as the page receives it: the filter is already on, with no click.
        foreach ([
            [EventModeration::class, Event::STATUS_ON_HOLD, 1],
            [People::class, 'invited', 1],
        ] as [$page, $status, $count]) {
            Livewire::withQueryParams(['tableFilters' => ['status' => ['value' => $status]]])
                ->test($page)
                ->assertCountTableRecords($count);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function board(Topic $topic, array $data = []): void
    {
        Leaderboard::create([
            'topic_id' => $topic->id,
            'name' => 'Board '.fake()->unique()->word(),
            'visibility' => Leaderboard::PUBLIC,
            'created_by_id' => $this->admin->id,
            ...$data,
        ]);
    }

    public function test_the_hall_box_says_whether_names_reach_guests_and_links_to_the_hall_page(): void
    {
        $topic = app(TopicService::class)->create($this->admin, null, ['title' => 'University']);

        // No board on the hall screen yet. A board that is switched off does not count.
        $this->board($topic, ['visibility' => Leaderboard::AREA, 'hall_show_names' => true]);
        $stat = $this->stat('Hall screen');
        $this->assertSame('No boards', (string) $stat->getValue());
        $this->assertSame(HallScreen::getUrl(), $stat->getUrl());

        $this->board($topic);
        $this->assertSame('Names off', (string) $this->stat('Hall screen')->getValue());

        $this->board($topic, ['hall_show_names' => true]);
        $stat = $this->stat('Hall screen');
        $this->assertSame('Names on for some', (string) $stat->getValue());
        $this->assertSame('1 of 2 boards show names to guests', (string) $stat->getDescription());

        Leaderboard::query()->onHallScreen()->update(['hall_show_names' => true]);
        $this->assertSame('Names on', (string) $this->stat('Hall screen')->getValue());
    }
}
