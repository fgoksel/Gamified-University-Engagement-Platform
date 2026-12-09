<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U17 (#151): a personal calendar feed. Profile gives a secret link that a phone or Outlook
 * subscribes to once; it holds the events the person has a place at (and the events they organise),
 * and stops working when a new link is made or the feed is turned off.
 */
class CalendarFeedTest extends EventTestCase
{
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->anna = $this->student('Anna Kovács', 'ANNA01');
        $this->assign($this->anna, $this->studentRole(), $this->course);
    }

    private function feedLink(User $user): string
    {
        $this->actingAs($user)->post('/profile/calendar-feed')->assertSessionHas('success');

        return route('calendar.feed', ['token' => $user->fresh()->calendar_token]);
    }

    public function test_the_feed_holds_the_events_with_a_place_and_nothing_else(): void
    {
        $this->event->update(['title' => 'SQL Joins Workshop', 'location' => 'Room 2.14']);
        $this->accepted($this->anna);
        $waiting = $this->makeEvent(['title' => 'Waiting Lab']);
        $this->accepted($this->anna, $waiting, EventApplication::PENDING);
        $cancelled = $this->makeEvent(['title' => 'Cancelled Talk', 'status' => Event::STATUS_CANCELLED]);
        $this->accepted($this->anna, $cancelled);

        $link = $this->feedLink($this->anna);
        auth()->logout();

        $response = $this->get($link)->assertOk();
        $body = $response->getContent();

        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('X-WR-CALNAME:', $body);
        $this->assertStringContainsString('SUMMARY:SQL Joins Workshop', $body);
        $this->assertStringContainsString('LOCATION:Room 2.14', $body);
        $this->assertStringNotContainsString('Waiting Lab', $body);
        $this->assertStringNotContainsString('Cancelled Talk', $body);
    }

    public function test_an_organiser_also_finds_the_events_they_organise(): void
    {
        $olga = $this->staff([Capability::EventsCreate], name: 'Olga Organiser');
        $this->event->update(['title' => 'Olga Lab', 'created_by_id' => $olga->id]);

        $this->get($this->feedLink($olga))->assertOk()->assertSee('SUMMARY:Olga Lab', false);
    }

    public function test_a_new_link_or_turning_it_off_stops_the_old_link(): void
    {
        $first = $this->feedLink($this->anna);
        $second = $this->feedLink($this->anna);

        $this->get($first)->assertNotFound();
        $this->get($second)->assertOk();

        $this->actingAs($this->anna)->delete('/profile/calendar-feed')->assertSessionHas('success');
        $this->get($second)->assertNotFound();
        $this->assertNull($this->anna->fresh()->calendar_token);
    }

    public function test_profile_shows_the_link_while_the_feed_is_on_and_never_leaks_the_token(): void
    {
        $this->actingAs($this->anna)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('calendarFeed', null));

        $link = $this->feedLink($this->anna);

        $this->actingAs($this->anna)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('calendarFeed', $link));
        $this->assertArrayNotHasKey('calendar_token', $this->anna->fresh()->toArray());
    }

    public function test_a_deactivated_account_has_no_feed(): void
    {
        $link = $this->feedLink($this->anna);
        $this->anna->forceFill(['status' => 'inactive'])->save();
        // A calendar app has no session.
        auth()->logout();

        $this->get($link)->assertNotFound();
    }
}
