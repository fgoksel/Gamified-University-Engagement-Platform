<?php

namespace Tests\Feature\Sprint5;

use Filament\Auth\Pages\Login;
use Livewire\Livewire;
use Tests\Feature\Topics\TopicTestCase;

/**
 * "Accounts, roles and admins" (11 November), Screens: sign-in stays as agreed, the system admin at
 * /admin/login and everyone else at /login, and one sign-in opens both the admin panel and the app for
 * the system admin. Checked with real sign-ins, not actingAs().
 */
class OneSignInTest extends TopicTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin->forceFill(['password' => 'Correct-Horse-9', 'must_change_password' => false])->save();
    }

    public function test_signing_in_at_the_admin_panel_opens_the_app_too(): void
    {
        Livewire::test(Login::class)
            ->set('data.email', $this->admin->email)
            ->set('data.password', 'Correct-Horse-9')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($this->admin);
        $this->get('/admin')->assertOk();
        $this->get('/events')->assertOk();
        $this->get('/topics')->assertOk();
    }

    public function test_signing_in_at_the_app_takes_the_system_admin_to_the_panel_and_both_stay_open(): void
    {
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'Correct-Horse-9'])
            ->assertRedirect('/admin');

        $this->get('/admin')->assertOk();
        $this->get('/categories')->assertOk();
    }
}
