<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5 UX plan U5: the "Has places" chip and the card's date block on All events.
 */
class EventListTest extends TopicTestCase
{
    private Topic $course;

    private User $student;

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
        $this->student = $this->makeUser(UserRole::Student, 'Anna Nagy');
        $this->student->forceFill(['neptun_code' => 'ANNA01'])->save();
        $this->assign($this->student, $this->role('Student', [Capability::View, Capability::EventsView, Capability::EventsApply, Capability::EarnPoints]), $this->course);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes = []): Event
    {
        return Event::factory()->create([
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'status' => Event::STATUS_PUBLISHED,
            'application_type' => 'fcfs',
            'capacity' => 1,
            'published_at' => now()->subDay(),
            'event_starts_at' => now()->addDays(3)->setTime(13, 52),
            'event_ends_at' => now()->addDays(3)->setTime(15, 52),
            'application_deadline' => now()->addDays(2),
            'completion_deadline' => now()->addDays(14),
            ...$attributes,
        ]);
    }

    public function test_has_places_leaves_out_full_events(): void
    {
        $open = $this->event(['title' => 'Open workshop']);
        $full = $this->event(['title' => 'Full workshop']);
        EventApplication::create(['event_id' => $full->id, 'student_id' => $this->makeUser(UserRole::Student)->id, 'status' => EventApplication::ACCEPTED, 'applied_at' => now()]);

        $this->actingAs($this->student)->get('/events')->assertInertia(fn (Assert $page) => $page
            ->where('filters.places', false)
            ->has('events.data', 2));

        $this->actingAs($this->student)->get('/events?places=1')->assertInertia(fn (Assert $page) => $page
            ->where('filters.places', true)
            ->has('events.data', 1)
            ->where('events.data.0.id', $open->id));
    }

    public function test_a_card_has_its_date_block_and_time_range(): void
    {
        $event = $this->event();

        $this->actingAs($this->student)->get('/events')->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.id', $event->id)
            ->where('events.data.0.date.day', $event->event_starts_at->format('j'))
            ->where('events.data.0.time', '13:52–15:52'));
    }
}
