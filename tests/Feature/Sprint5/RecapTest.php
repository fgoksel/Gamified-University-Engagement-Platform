<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Feature;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U24 and U25 (#158, #159, P4): the semester recap and the activity summary to print, with
 * a line per event the student writes. Both stay away until the professor says yes and the system
 * admin turns P4 on.
 */
class RecapTest extends EventTestCase
{
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        Semester::query()->update(['status' => 'archived']);
        $semester = Semester::create(['name' => '2026 Fall', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addMonths(2), 'status' => 'active']);
        $this->event->update(['semester_id' => $semester->id, 'title' => 'SQL Joins Workshop']);

        $this->anna = $this->student('Anna', 'ANNA01');
        PointTransaction::create([
            'student_id' => $this->anna->id, 'event_id' => $this->event->id, 'semester_id' => $semester->id,
            'credited_by_id' => $this->admin->id, 'points' => 30, 'type' => PointTransaction::CREDIT,
            'source' => 'import', 'category' => 'academic',
        ]);
    }

    public function test_both_pages_wait_for_the_professor(): void
    {
        $this->actingAs($this->anna)->get('/recap')->assertNotFound();
        $this->actingAs($this->anna)->get('/activity-summary')->assertNotFound();
    }

    public function test_the_recap_tells_the_semester_in_numbers(): void
    {
        Setting::turn(Feature::Recap, true);

        $this->actingAs($this->anna)->get('/recap')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Recap/Show')
                ->where('semester.name', '2026 Fall')
                ->where('events', 1)
                ->where('points', 30)
                ->where('byCategory.0.name', 'Academic'));
    }

    public function test_the_summary_lists_verified_events_with_the_students_own_line(): void
    {
        Setting::turn(Feature::Recap, true);

        $this->actingAs($this->anna)->put("/activity-summary/{$this->event->id}/reflection", ['text' => 'I learned to write joins.'])
            ->assertSessionHas('success');

        $this->actingAs($this->anna)->get('/activity-summary')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Recap/Summary')
                ->where('rows.0.title', 'SQL Joins Workshop')
                ->where('rows.0.points', 30)
                ->where('rows.0.reflection', 'I learned to write joins.')
                ->where('total', 30));

        // A line only for an event the student was credited for.
        $other = $this->makeEvent();
        $this->actingAs($this->anna)->put("/activity-summary/{$other->id}/reflection", ['text' => 'x'])->assertNotFound();
    }
}
