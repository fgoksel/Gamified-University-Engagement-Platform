<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Models\Badge;
use App\Models\BadgeAward;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U13 (#147): the badge gallery shows the badges a student won and the ones still to win
 * from the events they can see, with how to win each and how rare it is.
 */
class BadgeGalleryTest extends EventTestCase
{
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->anna = $this->student('Anna', 'ANNA01');
        $this->assign($this->anna, $this->studentRole(), $this->course);
    }

    private function badge(string $name, array $event = []): Badge
    {
        return Badge::create([
            'event_id' => $this->makeEvent([
                'title' => "{$name} event",
                'event_starts_at' => now()->addDays(2), 'event_ends_at' => now()->addDays(2)->addHours(2),
                'application_deadline' => now()->addDay(), 'completion_deadline' => now()->addDays(9),
                ...$event,
            ])->id,
            'name' => $name, 'icon' => 'rocket', 'created_by_id' => $this->admin->id,
        ]);
    }

    public function test_the_gallery_shows_the_won_badges_and_the_ones_still_to_win(): void
    {
        $won = $this->badge('Explorer');
        BadgeAward::create(['badge_id' => $won->id, 'student_id' => $this->anna->id, 'awarded_at' => now()]);
        $this->badge('Night Owl');
        // An event elsewhere, which Anna cannot see, gives her nothing to win.
        $this->badge('Hidden', ['owning_topic_id' => $this->topic('Medicine', $this->university)->id, 'audience_topic_id' => null]);

        $this->actingAs($this->anna)->get('/badges')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Badges/Index')
                ->where('won.0.name', 'Explorer')
                ->where('won.0.rarity', 100)
                ->where('toWin', fn ($cards) => collect($cards)->pluck('name')->all() === ['Night Owl'])
                ->where('toWin.0.event_title', 'Night Owl event'));
    }

    public function test_only_people_who_earn_points_have_a_gallery(): void
    {
        $this->actingAs($this->makeUser(UserRole::Teacher))->get('/badges')->assertRedirect('/');
    }
}
