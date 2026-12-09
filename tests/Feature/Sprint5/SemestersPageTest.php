<?php

namespace Tests\Feature\Sprint5;

use App\Filament\Pages\Semesters;
use App\Models\Event;
use App\Models\Semester;
use App\Services\SemesterCalendar;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Task #177 (UC-3.3; "Accounts, roles and admins": build Semesters): the system admin prepares the
 * next semester, starts it (which closes the one before), corrects it and deletes one nothing belongs
 * to yet. One semester is active at a time.
 */
class SemestersPageTest extends TopicTestCase
{
    public function test_the_first_semester_becomes_active_and_the_next_one_waits_as_upcoming(): void
    {
        Livewire::actingAs($this->admin)->test(Semesters::class)
            ->callAction('create', ['name' => '2026 Fall', 'starts_at' => '2026-09-07', 'ends_at' => '2027-01-31'])
            ->callAction('create', ['name' => '2027 Spring', 'starts_at' => '2027-02-08', 'ends_at' => '2027-06-30']);

        $this->assertSame('active', Semester::where('name', '2026 Fall')->value('status'));
        $this->assertSame('upcoming', Semester::where('name', '2027 Spring')->value('status'));
    }

    public function test_starting_the_next_semester_closes_the_current_one(): void
    {
        $fall = Semester::create(['name' => '2026 Fall', 'starts_at' => '2026-09-07', 'ends_at' => '2027-01-31', 'status' => 'active']);
        $spring = Semester::create(['name' => '2027 Spring', 'starts_at' => '2027-02-08', 'ends_at' => '2027-06-30', 'status' => 'upcoming']);

        Livewire::actingAs($this->admin)->test(Semesters::class)
            ->assertTableActionHidden('start', $fall)
            ->callTableAction('start', $spring);

        $this->assertSame(['archived', 'active'], [$fall->fresh()->status, $spring->fresh()->status]);
        $this->assertSame($spring->id, app(SemesterCalendar::class)->active()->id);
        // A closed semester is part of the record.
        Livewire::actingAs($this->admin)->test(Semesters::class)->assertTableActionHidden('edit', $fall);
    }

    public function test_overlapping_dates_and_a_wrong_order_are_refused(): void
    {
        Semester::create(['name' => '2026 Fall', 'starts_at' => '2026-09-07', 'ends_at' => '2027-01-31', 'status' => 'active']);

        Livewire::actingAs($this->admin)->test(Semesters::class)
            ->callAction('create', ['name' => 'Winter', 'starts_at' => '2027-01-15', 'ends_at' => '2027-03-01'])
            ->assertNotified(__('admin.semesters.nothing_changed'));

        $this->assertFalse(Semester::where('name', 'Winter')->exists());

        Livewire::actingAs($this->admin)->test(Semesters::class)
            ->callAction('create', ['name' => 'Backwards', 'starts_at' => '2027-06-01', 'ends_at' => '2027-02-01'])
            ->assertHasActionErrors(['ends_at']);
    }

    public function test_only_an_upcoming_semester_nothing_belongs_to_can_be_deleted(): void
    {
        $fall = Semester::create(['name' => '2026 Fall', 'starts_at' => '2026-09-07', 'ends_at' => '2027-01-31', 'status' => 'active']);
        $spring = Semester::create(['name' => '2027 Spring', 'starts_at' => '2027-02-08', 'ends_at' => '2027-06-30', 'status' => 'upcoming']);
        $summer = Semester::create(['name' => '2027 Summer', 'starts_at' => '2027-07-01', 'ends_at' => '2027-08-31', 'status' => 'upcoming']);
        Event::factory()->create([
            'semester_id' => $spring->id,
            'owning_topic_id' => $this->topic('University')->id,
        ]);

        Livewire::actingAs($this->admin)->test(Semesters::class)
            ->assertTableActionHidden('delete', $fall)
            ->assertTableActionHidden('delete', $spring)
            ->callTableAction('delete', $summer);

        $this->assertFalse(Semester::whereKey($summer->id)->exists());
        $this->assertTrue(Semester::whereKey($spring->id)->exists());
    }

    public function test_going_back_stops_while_a_semester_is_upcoming(): void
    {
        Semester::create(['name' => '2027 Spring', 'starts_at' => '2027-02-08', 'ends_at' => '2027-06-30', 'status' => 'upcoming']);
        $migration = require database_path('migrations/2026_12_08_110000_add_upcoming_status_to_semesters.php');

        $this->expectException(RuntimeException::class);

        $migration->down();
    }

    public function test_only_the_system_admin_opens_the_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/semesters')->assertOk();
        $this->actingAs($this->makeUser())->get('/admin/semesters')->assertRedirect('/');
    }
}
