<?php

namespace Tests\Feature\Sprint5;

use App\Enums\UserRole;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sprint 5 UX plan U4 (keep me signed in), U10 (language switch) and U21 (match my device).
 */
class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create([
            'email' => 'anna@example.test',
            'password' => 'password',
            'status' => 'active',
            'must_change_password' => false,
            ...$attributes,
        ])->assignRole(UserRole::Student);
    }

    public function test_keep_me_signed_in_sets_a_remember_cookie_for_thirty_days(): void
    {
        $this->student();

        $response = $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password', 'remember' => true]);

        $response->assertRedirect();
        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), Auth::guard('web')->getRecallerName()));
        $this->assertNotNull($cookie, 'No remember cookie was set.');
        $this->assertEqualsWithDelta(now()->addMinutes(LoginController::REMEMBER_MINUTES)->getTimestamp(), $cookie->getExpiresTime(), 120);
    }

    public function test_without_the_box_no_remember_cookie_is_set(): void
    {
        $this->student();

        $response = $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password']);

        $response->assertRedirect();
        $this->assertNull(collect($response->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), Auth::guard('web')->getRecallerName())));
    }

    public function test_a_signed_in_person_saves_their_language(): void
    {
        $user = $this->student();

        $this->actingAs($user)->from('/profile')->put('/locale', ['locale' => 'hu'])->assertRedirect('/profile');

        $this->assertSame('hu', $user->refresh()->locale);
        $this->assertSame('hu', $user->preferredLocale());

        $this->actingAs($user)->get('/profile')
            ->assertSee('<html lang="hu">', false)
            ->assertInertia(fn (Assert $page) => $page->where('locale.current', 'hu')
                ->where('locale.available.hu', 'Magyar'));
    }

    public function test_a_guest_keeps_the_language_in_the_session_and_a_cookie(): void
    {
        $response = $this->from('/login')->put('/locale', ['locale' => 'hu']);

        $response->assertRedirect('/login')->assertSessionHas(SetLocale::COOKIE, 'hu')->assertCookie(SetLocale::COOKIE, 'hu');
        $this->get('/login')->assertSee('<html lang="hu">', false);
    }

    public function test_only_the_offered_languages_are_accepted(): void
    {
        $this->put('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->get('/login')->assertSee('<html lang="en">', false);
    }

    public function test_without_a_choice_the_default_language_stays(): void
    {
        $user = $this->student();

        $this->assertNull($user->preferredLocale());
        $this->actingAs($user)->get('/profile')->assertInertia(fn (Assert $page) => $page->where('locale.current', 'en'));
    }

    public function test_the_appearance_can_follow_the_device(): void
    {
        $user = $this->student();

        $this->actingAs($user)->put('/appearance', ['appearance' => 'system'])->assertSessionHasNoErrors();

        $this->actingAs($user)->get('/profile')->assertInertia(fn (Assert $page) => $page->where('auth.user.appearance', 'system'));
    }

    public function test_the_app_can_be_installed(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame(['/scan', '/passport'], array_column($manifest['shortcuts'], 'url'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->get('/login')->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);
    }
}
