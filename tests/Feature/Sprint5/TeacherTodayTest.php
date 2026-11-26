<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\EventCheckinSession;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use App\Services\PointLedger;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5 UX plan U2: a teacher's Home is Today, the day's work of "Organized by me".
 */
class TeacherTodayTest extends TopicTestCase
{
    private Topic $course;

    private Semester $semester;

    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = $this->topic('Databases', $this->topic('University'));
        $this->semester = Semester::create([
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes = []): Event
    {
        return Event::factory()->create([
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'semester_id' => $this->semester->id,
            'status' => Event::STATUS_PUBLISHED,
            'application_type' => 'fcfs',
            'capacity' => 10,
            'points_value' => 20,
            'qr_enabled' => true,
            'published_at' => now()->subDays(2),
            'event_starts_at' => now()->addDays(5),
            'event_ends_at' => now()->addDays(5)->addHours(2),
            'application_deadline' => now()->addDays(4),
            'completion_deadline' => now()->addDays(19),
            ...$attributes,
        ]);
    }

    private function student(string $name): User
    {
        $student = $this->makeUser(UserRole::Student, $name);
        $student->forceFill(['neptun_code' => strtoupper(substr($name, 0, 4)).'01'])->save();

        return $student;
    }

    private function application(Event $event, User $student, string $status): void
    {
        EventApplication::create(['event_id' => $event->id, 'student_id' => $student->id, 'status' => $status, 'applied_at' => now()]);
    }

    private function credit(Event $event, User $student): void
    {
        PointTransaction::create([
            'student_id' => $student->id,
            'event_id' => $event->id,
            'semester_id' => $this->semester->id,
            'credited_by_id' => $this->organiser->id,
            'points' => $event->points_value,
            'type' => PointTransaction::CREDIT,
            'source' => PointLedger::PASSPORT,
            'category' => $event->category,
        ]);
    }

    public function test_a_teacher_starts_on_today_with_the_days_events_and_their_turnout(): void
    {
        $running = $this->event(['title' => 'Indexing Lab', 'event_starts_at' => now()->subMinutes(20), 'event_ends_at' => now()->addHour(), 'application_deadline' => now()->subHour()]);
        $anna = $this->student('Anna');
        $bence = $this->student('Bence');
        $this->application($running, $anna, EventApplication::ACCEPTED);
        $this->application($running, $bence, EventApplication::ACCEPTED);
        $this->credit($running, $anna);
        EventCheckinSession::create(['event_id' => $running->id, 'issuer_id' => $this->organiser->id, 'secret' => Str::random(40), 'opened_at' => now()]);

        $this->actingAs($this->organiser)->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Teacher/Today')
            ->where('name', 'Ivan Kovács')
            ->has('today', 1)
            ->where('today.0.id', $running->id)
            ->where('today.0.running', true)
            ->where('today.0.accepted', 2)
            ->where('today.0.checked_in', 1)
            ->where('today.0.checkin_open', true)
            ->where('today.0.can_qr', true)
            ->has('leaderboards'));
    }

    public function test_waiting_applicants_drafts_points_and_the_next_events_are_listed(): void
    {
        $choose = $this->event(['title' => 'Hackathon', 'application_type' => 'teacher_select']);
        $this->application($choose, $this->student('Csilla'), EventApplication::PENDING);
        $this->application($choose, $this->student('Dani'), EventApplication::PENDING);

        $this->event(['title' => 'Draft talk', 'status' => Event::STATUS_DRAFT, 'published_at' => null]);

        $ended = $this->event(['title' => 'Intro lecture', 'event_starts_at' => now()->subDays(2), 'event_ends_at' => now()->subDays(2)->addHour(), 'application_deadline' => now()->subDays(3), 'completion_deadline' => now()->addDays(3)]);
        $eszter = $this->student('Eszter');
        $this->application($ended, $eszter, EventApplication::ACCEPTED);
        $this->application($ended, $this->student('Fanni'), EventApplication::ACCEPTED);
        $this->credit($ended, $eszter);

        $this->actingAs($this->organiser)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('decide.0.id', $choose->id)
            ->where('decide.0.pending', 2)
            ->where('drafts.count', 1)
            ->where('drafts.items.0.title', 'Draft talk')
            ->where('points_due.0.id', $ended->id)
            ->where('points_due.0.credited', 1)
            ->where('points_due.0.accepted', 2)
            ->where('upcoming.0.id', $choose->id)
            ->where('turnout.id', $ended->id)
            ->where('turnout.checked_in', 1));
    }

    public function test_other_areas_events_are_not_on_today(): void
    {
        $other = $this->topic('Athletics');
        $this->event(['owning_topic_id' => $other->id, 'audience_topic_id' => $other->id, 'event_starts_at' => now()->subMinutes(5), 'event_ends_at' => now()->addHour()]);

        $this->actingAs($this->organiser)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('today', [])
            ->where('upcoming', [])
            ->where('turnout', null));
    }
}
