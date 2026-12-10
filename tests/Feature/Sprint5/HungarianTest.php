<?php

namespace Tests\Feature\Sprint5;

use App\Notifications\AccountInvitationNotification;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5, U10 (#144): the app in Hungarian. lang/hu.json has every text of lang/en.json
 * (TranslationsTest checks keys, placeholders and plural forms); this checks that a person who
 * chose Hungarian gets it, with dates in Hungarian order and the e-mails in Hungarian too.
 */
class HungarianTest extends TopicTestCase
{
    public function test_a_person_who_chose_hungarian_gets_the_app_in_hungarian(): void
    {
        $anna = $this->earnPoints($this->makeUser('Anna'));
        $anna->forceFill(['locale' => 'hu'])->save();

        $this->actingAs($anna)->get('/profile')
            ->assertOk()
            ->assertSee('<html lang="hu"', false)
            ->assertInertia(fn (Assert $page) => $page->where('locale.current', 'hu'));

        // A message the server writes comes in Hungarian.
        $this->actingAs($anna)->put('/profile/notifications', [
            'reminders' => true, 'checkin' => true, 'decisions' => true, 'messages' => true, 'added' => true,
        ])->assertSessionHas('success', 'Az e-mail-beállításaid mentve.');
    }

    public function test_dates_read_in_hungarian_order_and_english_stays_as_it_was(): void
    {
        $date = Carbon::parse('2026-12-09 14:05');

        app()->setLocale('hu');
        $this->assertSame('2026. dec. 9. (sze) 14:05', $date->localFormat('D j M Y, H:i'));
        $this->assertSame('2026. dec. 9.', $date->localFormat('j M Y'));
        $this->assertSame('2026. december 9.', $date->localFormat('j F Y'));

        app()->setLocale('en');
        $this->assertSame('Wed 9 Dec 2026, 14:05', $date->localFormat('D j M Y, H:i'));
        $this->assertSame('9 Dec 2026', $date->localFormat('j M Y'));
    }

    public function test_the_setup_email_of_a_hungarian_person_is_hungarian(): void
    {
        $nora = $this->makeUser('Nóra', 'invited');
        $nora->forceFill(['locale' => 'hu', 'neptun_code' => 'NORA07'])->save();

        app()->setLocale('hu');
        $mail = (new AccountInvitationNotification('token', 24))->toMail($nora);

        $this->assertSame('Meghívó a Campus Engage-be', $mail->subject);
        $this->assertSame('Fiók beállítása', $mail->actionText);
        $this->assertContains('A Neptun-kódod: NORA07', $mail->introLines);
    }

    public function test_laravels_own_messages_have_hungarian_lines(): void
    {
        app()->setLocale('hu');

        $this->assertSame('A(z) e-mail-cím mező kitöltése kötelező.', __('validation.required', ['attribute' => __('validation.attributes.email')]));
        $this->assertSame('Következő &raquo;', __('pagination.next'));
    }
}
