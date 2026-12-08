<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Badge;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\EventCheckinSession;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\TopicTag;
use App\Models\User;
use App\Services\PointLedger;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5 UX plan U1 (the Now card on a student's Home), U13 (the next badge), U17 (add to
 * calendar) and U23 (first steps).
 */
class HomeNowTest extends TopicTestCase
{
    private Topic $course;

    private Semester $semester;

    private User $student;

    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $university = $this->topic('University');
        $this->course = $this->topic('Databases', $university);

        $this->semester = Semester::create([
            'name' => '2026/27 autumn',
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);

        $this->student = $this->makeUser(UserRole::Student, 'Anna Nagy');
        $this->student->forceFill(['neptun_code' => 'ANNA01'])->save();
        $this->assign($this->student, $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]), $this->course);
        $this->organiser = $this->makeUser(UserRole::Teacher, 'Ivan Organiser');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes = []): Event
    {
        $tag = TopicTag::firstOrCreate(['name' => 'SQL'], ['category' => 'academic', 'is_active' => true]);

        return Event::factory()->create([
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'topic_tag_id' => $tag->id,
            'category' => 'academic',
            'semester_id' => $this->semester->id,
            'application_type' => 'fcfs',
            'capacity' => 10,
            'points_value' => 20,
            'qr_enabled' => true,
            'published_at' => now()->subDay(),
            'event_starts_at' => now()->addDays(5)->startOfMinute(),
            'event_ends_at' => now()->addDays(5)->startOfMinute()->addHours(2),
            'application_deadline' => now()->addDays(4),
            'completion_deadline' => now()->addDays(14),
            ...$attributes,
        ]);
    }

    private function accept(Event $event): void
    {
        EventApplication::create(['event_id' => $event->id, 'student_id' => $this->student->id, 'status' => EventApplication::ACCEPTED, 'applied_at' => now()]);
    }

    private function running(): Event
    {
        return $this->event([
            'event_starts_at' => now()->subMinutes(30),
            'event_ends_at' => now()->addMinutes(90),
            'application_deadline' => now()->subHour(),
        ]);
    }

    private function credit(Event $event): void
    {
        PointTransaction::create([
            'student_id' => $this->student->id,
            'event_id' => $event->id,
            'semester_id' => $this->semester->id,
            'credited_by_id' => $this->organiser->id,
            'points' => $event->points_value,
            'type' => PointTransaction::CREDIT,
            'source' => PointLedger::PASSPORT,
            'category' => $event->category,
        ]);
    }

    private function openCheckin(Event $event): void
    {
        EventCheckinSession::create(['event_id' => $event->id, 'issuer_id' => $this->organiser->id, 'secret' => Str::random(40), 'opened_at' => now()]);
    }

    public function test_check_in_open_at_an_event_with_a_place_asks_to_scan(): void
    {
        $event = $this->running();
        $this->accept($event);
        $this->openCheckin($event);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('now.kind', 'checkin')
            ->where('now.event.id', $event->id)
            ->where('now.event.points', 20));
    }

    public function test_once_credited_the_card_says_checked_in(): void
    {
        $event = $this->running();
        $this->accept($event);
        $this->openCheckin($event);
        $this->credit($event);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('now.kind', 'checked_in')
            ->where('now.event.id', $event->id));
    }

    public function test_a_running_event_without_check_in_shows_happening_now(): void
    {
        $event = $this->running();
        $this->accept($event);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('now.kind', 'running')
            ->where('now.event.id', $event->id));
    }

    public function test_an_event_within_a_day_is_soon(): void
    {
        $event = $this->event(['event_starts_at' => now()->addHours(5), 'event_ends_at' => now()->addHours(7), 'application_deadline' => now()->addHours(4)]);
        $this->accept($event);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('now.kind', 'soon')
            ->where('now.event.id', $event->id));
    }

    public function test_a_closing_deadline_comes_before_suggestions(): void
    {
        $closing = $this->event(['application_deadline' => now()->addHours(10)]);
        $this->event(['application_deadline' => now()->addDays(4), 'category' => 'sports']);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('now.kind', 'deadline')
            ->where('now.event.id', $closing->id));
    }

    public function test_suggestions_put_the_categories_without_points_first(): void
    {
        $this->credit($this->event(['category' => 'academic', 'event_starts_at' => now()->subDays(3), 'event_ends_at' => now()->subDays(3)->addHour(), 'application_deadline' => now()->subDays(4)]));
        $academic = $this->event(['category' => 'academic', 'event_starts_at' => now()->addDays(4)]);
        $sport = $this->event(['category' => 'sports', 'event_starts_at' => now()->addDays(6)]);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('now.kind', 'explore')
            ->where('now.categories', ['sports'])
            ->where('now.events.0.id', $sport->id)
            ->where('now.events.1.id', $academic->id));
    }

    public function test_with_nothing_to_do_the_card_says_so(): void
    {
        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page->where('now.kind', 'empty'));
    }

    public function test_another_areas_event_is_never_suggested(): void
    {
        $other = $this->topic('Athletics');
        $this->event(['owning_topic_id' => $other->id, 'audience_topic_id' => $other->id]);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page->where('now.kind', 'empty'));
    }

    public function test_the_next_badge_is_one_the_student_can_still_earn(): void
    {
        $event = $this->event();
        Badge::create(['event_id' => $event->id, 'name' => 'SQL Night', 'icon' => 'star']);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('next_badge.name', 'SQL Night')
            ->where('next_badge.how', 'apply')
            ->where('next_badge.event_id', $event->id));

        $this->accept($event);

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page->where('next_badge.how', 'attend'));
    }

    public function test_first_steps_follow_what_the_student_did_and_can_be_hidden(): void
    {
        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('first_steps.done', 0)
            ->where('first_steps.total', 4));

        $this->accept($this->event());

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('first_steps.done', 1)
            ->where('first_steps.steps.0', ['key' => 'apply', 'done' => true]));

        $this->actingAs($this->student)->post('/home/first-steps/dismiss')->assertRedirect();

        $this->actingAs($this->student)->get('/')->assertInertia(fn (Assert $page) => $page->where('first_steps', null));
    }

    public function test_an_event_can_be_added_to_a_calendar_by_those_who_see_it(): void
    {
        $event = $this->event(['title' => 'SQL Joins, live', 'location' => 'Room 2.14']);

        $response = $this->actingAs($this->student)->get("/events/{$event->id}/calendar");

        $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $body = $response->getContent();
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $body);
        $this->assertStringContainsString('SUMMARY:SQL Joins\, live', $body);
        $this->assertStringContainsString('LOCATION:Room 2.14', $body);
        $this->assertStringContainsString('DTSTART:'.$event->event_starts_at->copy()->utc()->format('Ymd\THis\Z'), $body);

        $other = $this->topic('Athletics');
        $hidden = $this->event(['owning_topic_id' => $other->id, 'audience_topic_id' => $other->id]);
        $this->actingAs($this->student)->get("/events/{$hidden->id}/calendar")->assertNotFound();
    }
}
