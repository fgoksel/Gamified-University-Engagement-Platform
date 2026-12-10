<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Feature;
use App\Models\Badge;
use App\Models\BadgeAward;
use App\Models\Leaderboard;
use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\User;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U15 (#149): the hall screen for a TV. Its feed brings the next events open to everyone
 * with a QR code each, the week's new badges by Neptun code once P3 is switched on, and movement
 * since last week once P2 is on. The page draws a podium, a progress bar and a dark projector theme.
 */
class HallTvTest extends EventTestCase
{
    private Leaderboard $board;

    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Leaderboard::create([
            'topic_id' => $this->course->id, 'name' => 'Databases board',
            'visibility' => Leaderboard::PUBLIC, 'created_by_id' => $this->admin->id,
        ])->fresh();

        $this->anna = $this->student('Anna', 'ANNA01');
        PointTransaction::create([
            'student_id' => $this->anna->id, 'event_id' => $this->event->id, 'semester_id' => $this->event->semester_id,
            'credited_by_id' => $this->admin->id, 'points' => 20, 'type' => PointTransaction::CREDIT,
            'source' => 'import', 'category' => 'academic',
        ]);
    }

    public function test_the_feed_brings_the_next_events_open_to_everyone_with_a_qr_code(): void
    {
        $open = $this->makeEvent([
            'title' => 'Open Day', 'audience_topic_id' => $this->university->id, 'location' => 'Main hall',
            'event_starts_at' => now()->addDays(2), 'event_ends_at' => now()->addDays(2)->addHours(2),
            'application_deadline' => now()->addDay(), 'completion_deadline' => now()->addDays(9),
        ]);
        // Announced to one course only: not for the hall.
        $this->makeEvent(['title' => 'Course only', 'event_starts_at' => now()->addDays(3), 'event_ends_at' => now()->addDays(3)->addHour()]);

        $events = $this->getJson('/hall/leaderboards')->assertOk()->json('events');

        $this->assertSame(['Open Day'], array_column($events, 'title'));
        $this->assertSame($open->id, $events[0]['id']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $events[0]['qr']);
    }

    public function test_the_badge_strip_shows_codes_only_once_the_professor_said_yes(): void
    {
        $badge = Badge::create(['event_id' => $this->event->id, 'name' => 'Explorer', 'icon' => 'rocket', 'created_by_id' => $this->admin->id]);
        BadgeAward::create(['badge_id' => $badge->id, 'student_id' => $this->anna->id, 'awarded_at' => now()]);

        $this->assertNull($this->getJson('/hall/leaderboards')->json('leaderboards.0.badge_strip'));

        Setting::turn(Feature::HallBadgeStrip, true);

        $strip = $this->getJson('/hall/leaderboards')->json('leaderboards.0.badge_strip');
        $this->assertSame([['neptun' => 'ANNA01', 'badge' => 'Explorer', 'icon' => 'rocket']], $strip);
        $this->assertStringNotContainsString('Anna', json_encode($strip));
    }

    public function test_movement_reaches_the_hall_once_switched_on(): void
    {
        $this->assertArrayNotHasKey('movement', $this->getJson('/hall/leaderboards')->json('leaderboards.0.rows.0'));

        Setting::turn(Feature::Movement, true);

        $this->assertArrayHasKey('movement', $this->getJson('/hall/leaderboards')->json('leaderboards.0.rows.0'));
    }
}
