<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Filament\Pages\EventModeration;
use App\Models\Event;
use App\Models\PointTransaction;
use App\Models\Semester;
use App\Models\User;
use App\Services\PointLedger;
use Livewire\Livewire;
use Tests\Feature\Events\EventTestCase;

/**
 * Task #170 (UC-3.5, N1 "so that something broken can be fixed"): in Event moderation the system admin
 * takes back the points one student got from an event, with a reason, and the event and everybody
 * else's points stay as they are.
 */
class TakeBackPointsTest extends EventTestCase
{
    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organiser = $this->staff([Capability::EventsCreate, Capability::EventsManage, Capability::PointsCredit], null, 'Olga Organiser');
        $this->event->update(['created_by_id' => $this->organiser->id]);
    }

    /** The event's points for a student, written as every credit is. */
    private function credit(User $student, ?int $semester = null): PointTransaction
    {
        return PointTransaction::create([
            'student_id' => $student->id,
            'event_id' => $this->event->id,
            'semester_id' => $semester ?? $this->event->semester_id,
            'credited_by_id' => $this->organiser->id,
            'points' => $this->event->points_value,
            'type' => PointTransaction::CREDIT,
            'source' => PointLedger::QR_LIVE,
            'category' => $this->event->category,
        ]);
    }

    public function test_the_admin_takes_back_the_points_of_one_student_with_a_reason(): void
    {
        $anna = $this->student('Anna Kovács', 'ANNA01');
        $bela = $this->student('Béla Nagy', 'BELA01');
        $wrong = $this->credit($anna);
        $right = $this->credit($bela);

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->assertTableActionVisible('takeBackPoints', $this->event)
            ->callTableAction('takeBackPoints', $this->event, ['credit' => $wrong->id, 'reason' => 'Was not there'])
            ->assertHasNoTableActionErrors()
            ->assertNotified(trans_choice('admin.event_moderation.points_taken_back', $wrong->points, ['name' => 'Anna Kovács']));

        $reversal = PointTransaction::query()->where('reversal_of_id', $wrong->id)->sole();
        $this->assertSame(PointTransaction::REVERSAL, $reversal->type);
        $this->assertSame(-$wrong->points, $reversal->points);
        $this->assertSame('Was not there', $reversal->reversal_reason);
        $this->assertSame($this->admin->id, $reversal->credited_by_id);

        // Béla keeps his points, and the event goes on.
        $this->assertFalse(PointTransaction::query()->where('reversal_of_id', $right->id)->exists());
        $this->assertSame(Event::STATUS_PUBLISHED, $this->event->fresh()->status);
    }

    public function test_a_reason_is_required(): void
    {
        $credit = $this->credit($this->student('Anna Kovács'));

        Livewire::actingAs($this->admin)->test(EventModeration::class)
            ->callTableAction('takeBackPoints', $this->event, ['credit' => $credit->id, 'reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);

        $this->assertFalse(PointTransaction::query()->where('reversal_of_id', $credit->id)->exists());
    }

    public function test_only_credits_that_can_still_be_taken_back_are_offered(): void
    {
        $open = $this->credit($this->student('Anna Kovács'));
        $fixed = $this->credit($this->student('Béla Nagy'));
        app(PointLedger::class)->reverse($fixed, $this->admin, 'Already fixed');

        $closed = Semester::create([
            'name' => 'Last year',
            'starts_at' => now()->subYear()->toDateString(),
            'ends_at' => now()->subMonths(7)->toDateString(),
            'status' => 'archived',
        ]);
        $this->credit($this->student('Cecília Tóth'), $closed->id);

        $this->assertSame([$open->id], app(PointLedger::class)->reversibleCredits($this->event)->pluck('id')->all());
    }

    public function test_the_action_is_offered_only_while_the_event_has_points_left(): void
    {
        $page = Livewire::actingAs($this->admin)->test(EventModeration::class);
        $page->assertTableActionHidden('takeBackPoints', $this->event);

        $credit = $this->credit($this->student('Anna Kovács'));
        $page = Livewire::actingAs($this->admin)->test(EventModeration::class);
        $page->assertTableActionVisible('takeBackPoints', $this->event);

        app(PointLedger::class)->reverse($credit, $this->admin, 'Fixed');
        $page = Livewire::actingAs($this->admin)->test(EventModeration::class);
        $page->assertTableActionHidden('takeBackPoints', $this->event);
    }

    public function test_an_award_taken_back_in_the_meantime_is_not_taken_back_twice(): void
    {
        $credit = $this->credit($this->student('Anna Kovács'));
        $other = $this->credit($this->student('Béla Nagy'));
        $page = Livewire::actingAs($this->admin)->test(EventModeration::class);

        // Someone else took Anna's back while the dialog was open; Béla's keeps the action on offer.
        app(PointLedger::class)->reverse($credit, $this->admin, 'First');

        $page->callTableAction('takeBackPoints', $this->event, ['credit' => $credit->id, 'reason' => 'Second']);

        $this->assertSame(1, PointTransaction::query()->where('reversal_of_id', $credit->id)->count());
        $this->assertFalse(PointTransaction::query()->where('reversal_of_id', $other->id)->exists());
    }
}
