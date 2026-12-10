<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Feature;
use App\Filament\Pages\OptionalFeatures;
use App\Models\Event;
use App\Models\Leaderboard;
use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #179 and Sprint 5, U14 (#148): the features that wait for the professor are switched off until
 * the system admin turns them on; leaderboards turn the gap into an event to apply to, show movement
 * since last week once P2 is on, and "Where am I?" answers at once with a card per area.
 */
class LeaderboardGapTest extends EventTestCase
{
    private Leaderboard $board;

    private User $anna;

    private User $bela;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Leaderboard::create([
            'topic_id' => $this->course->id, 'name' => 'Databases board',
            'visibility' => Leaderboard::AREA, 'created_by_id' => $this->admin->id,
        ])->fresh();

        $this->anna = $this->student('Anna', 'ANNA01');
        $this->bela = $this->student('Béla', 'BELA01');
        foreach ([$this->anna, $this->bela] as $student) {
            $this->assign($student, $this->studentRole(), $this->course);
        }
    }

    private function credit(User $student, int $points, ?string $when = null): void
    {
        $event = $this->makeEvent(['points_value' => $points]);
        $row = PointTransaction::create([
            'student_id' => $student->id, 'event_id' => $event->id, 'semester_id' => $event->semester_id,
            'credited_by_id' => $this->admin->id, 'points' => $points, 'type' => PointTransaction::CREDIT,
            'source' => 'import', 'category' => 'academic',
        ]);

        if ($when !== null) {
            $row->forceFill(['created_at' => $when])->saveQuietly();
        }
    }

    /**
     * @return array<string, mixed> the page's props
     */
    private function board(User $as): array
    {
        $data = null;
        $this->actingAs($as)->get("/leaderboards?board={$this->board->id}")->assertOk()
            ->assertInertia(function (Assert $page) use (&$data) {
                $data = $page->toArray()['props'];
            });

        return $data;
    }

    public function test_every_optional_feature_starts_off_and_the_system_admin_turns_it_on(): void
    {
        foreach (Feature::cases() as $feature) {
            $this->assertFalse(Setting::isOn($feature));
        }

        Livewire::actingAs($this->admin)->test(OptionalFeatures::class)
            ->assertSee('Movement on leaderboards')
            ->assertSee("Waits for the professor's answer to P2.")
            ->call('toggle', 'movement');

        $this->assertTrue(Setting::isOn(Feature::Movement));
        $this->assertFalse(Setting::isOn(Feature::Recap));

        Livewire::actingAs($this->admin)->test(OptionalFeatures::class)->call('toggle', 'movement');
        $this->assertFalse(Setting::isOn(Feature::Movement));
    }

    public function test_the_gap_to_the_next_place_comes_with_an_event_that_closes_it(): void
    {
        $this->credit($this->anna, 30);
        $this->credit($this->bela, 10);
        $workshop = $this->makeEvent([
            'title' => 'SQL Joins Workshop', 'points_value' => 25,
            'event_starts_at' => now()->addDays(3), 'event_ends_at' => now()->addDays(3)->addHours(2),
            'application_deadline' => now()->addDays(2), 'completion_deadline' => now()->addDays(10),
        ]);

        $props = $this->board($this->bela);

        $this->assertSame(20, $props['selected']['standings']['you']['to_next']);
        $this->assertSame($workshop->id, $props['selected']['suggestion']['id']);
        $this->assertTrue($props['selected']['suggestion']['closes_gap']);

        // The leader has no gap, so no suggestion.
        $this->assertNull($this->board($this->anna)['selected']['suggestion']);
    }

    public function test_movement_shows_only_once_the_professor_said_yes(): void
    {
        // Last week Anna led; this week Béla passed her.
        $this->credit($this->anna, 30, now()->subDays(10)->toDateTimeString());
        $this->credit($this->bela, 10, now()->subDays(10)->toDateTimeString());
        $this->credit($this->bela, 40);

        $rows = $this->board($this->bela)['selected']['standings']['top'];
        $this->assertArrayNotHasKey('movement', $rows[0]);

        Setting::turn(Feature::Movement, true);

        $rows = collect($this->board($this->bela)['selected']['standings']['top'])->keyBy('rank');
        $this->assertSame(1, $rows[1]['movement']);
        $this->assertSame(-1, $rows[2]['movement']);
    }

    public function test_where_am_i_answers_at_once_with_a_card_for_each_own_area(): void
    {
        $this->credit($this->anna, 30);

        $this->actingAs($this->anna)->get('/leaderboards')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rankings.cards.0.area.title', 'Databases')
                ->where('rankings.cards.0.you.rank', 1));
    }

    public function test_nothing_to_apply_to_means_no_suggestion(): void
    {
        $this->credit($this->anna, 30);
        $this->credit($this->bela, 10);
        Event::query()->update(['application_deadline' => now()->subDay()]);

        $this->assertNull($this->board($this->bela)['selected']['suggestion']);
    }
}
