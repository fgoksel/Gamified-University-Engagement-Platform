<?php

namespace Tests\Feature\Sprint5;

use App\Models\Topic;
use App\Services\TopicService;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #167 (N3, 9 November: "Everything should be started from a root called university"): the tree
 * has one top area. The system admin adds it while the tree is empty; every other area goes inside it,
 * and no area is moved up next to it.
 */
class OneTopAreaTest extends TopicTestCase
{
    private function explorerOffersANewTopArea(): bool
    {
        $offered = null;

        $this->actingAs($this->admin)->get('/topics?start=1')
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$offered) {
                $page->component('Topics/Explorer');
                $offered = $page->toArray()['props']['canAddTopArea'];
            });

        return $offered;
    }

    public function test_the_system_admin_adds_the_top_area_while_the_tree_is_empty(): void
    {
        $this->assertTrue($this->explorerOffersANewTopArea());

        $response = $this->actingAs($this->admin)
            ->post('/topics', ['title' => 'University of Pécs', 'code' => 'PTE', 'description' => 'Where the tree starts']);

        $university = Topic::query()->whereNull('parent_id')->sole();
        $response->assertRedirect(route('topics.show', $university));
        $this->assertSame(['University of Pécs', 'PTE'], [$university->title, $university->code]);
        $this->assertFalse($this->explorerOffersANewTopArea());
    }

    public function test_a_second_top_area_is_refused_and_named_where_to_add_it_instead(): void
    {
        $this->topic('University of Pécs');

        $this->actingAs($this->admin)
            ->from('/topics')
            ->post('/topics', ['title' => 'Medical School'])
            ->assertRedirect('/topics')
            ->assertSessionHasErrors(['title' => __('areas.service.one_top_area', ['title' => 'University of Pécs'])]);

        $this->assertDatabaseMissing('topics', ['title' => 'Medical School']);
    }

    public function test_an_archived_top_area_still_counts_because_it_can_come_back(): void
    {
        $university = $this->topic('University of Pécs');
        app(TopicService::class)->archive($this->admin, $university);

        $this->actingAs($this->admin)
            ->post('/topics', ['title' => 'A fresh start'])
            ->assertSessionHasErrors('title');

        $this->assertDatabaseMissing('topics', ['title' => 'A fresh start']);
    }

    public function test_the_form_still_shows_every_field_mistake_first(): void
    {
        $this->topic('University of Pécs');

        $this->actingAs($this->admin)
            ->post('/topics', ['title' => '', 'code' => str_repeat('x', 60)])
            ->assertSessionHasErrors(['title', 'code']);
    }

    public function test_an_area_is_not_moved_up_next_to_the_top_area(): void
    {
        $university = $this->topic('University of Pécs');
        $faculty = $this->topic('Faculty of Informatics', $university);
        $course = $this->topic('Databases', $faculty);

        $preview = $this->actingAs($this->admin)
            ->postJson("/topics/{$course->id}/move/preview", ['destination_id' => null])
            ->assertOk()
            ->json();
        $this->assertSame([__('areas.service.one_top_area_move', ['title' => 'University of Pécs'])], $preview['blocked']);

        $this->actingAs($this->admin)
            ->from("/topics/{$course->id}")
            ->post("/topics/{$course->id}/move", ['destination_id' => null])
            ->assertSessionHasErrors('destination');

        $this->assertSame($faculty->id, $course->fresh()->parent_id);
    }

    public function test_a_second_root_of_an_older_database_can_be_moved_inside_the_first(): void
    {
        // Seeders and databases from before Task #167 may still have several roots.
        $university = $this->topic('University of Pécs');
        $old = $this->topic('Hungary');

        $this->actingAs($this->admin)
            ->post("/topics/{$old->id}/move", ['destination_id' => $university->id])
            ->assertRedirect();

        $this->assertSame($university->id, $old->fresh()->parent_id);
        $this->assertSame(1, $old->fresh()->depth);
        $this->assertSame(['University of Pécs'], Topic::query()->whereNull('parent_id')->pluck('title')->all());
    }
}
