<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5 UX plan U3 (one main action per event card) and U8 (Duplicate for a weekly lab).
 */
class DuplicateEventTest extends TopicTestCase
{
    private Topic $course;

    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = $this->topic('Databases', $this->topic('University'));
        Semester::create([
            'name' => '2026/27 autumn',
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);

        $this->organiser = $this->makeUser(UserRole::Teacher, 'Ivan Kovács');
        $this->assign($this->organiser, $this->role('Organiser', [
            Capability::View, Capability::EventsView, Capability::EventsCreate, Capability::EventsManage,
            Capability::ApplicationsManage, Capability::PointsCredit, Capability::QrCodesManage,
        ]), $this->course);
    }

    private function lab(): Event
    {
        $starts = now()->subDays(2)->setTime(14, 0);

        return Event::factory()->create([
            'title' => 'Indexing Lab',
            'description' => 'B-trees and hash indexes.',
            'location' => 'Computer Lab 1',
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'status' => Event::STATUS_COMPLETED,
            'capacity' => 12,
            'points_value' => 20,
            'qr_enabled' => true,
            'event_starts_at' => $starts,
            'event_ends_at' => $starts->copy()->addMinutes(90),
            'application_deadline' => $starts->copy()->subHour(),
            'completion_deadline' => $starts->copy()->addDays(14),
        ]);
    }

    public function test_duplicate_fills_a_new_event_a_week_later(): void
    {
        $lab = $this->lab();
        $next = $lab->event_starts_at->copy()->addWeek();

        $this->actingAs($this->organiser)->get("/events/create?from={$lab->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Events/Create')
                ->where('template.from_title', 'Indexing Lab')
                ->where('template.title', 'Indexing Lab')
                ->where('template.location', 'Computer Lab 1')
                ->where('template.capacity', 12)
                ->where('template.points_value', 20)
                ->where('template.qr_enabled', true)
                ->where('template.owning_topic_id', $this->course->id)
                ->where('template.event_starts_at', $next->format('Y-m-d\TH:i'))
                ->where('template.event_ends_at', $next->copy()->addMinutes(90)->format('Y-m-d\TH:i')));
    }

    public function test_only_staff_of_the_event_can_duplicate_it(): void
    {
        $lab = $this->lab();
        $outsider = $this->makeUser(UserRole::Teacher, 'Sara Outsider');
        $this->assign($outsider, $this->role('Other organiser', [Capability::View, Capability::EventsView, Capability::EventsCreate]), $this->topic('Athletics'));

        $this->actingAs($outsider)->get("/events/create?from={$lab->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('template', null));
    }

    public function test_organised_cards_say_where_the_event_stands_and_who_may_copy_it(): void
    {
        $lab = $this->lab();
        $running = Event::factory()->create([
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'status' => Event::STATUS_PUBLISHED,
            'event_starts_at' => now()->subMinutes(10),
            'event_ends_at' => now()->addHour(),
            'application_deadline' => now()->subHour(),
            'completion_deadline' => now()->addDays(14),
        ]);

        $this->actingAs($this->organiser)->get('/my-events?filter=upcoming')->assertInertia(fn (Assert $page) => $page
            ->where('events.0.id', $running->id)
            ->where('events.0.running', true)
            ->where('events.0.ended', false)
            ->where('events.0.can_duplicate', true));

        $this->actingAs($this->organiser)->get('/my-events?filter=past')->assertInertia(fn (Assert $page) => $page
            ->where('events.0.id', $lab->id)
            ->where('events.0.ended', true));
    }
}
