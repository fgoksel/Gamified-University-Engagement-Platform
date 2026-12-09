<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Models\EventApplication;
use App\Models\PointTransaction;
use App\Models\User;
use App\Notifications\MessageFromOrganiserNotification;
use App\Services\PointLedger;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U19 (#153): after an event the organiser sees who checked in, downloads the list for a
 * spreadsheet, and e-mails everyone with a place in one go. On a phone the list shows as cards.
 */
class ApplicantToolsTest extends EventTestCase
{
    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->organiser = $this->staff([Capability::ApplicationsManage, Capability::PointsCredit], name: 'Olga Organiser');
    }

    /**
     * Anna checked in (her points were given), Béla has a place but did not come, Csaba waits.
     *
     * @return array{0: User, 1: User, 2: User}
     */
    private function applicants(): array
    {
        $anna = $this->student('Anna Kovács', 'ANNA01');
        $bela = $this->student('Béla Nagy', 'BELA01');
        $csaba = $this->student('Csaba Tóth', 'CSAB01');
        foreach ([$anna, $bela, $csaba] as $student) {
            $this->assign($student, $this->studentRole(), $this->course);
        }
        $this->accepted($anna);
        $this->accepted($bela);
        $this->accepted($csaba, status: EventApplication::PENDING);
        app(PointLedger::class)->credit($this->event, $anna, $this->organiser, PointLedger::PASSPORT);

        return [$anna, $bela, $csaba];
    }

    public function test_after_the_start_the_list_shows_who_checked_in(): void
    {
        $this->applicants();

        $this->actingAs($this->organiser)->get("/events/{$this->event->id}/applicants")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.started', true)
                ->where('applicants', fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [$row['student']['name'] => $row['is_credited']])->all()
                    === ['Anna Kovács' => true, 'Béla Nagy' => false, 'Csaba Tóth' => false]));
    }

    public function test_the_list_downloads_as_a_csv_file_with_headings_in_the_organisers_language(): void
    {
        $this->applicants();

        $response = $this->actingAs($this->organiser)->get("/events/{$this->event->id}/applicants/export")->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFName,\"Neptun code\",Status,Applied,\"Checked in\",Points", $csv);
        $this->assertStringContainsString('"Anna Kovács",ANNA01,Accepted,', $csv);
        $this->assertStringContainsString(',Yes,10', $csv);
        $this->assertStringContainsString('"Csaba Tóth",CSAB01,Pending,', $csv);
        $this->assertStringContainsString('attachment; filename=applicants-'.$this->event->id.'.csv', (string) $response->headers->get('content-disposition'));
    }

    public function test_a_name_that_a_spreadsheet_would_run_as_a_formula_is_written_as_text(): void
    {
        // Names come from whoever invites or imports people: a spreadsheet must show such a name, not run it.
        $names = ['=1+2', '+Ági Szabó', '-Béla', '@Csaba', "\tDóra", "\rEmese"];
        foreach ($names as $i => $name) {
            $student = $this->student($name, 'FORM0'.$i);
            $this->assign($student, $this->studentRole(), $this->course);
            $this->accepted($student);
        }
        $this->applicants();

        $csv = $this->actingAs($this->organiser)->get("/events/{$this->event->id}/applicants/export")->assertOk()->streamedContent();
        $written = collect(explode("\n", rtrim($csv, "\n")))->skip(1)->map(fn (string $line) => str_getcsv($line)[0])->all();

        foreach ($names as $name) {
            $this->assertContains("'".$name, $written);
        }
        // Every other name stays as it is.
        $this->assertContains('Anna Kovács', $written);
        $this->assertNotContains("'Anna Kovács", $written);
    }

    public function test_one_email_goes_to_everyone_with_a_place_and_nobody_else(): void
    {
        [$anna, $bela, $csaba] = $this->applicants();

        $this->actingAs($this->organiser)->from("/events/{$this->event->id}/applicants")
            ->post("/events/{$this->event->id}/applicants/email", ['subject' => 'New room', 'message' => "We meet in 2.14.\n\nBring a laptop."])
            ->assertSessionHas('success', 'The message went to 2 students.');

        Notification::assertSentTo([$anna, $bela], MessageFromOrganiserNotification::class,
            fn ($sent, array $channels) => $sent->subject === 'New room' && $channels === ['mail', 'database']);
        Notification::assertNotSentTo($csaba, MessageFromOrganiserNotification::class);

        $mail = (new MessageFromOrganiserNotification($this->event->id, 'SQL Night', 'New room', "We meet in 2.14.\n\nBring a laptop.", 'Olga Organiser', 'olga@pte.hu'))->toMail($anna);
        $this->assertSame([['olga@pte.hu', 'Olga Organiser']], $mail->replyTo);
        $this->assertContains('Bring a laptop.', $mail->introLines);
    }

    public function test_a_message_needs_a_subject_and_a_text_and_there_are_at_most_five_an_hour(): void
    {
        $this->applicants();
        $url = "/events/{$this->event->id}/applicants/email";

        $this->actingAs($this->organiser)->post($url, ['subject' => '', 'message' => ''])
            ->assertSessionHasErrors(['subject' => 'Write a subject.', 'message' => 'Write the message.']);

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($this->organiser)->post($url, ['subject' => "Note {$i}", 'message' => 'Hi'])->assertSessionHas('success');
        }

        $this->actingAs($this->organiser)->post($url, ['subject' => 'One more', 'message' => 'Hi'])->assertSessionHas('error');
        Notification::assertSentTimes(MessageFromOrganiserNotification::class, 10);
    }

    public function test_students_cannot_download_the_list_or_email_it(): void
    {
        [$anna] = $this->applicants();

        $this->actingAs($anna)->get("/events/{$this->event->id}/applicants/export")->assertRedirect('/');
        $this->actingAs($anna)->post("/events/{$this->event->id}/applicants/email", ['subject' => 'x', 'message' => 'y'])->assertRedirect('/');

        $this->assertSame(1, PointTransaction::count());
    }
}
