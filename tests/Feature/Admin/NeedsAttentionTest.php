<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Filament\Pages\EventModeration;
use App\Filament\Pages\HallScreen;
use App\Filament\Pages\OrganizerManagement;
use App\Filament\Pages\StudentManagement;
use App\Filament\Pages\TopicTagRequests;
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
            'requested_by_id' => User::factory()->create()->assignRole(UserRole::Teacher)->id,
        ]);
    }

    public function test_the_dashboard_shows_the_widget(): void
    {
        $this->get('/admin')->assertOk()->assertSeeLivewire(NeedsAttention::class);
    }

    public function test_with_nothing_waiting_every_box_says_so(): void
    {
        foreach (['Tag requests waiting', 'Events on hold', 'Invited organizers', 'Invited students'] as $label) {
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
        $this->assertSame(TopicTagRequests::getUrl(['filters' => ['status' => ['value' => 'pending']]]), $stat->getUrl());

        Livewire::test(TopicTagRequests::class)->filterTable('status', 'pending')->assertCountTableRecords(2);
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
        $this->assertSame(EventModeration::getUrl(['filters' => ['status' => ['value' => Event::STATUS_ON_HOLD]]]), $stat->getUrl());

        Livewire::test(EventModeration::class)->filterTable('status', Event::STATUS_ON_HOLD)->assertCountTableRecords(2);
    }

    public function test_invited_accounts_are_counted_per_page_and_match_each_list(): void
    {
        User::factory()->count(2)->invited()->create()->each->assignRole(UserRole::Teacher);
        User::factory()->create()->assignRole(UserRole::Teacher);
        User::factory()->count(3)->invited()->create()->each->assignRole(UserRole::Student);
        User::factory()->create()->assignRole(UserRole::Student);

        $organizers = $this->stat('Invited organizers');
        $students = $this->stat('Invited students');

        $this->assertSame('2', (string) $organizers->getValue());
        $this->assertSame('3', (string) $students->getValue());
        $this->assertSame('Invited, not active yet', (string) $organizers->getDescription());
        $this->assertSame(OrganizerManagement::getUrl(['filters' => ['status' => ['value' => 'invited']]]), $organizers->getUrl());
        $this->assertSame(StudentManagement::getUrl(['filters' => ['status' => ['value' => 'invited']]]), $students->getUrl());

        Livewire::test(OrganizerManagement::class)->filterTable('status', 'invited')->assertCountTableRecords(2);
        Livewire::test(StudentManagement::class)->filterTable('status', 'invited')->assertCountTableRecords(3);
    }

    public function test_each_link_opens_its_list_already_filtered(): void
    {
        $this->tagRequest('pending');
        $this->tagRequest('approved');
        User::factory()->invited()->create()->assignRole(UserRole::Teacher);
        User::factory()->create()->assignRole(UserRole::Teacher);
        User::factory()->invited()->create()->assignRole(UserRole::Student);
        User::factory()->create()->assignRole(UserRole::Student);
        $university = app(TopicService::class)->create($this->admin, null, ['title' => 'University']);
        Event::factory()->onHold()->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);
        Event::factory()->draft()->create(['owning_topic_id' => $university->id, 'audience_topic_id' => $university->id]);

        // The address the box links to, as the page receives it: the filter is already on, with no click.
        foreach ([
            [TopicTagRequests::class, 'pending'],
            [EventModeration::class, Event::STATUS_ON_HOLD],
            [OrganizerManagement::class, 'invited'],
            [StudentManagement::class, 'invited'],
        ] as [$page, $status]) {
            Livewire::withQueryParams(['filters' => ['status' => ['value' => $status]]])
                ->test($page)
                ->assertCountTableRecords(1);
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
