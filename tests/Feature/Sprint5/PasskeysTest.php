<?php

namespace Tests\Feature\Sprint5;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Topics\TopicTestCase;

/**
 * Sprint 5, U28 (#162): passkeys with Laravel's own package (laravel/passkeys). Adding or removing
 * one needs the password typed in the last three hours; logging in with one follows the same rules
 * as the password: active accounts only, the admin panel for the system admin.
 */
class PasskeysTest extends TopicTestCase
{
    private User $anna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->anna = $this->makeUser('Anna');
    }

    /**
     * A software passkey on the app's own address (APP_URL), as a browser there would answer.
     */
    private function authenticator(?string $origin = null): VirtualAuthenticator
    {
        return new VirtualAuthenticator($origin ?? rtrim((string) config('app.url'), '/'));
    }

    /**
     * Add a passkey for the signed-in person through the real routes, and log them out.
     */
    private function addPasskey(User $user, VirtualAuthenticator $authenticator, string $name = 'My phone'): void
    {
        $this->actingAs($user)->post('/confirm-password', ['password' => 'password'])->assertRedirect('/profile');

        $options = $this->getJson('/user/passkeys/options')->assertOk()->json('options');
        $this->postJson('/user/passkeys', ['name' => $name, 'credential' => $authenticator->create($options)])
            ->assertOk()->assertJson(['status' => 'passkey-registered', 'name' => $name]);

        $this->post('/logout');
    }

    public function test_adding_a_passkey_needs_the_password_typed_lately(): void
    {
        $this->actingAs($this->anna)->getJson('/user/passkeys/options')->assertStatus(423);

        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->getJson('/user/passkeys/options')->assertStatus(423);

        $this->post('/confirm-password', ['password' => 'password'])->assertRedirect('/profile');
        $this->getJson('/user/passkeys/options')->assertOk()
            ->assertJsonPath('options.rp.id', 'localhost')
            ->assertJsonPath('options.user.name', $this->anna->email);
    }

    public function test_logging_in_with_the_password_counts_as_typed_lately(): void
    {
        $this->post('/login', ['email' => $this->anna->email, 'password' => 'password'])->assertRedirect();

        $this->getJson('/user/passkeys/options')->assertOk();
    }

    public function test_a_passkey_is_added_and_logs_in(): void
    {
        $authenticator = $this->authenticator();
        $this->addPasskey($this->anna, $authenticator);
        $this->assertGuest();
        $this->assertSame(['My phone'], $this->anna->passkeys()->pluck('name')->all());

        $options = $this->getJson('/passkeys/login/options')->assertOk()->json('options');
        $this->postJson('/passkeys/login', ['credential' => $authenticator->get($options), 'remember' => true])
            ->assertOk()->assertJson(['redirect' => url('/')]);

        $this->assertAuthenticatedAs($this->anna);
        $this->assertNotNull($this->anna->passkeys()->first()->last_used_at);
    }

    public function test_a_passkey_from_another_device_or_a_replayed_answer_does_not_log_in(): void
    {
        $authenticator = $this->authenticator();
        $this->addPasskey($this->anna, $authenticator);

        // An answer to an older challenge.
        $old = $this->getJson('/passkeys/login/options')->json('options');
        $this->getJson('/passkeys/login/options');
        $this->postJson('/passkeys/login', ['credential' => $authenticator->get($old)])->assertStatus(422);

        // A passkey nobody added.
        $options = $this->getJson('/passkeys/login/options')->json('options');
        $this->postJson('/passkeys/login', ['credential' => ($this->authenticator())->get($options)])->assertStatus(422);

        $this->assertGuest();
    }

    public function test_a_passkey_made_for_another_address_is_refused_not_an_error(): void
    {
        $this->actingAs($this->anna)->post('/confirm-password', ['password' => 'password']);

        $options = $this->getJson('/user/passkeys/options')->json('options');
        $this->postJson('/user/passkeys', ['name' => 'Elsewhere', 'credential' => $this->authenticator('https://phishing.example')->create($options)])
            ->assertStatus(422)->assertJsonValidationErrors('credential');

        $this->assertSame(0, $this->anna->passkeys()->count());
    }

    public function test_a_lecture_hall_behind_one_address_is_not_locked_out(): void
    {
        // Every visit to Log in asks for a challenge (the browser's autofill). Forty browsers behind
        // the campus Wi-Fi's one address all get theirs; the package's default allowed six a minute.
        foreach (range(1, 40) as $browser) {
            $this->getJson('/passkeys/login/options')->assertOk();
        }
    }

    public function test_a_deactivated_account_cannot_log_in_with_its_passkey(): void
    {
        $authenticator = $this->authenticator();
        $this->addPasskey($this->anna, $authenticator);
        $this->anna->forceFill(['status' => 'inactive'])->save();

        $options = $this->getJson('/passkeys/login/options')->json('options');
        $this->postJson('/passkeys/login', ['credential' => $authenticator->get($options)])->assertForbidden();

        $this->assertGuest();
    }

    public function test_the_system_admin_lands_in_the_admin_panel(): void
    {
        $authenticator = $this->authenticator();
        $this->addPasskey($this->admin, $authenticator);

        $options = $this->getJson('/passkeys/login/options')->json('options');
        $this->postJson('/passkeys/login', ['credential' => $authenticator->get($options)])
            ->assertOk()->assertJson(['redirect' => url('/admin')]);
    }

    public function test_profile_lists_passkeys_and_removes_only_your_own(): void
    {
        $this->addPasskey($this->anna, $this->authenticator());
        $bela = $this->makeUser('Béla');
        $this->addPasskey($bela, $this->authenticator(), 'Béla phone');

        $this->actingAs($this->anna)->post('/confirm-password', ['password' => 'password']);
        $this->get('/profile')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('passwordConfirmed', true)
            ->has('passkeys', 1)
            ->where('passkeys.0.name', 'My phone'));

        $theirs = $bela->passkeys()->sole();
        $this->delete("/user/passkeys/{$theirs->id}")->assertRedirect('/');
        $this->assertModelExists($theirs);

        $mine = $this->anna->passkeys()->sole();
        $this->from('/profile')->delete("/user/passkeys/{$mine->id}")->assertRedirect('/profile')->assertSessionHas('success');
        $this->assertModelMissing($mine);
    }
}
