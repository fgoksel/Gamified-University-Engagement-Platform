<?php

namespace Tests\Feature\Sprint5;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Imports\NeptunCodeFile;
use App\Models\PointTransaction;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Events\EventTestCase;

/**
 * Sprint 5, U18 (#152): teachers often have the Neptun codes in an e-mail or a chat, so the points
 * import also takes pasted codes, one per line or separated by commas or spaces, with the same check
 * step as a file.
 */
class PasteCodesTest extends EventTestCase
{
    private User $organiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organiser = $this->staff([Capability::PointsCredit], name: 'Olga Organiser');
    }

    private function member(string $neptun): User
    {
        $student = $this->makeUser(UserRole::Student, "Student {$neptun}");
        $student->forceFill(['neptun_code' => $neptun])->save();
        $this->assign($student, $this->studentRole(), $this->course);

        return $student;
    }

    private function send(string $step, string $codes): TestResponse
    {
        return $this->actingAs($this->organiser)->post(
            "/events/{$this->event->id}/points-import".($step === 'check' ? '/preview' : ''),
            ['codes' => $codes],
            ['Accept' => 'application/json'],
        );
    }

    public function test_pasted_codes_are_checked_like_a_file(): void
    {
        $this->member('ANNA01');
        $this->member('BELA02');

        $response = $this->send('check', "anna01, BELA02\n  NOPE07;ANNA01\n")->assertOk();

        $this->assertSame(['ANNA01', 'BELA02'], collect($response->json('credit'))->pluck('neptun_code')->all());
        $this->assertSame([
            3 => 'No student account has this Neptun code.',
            4 => 'Listed already on row 1.',
        ], collect($response->json('skipped'))->pluck('reason', 'line')->all());
        $this->assertSame(0, PointTransaction::count());
    }

    public function test_giving_the_points_to_pasted_codes(): void
    {
        $anna = $this->member('ANNA01');

        $this->send('give', 'ANNA01')->assertOk();

        $this->assertTrue(PointTransaction::where(['student_id' => $anna->id, 'event_id' => $this->event->id])->exists());
    }

    public function test_an_empty_paste_or_too_many_codes_are_refused_with_a_clear_message(): void
    {
        $this->send('check', " \n , ")->assertStatus(422)->assertJsonValidationErrors(['codes' => 'Paste at least one Neptun code.']);

        $tooMany = implode("\n", array_fill(0, NeptunCodeFile::MAX_ROWS + 1, 'ANNA01'));
        $this->send('check', $tooMany)->assertStatus(422)->assertJsonValidationErrors('codes');
    }
}
