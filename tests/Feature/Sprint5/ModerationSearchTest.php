<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Filament\Pages\EventModeration;
use App\Models\PointTransaction;
use App\Models\User;
use App\Services\EventPointsHistory;
use App\Services\PointLedger;
use Livewire\Livewire;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #178 ("Accounts, roles and admins", step 7: search all events, fix or reverse points): Event
 * moderation filters by when events start and by whether they gave points, and shows each event's
 * points history: every award and take-back, with who, how and why.
 */
class ModerationSearchTest extends EventTestCase
{
    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organiser = $this->staff([Capability::EventsCreate, Capability::EventsManage, Capability::PointsCredit], null, 'Olga Organiser');
    }

    private function credit(User $student, string $source): PointTransaction
    {
        return PointTransaction::create([
            'student_id' => $student->id,
            'event_id' => $this->event->id,
            'semester_id' => $this->event->semester_id,
            'credited_by_id' => $this->organiser->id,
            'points' => 10,
            'type' => PointTransaction::CREDIT,
            'source' => $source,
            'category' => $this->event->category,
        ]);
    }

    public function test_events_are_found_by_when_they_start_and_whether_they_gave_points(): void
    {
        $this->event->update(['event_starts_at' => now()->subDays(3), 'event_ends_at' => now()->subDays(3)->addHours(2)]);
        $later = $this->makeEvent(['event_starts_at' => now()->addDays(20), 'event_ends_at' => now()->addDays(20)->addHours(2)]);
        $this->credit($this->student('Anna', 'ANNA01'), PointLedger::QR_LIVE);

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->filterTable('starts', ['from' => now()->addDays(10)->toDateString(), 'until' => null])
            ->assertCanSeeTableRecords([$later])
            ->assertCanNotSeeTableRecords([$this->event])
            ->resetTableFilters()
            ->filterTable('gave_points', true)
            ->assertCanSeeTableRecords([$this->event])
            ->assertCanNotSeeTableRecords([$later]);
    }

    public function test_the_points_history_lists_every_award_and_take_back_with_how_and_why(): void
    {
        $anna = $this->student('Anna Kovács', 'ANNA01');
        $bela = $this->student('Béla Nagy', 'BELA01');
        $this->credit($anna, PointLedger::PASSPORT);
        $wrong = $this->credit($bela, PointLedger::IMPORT);
        app(PointLedger::class)->reverse($wrong, $this->admin, 'Was not there');

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->assertTableActionVisible('pointsHistory', $this->event)
            ->mountTableAction('pointsHistory', $this->event);

        $rows = app(EventPointsHistory::class)->rows($this->event);

        $this->assertSame(
            [['Anna Kovács (ANNA01)', '+10', 'Passport scanned', null], ['Béla Nagy (BELA01)', '+10', 'From an imported list', null], ['Béla Nagy (BELA01)', '-10', 'Taken back', 'Was not there']],
            array_map(fn (array $row) => [$row['who'], $row['points'], $row['how'], $row['note']], $rows),
        );

        $html = view('filament.pages.points-history', ['rows' => $rows])->render();
        $this->assertStringContainsString('Was not there', $html);
        $this->assertStringContainsString('Olga Organiser', $html);
    }

    public function test_an_event_without_points_has_no_history_to_open(): void
    {
        $quiet = $this->makeEvent();

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->assertTableActionHidden('pointsHistory', $quiet);
    }
}
