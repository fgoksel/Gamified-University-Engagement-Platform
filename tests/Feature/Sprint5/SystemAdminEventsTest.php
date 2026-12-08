<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Topic;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #165 (N1, 9 November: "System admin can do everything. Will not, but can."): the system admin
 * opens the app's event list and the page of every event, without any role in the tree. Applying,
 * scanning and the other pages of teachers and students stay theirs.
 */
class SystemAdminEventsTest extends TopicTestCase
{
    private Topic $informatics;

    private Topic $medicine;

    protected function setUp(): void
    {
        parent::setUp();

        $university = $this->topic('University');
        $this->informatics = $this->topic('Faculty of Informatics', $university);
        $this->medicine = $this->topic('Faculty of Medicine', $university);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(string $title, Topic $area, array $attributes = []): Event
    {
        return Event::factory()->create([
            'title' => $title,
            'owning_topic_id' => $area->id,
            'audience_topic_id' => $area->id,
            'event_starts_at' => now()->addDays(5),
            'event_ends_at' => now()->addDays(5)->addHours(2),
            'application_deadline' => now()->addDays(4),
            'completion_deadline' => now()->addDays(12),
            ...$attributes,
        ]);
    }

    /**
     * @return list<string>
     */
    private function titlesFor(User $user): array
    {
        $titles = [];

        $this->actingAs($user)->get('/events')
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$titles) {
                $page->component('Events/Index');
                $titles = collect($page->toArray()['props']['events']['data'])->pluck('title')->sort()->values()->all();
            });

        return $titles;
    }

    public function test_the_system_admin_sees_the_events_of_every_area_without_a_role(): void
    {
        $this->event('Informatics talk', $this->informatics);
        $this->event('Medicine lab', $this->medicine);
        $this->event('Surprise visit', $this->medicine, ['is_hidden' => true]);
        $this->event('Still a draft', $this->medicine, ['status' => Event::STATUS_DRAFT, 'published_at' => null]);

        // Like the staff of an area, the system admin also sees its surprise events; drafts are never listed.
        $this->assertSame(['Informatics talk', 'Medicine lab', 'Surprise visit'], $this->titlesFor($this->admin));
    }

    public function test_a_teacher_still_sees_only_the_events_of_their_own_areas(): void
    {
        $this->event('Informatics talk', $this->informatics);
        $this->event('Medicine lab', $this->medicine);

        $teacher = $this->makeUser(UserRole::Teacher, 'Teacher One');
        $this->assign($teacher, $this->role('Reader', [Capability::View, Capability::EventsView]), $this->informatics);

        $this->assertSame(['Informatics talk'], $this->titlesFor($teacher));
    }

    public function test_the_system_admin_opens_the_page_of_any_event_even_a_draft(): void
    {
        $draft = $this->event('Plan for spring', $this->medicine, ['status' => Event::STATUS_DRAFT, 'published_at' => null]);

        $this->actingAs($this->admin)
            ->get("/events/{$draft->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Events/Show')
                ->where('event.title', 'Plan for spring')
                ->where('auth.user.role', UserRole::Admin->value));
    }

    public function test_a_removed_event_stays_gone_in_the_app_also_for_the_system_admin(): void
    {
        // The admin works on a removed event from Event moderation in the admin panel (Task #58).
        $removed = $this->event('Taken down', $this->medicine, ['status' => Event::STATUS_REMOVED, 'removed_at' => now()]);

        $this->actingAs($this->admin)->get("/events/{$removed->id}")->assertNotFound();
    }

    public function test_the_system_admin_does_not_apply_and_keeps_out_of_the_pages_of_students_and_teachers(): void
    {
        $event = $this->event('Informatics talk', $this->informatics);

        $this->actingAs($this->admin)->post("/events/{$event->id}/apply")->assertRedirect('/');
        $this->assertDatabaseMissing('event_applications', ['student_id' => $this->admin->id]);

        foreach (['/my-events', '/scan', '/passport', '/events/create'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertRedirect('/');
        }
    }
}
