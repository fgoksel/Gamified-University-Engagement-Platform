<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Http\Controllers\EventTemplateController;
use App\Models\EventTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U8 (#142): an organiser saves an event's details as a template and starts the next one
 * from it, picking only the date. A template keeps how long the event and its points last, never the
 * dates, and belongs to its owner alone.
 */
class EventTemplatesTest extends EventTestCase
{
    private User $olga;

    protected function setUp(): void
    {
        parent::setUp();

        $this->olga = $this->staff([Capability::EventsCreate, Capability::EventsManage], name: 'Olga Organiser');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(string $name, array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->olga)->from('/events/create')->post('/event-templates', [
            'template_name' => $name,
            'title' => 'Weekly SQL lab',
            'description' => 'Joins and indexes.',
            'location' => 'Room 2.14',
            'owning_topic_id' => $this->course->id,
            'audience_topic_id' => $this->course->id,
            'capacity' => 24,
            'application_type' => 'fcfs',
            'points_value' => 15,
            'qr_enabled' => true,
            'event_starts_at' => '2026-12-10T14:00',
            'event_ends_at' => '2026-12-10T16:00',
            'completion_deadline' => '2026-12-17T16:00',
            ...$data,
        ]);
    }

    public function test_a_template_keeps_the_details_and_the_lengths_of_time_but_no_dates(): void
    {
        $this->save('SQL lab')->assertSessionHas('success');

        $template = EventTemplate::query()->where('user_id', $this->olga->id)->firstOrFail();
        $this->assertSame('SQL lab', $template->name);
        $this->assertSame('Weekly SQL lab', $template->fields['title']);
        $this->assertSame(120, $template->fields['duration_minutes']);
        $this->assertSame(7, $template->fields['points_days']);
        $this->assertArrayNotHasKey('event_starts_at', $template->fields);
    }

    public function test_saving_under_the_same_name_replaces_the_template(): void
    {
        $this->save('SQL lab');
        $this->save('SQL lab', ['title' => 'Weekly SQL lab, room changed'])->assertSessionHas('success', 'Template "SQL lab" updated.');

        $this->assertSame(1, EventTemplate::count());
        $this->assertSame('Weekly SQL lab, room changed', EventTemplate::first()->fields['title']);
    }

    public function test_new_event_lists_my_templates_and_starts_from_one_without_dates(): void
    {
        $this->save('SQL lab');
        $template = EventTemplate::firstOrFail();

        $this->actingAs($this->olga)->get('/events/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('templates', [['id' => $template->id, 'name' => 'SQL lab']]));

        $this->actingAs($this->olga)->get("/events/create?template={$template->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('template.from_template', 'SQL lab')
                ->where('template.title', 'Weekly SQL lab')
                ->where('template.owning_topic_id', $this->course->id)
                ->where('template.duration_minutes', 120)
                ->where('template.points_days', 7)
                ->missing('template.event_starts_at'));
    }

    public function test_a_template_belongs_to_its_owner_alone(): void
    {
        $this->save('SQL lab');
        $template = EventTemplate::firstOrFail();
        $ivan = $this->staff([Capability::EventsCreate], name: 'Ivan');

        $this->actingAs($ivan)->get("/events/create?template={$template->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('template', null)->where('templates', []));
        $this->actingAs($ivan)->delete("/event-templates/{$template->id}")->assertNotFound();

        $this->actingAs($this->olga)->delete("/event-templates/{$template->id}")->assertSessionHas('success');
        $this->assertSame(0, EventTemplate::count());
    }

    public function test_a_name_is_needed_and_there_are_at_most_twenty(): void
    {
        $this->save('')->assertSessionHasErrors(['template_name' => 'Give the template a name.']);

        for ($i = 1; $i <= EventTemplateController::MAX; $i++) {
            $this->save("Template {$i}");
        }

        $this->save('One more')->assertSessionHas('error');
        $this->assertSame(EventTemplateController::MAX, EventTemplate::count());
    }

    public function test_people_who_cannot_create_events_cannot_save_templates(): void
    {
        $student = $this->student('Anna', 'ANNA01');

        $this->save('Mine', as: $student)->assertRedirect('/');
        $this->assertSame(0, EventTemplate::count());
    }
}
