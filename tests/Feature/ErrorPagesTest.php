<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Task #142: the application has error pages of its own, in plain words, each with a way back, and a
 * session that ran out sends the person to Log in instead of an error. resources/views/errors holds
 * the pages (404, 403, 500, 503 and one for any other status); bootstrap/app.php the 419 rule and the
 * answer to an Inertia visit.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_address_shows_the_not_found_page_with_a_way_to_log_in(): void
    {
        $response = $this->get('/no-such-page');

        $response->assertNotFound()
            ->assertSee(__('errors.page.not_found.title'))
            ->assertSee(__('errors.page.not_found.text'))
            ->assertSee(__('errors.page.error_code', ['code' => 404]))
            ->assertSee(__('errors.page.log_in'))
            ->assertSee('href="'.url('/login').'"', false);

        // Plain words: nothing of the framework shows.
        $response->assertDontSee('NotFoundHttpException')->assertDontSee('Symfony');
    }

    public function test_a_signed_in_person_is_sent_home_in_their_own_language(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $response = $this->actingAs($user)->get('/no-such-page');

        $response->assertNotFound()
            ->assertSee('<html lang="hu">', false)
            ->assertSee(__('errors.page.not_found.title', [], 'hu'))
            ->assertSee(__('errors.page.go_home', [], 'hu'))
            ->assertSee('href="'.url('/').'"', false)
            ->assertDontSee(__('errors.page.not_found.title', [], 'en'));
    }

    public function test_the_page_stands_on_its_own_and_follows_light_and_dark(): void
    {
        $page = $this->get('/no-such-page');

        // No build files, no scripts of the app: an error may come from a missing build.
        $page->assertDontSee('/build/', false)->assertDontSee('@vite', false);
        // The person's choice (light, dark or the device's), as stores/theme.js keeps it.
        $page->assertSee("localStorage.getItem('theme')", false)
            ->assertSee("classList.add('dark')", false)
            ->assertSee('.dark {', false);
        // A page of its own: one heading, a landmark and a main action that is a link.
        $this->assertSame(1, substr_count($page->getContent(), '<h1'));
        $page->assertSee('<main>', false)->assertSee('class="button primary"', false);
    }

    public function test_the_forbidden_page_says_what_to_do(): void
    {
        // A 403 on another page goes Home with a message (UC-1.2, UC-2.2, bootstrap/app.php), so the
        // page itself is tried here.
        $this->view('errors.403', ['exception' => new HttpException(403)])
            ->assertSee(__('errors.page.forbidden.title'))
            ->assertSee(__('errors.page.forbidden.text'))
            ->assertSee(__('errors.page.log_in'));
    }

    public function test_a_failure_shows_the_server_error_page_and_none_of_its_details(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_boom', fn () => throw new RuntimeException('secret detail of the database'));

        $this->get('/_boom')
            ->assertStatus(500)
            ->assertSee(__('errors.page.server_error.title'))
            ->assertSee(__('errors.page.server_error.text'))
            ->assertSee(__('errors.page.try_again'))
            ->assertDontSee('secret detail of the database')
            ->assertDontSee('RuntimeException');
    }

    public function test_the_maintenance_page_asks_to_try_again(): void
    {
        Route::middleware('web')->get('/_down', fn () => abort(503));

        $this->get('/_down')
            ->assertStatus(503)
            ->assertSee(__('errors.page.unavailable.title'))
            ->assertSee(__('errors.page.try_again'));
    }

    public function test_any_other_status_gets_the_general_page(): void
    {
        Route::middleware('web')->get('/_teapot', fn () => abort(418));
        Route::middleware('web')->get('/_gateway', fn () => abort(502));

        $this->get('/_teapot')
            ->assertStatus(418)
            ->assertSee(__('errors.page.other.title'))
            ->assertSee(__('errors.page.error_code', ['code' => 418]));
        $this->get('/_gateway')
            ->assertStatus(502)
            ->assertSee(__('errors.page.other.title'))
            ->assertSee(__('errors.page.error_code', ['code' => 502]));
    }

    public function test_too_many_requests_say_to_wait(): void
    {
        Route::middleware('web')->get('/_busy', fn () => abort(429));

        $this->get('/_busy')
            ->assertStatus(429)
            ->assertSee(__('errors.page.too_many.title'))
            ->assertSee(__('errors.page.too_many.text'))
            ->assertSee(__('errors.page.try_again'));
    }

    public function test_a_form_sent_to_a_missing_address_gets_not_found_not_page_expired(): void
    {
        // The form-token check does not run here: the answer would be "page expired" for an address
        // that is not there.
        $this->post('/no-such-page')->assertNotFound()->assertSee(__('errors.page.not_found.title'));
        $this->put('/no-such-page')->assertNotFound();
        $this->delete('/no-such-page')->assertNotFound();
    }

    public function test_a_json_request_keeps_its_json_error(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonMissing(['message' => __('errors.page.not_found.title')]);

        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->postJson('/_expired')->assertStatus(419);
    }

    public function test_a_form_sent_after_the_session_ended_lands_on_log_in_with_a_message(): void
    {
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        $user = User::factory()->create(['email' => 'anna@example.test']);

        $this->from('/events')->post('/_expired')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('errors.session_expired'));

        // After signing in the person is back where they were.
        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(url('/events'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_someone_still_signed_in_goes_back_to_the_page_to_try_again(): void
    {
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->actingAs(User::factory()->create())
            ->from('/profile')
            ->post('/_expired')
            ->assertRedirect(url('/profile'))
            ->assertSessionHas('error', __('errors.page_expired_try_again'));
    }

    public function test_a_form_from_another_site_does_not_send_the_person_there_after_signing_in(): void
    {
        // The Referer of a form on another site is the address that would be remembered for after
        // signing in. Only an address of this application may be.
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        User::factory()->create(['email' => 'anna@example.test']);

        $this->from('https://evil.example/')->post('/_expired')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('errors.session_expired'));

        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(route('home'));
    }

    public function test_the_same_goes_for_a_header_that_says_another_site_and_for_a_host_that_only_looks_like_ours(): void
    {
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        User::factory()->create(['email' => 'anna@example.test']);

        foreach (['https://evil.example/events', url('/').'.evil.example/events', str_replace('://', '://x@', url('/')).'/events'] as $referer) {
            $this->flushSession();

            $this->withHeaders(['Referer' => $referer])->post('/_expired')->assertRedirect(route('login'));

            $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
                ->assertRedirect(route('home'));

            $this->post('/logout');
        }
    }

    public function test_someone_still_signed_in_is_not_sent_to_another_site_either(): void
    {
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->actingAs(User::factory()->create())
            ->from('https://evil.example/')
            ->post('/_expired')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error', __('errors.page_expired_try_again'));
    }

    public function test_a_form_the_sign_in_check_turns_away_lands_on_log_in_with_the_message(): void
    {
        // In a browser a form sent after the session ended passes the token check (it comes from this
        // site) and meets "auth", not a 419. The message has to come from that redirect.
        Route::middleware(['web', 'auth'])->post('/_signed_in_only', fn () => 'saved');
        $user = User::factory()->create(['email' => 'anna@example.test']);

        $this->from('/events')->post('/_signed_in_only')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('errors.session_expired'));

        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(url('/events'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_form_sent_the_way_the_browser_sends_it_shows_the_message_on_the_log_in_page(): void
    {
        // The browser sends a form of the app as an Inertia visit from this site (Sec-Fetch-Site:
        // same-origin), with the page it comes from as the Referer. After the session ended it meets "auth".
        Route::middleware(['web', 'auth'])->post('/_signed_in_only', fn () => 'saved');
        $user = User::factory()->create(['email' => 'anna@example.test']);

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'text/html, application/xhtml+xml',
            'Referer' => url('/notifications'),
            'Sec-Fetch-Site' => 'same-origin',
        ])->post('/_signed_in_only')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('errors.session_expired'));

        // Headers set with withHeaders stay on the next requests, so they are cleared.
        $this->flushHeaders();

        // The Log in page it lands on carries the message ...
        $this->get('/login')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('flash.error', __('errors.session_expired')));

        // ... and after signing in the person is back on the page the form was sent from.
        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(url('/notifications'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_form_the_sign_in_check_turns_away_does_not_send_the_person_to_another_site(): void
    {
        Route::middleware(['web', 'auth'])->post('/_signed_in_only', fn () => 'saved');
        User::factory()->create(['email' => 'anna@example.test']);

        $this->from('https://evil.example/')->post('/_signed_in_only')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('errors.session_expired'));

        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(route('home'));
    }

    public function test_a_page_visit_by_someone_not_signed_in_gets_the_plain_redirect_without_the_message(): void
    {
        Route::middleware(['web', 'auth'])->get('/_signed_in_only', fn () => 'page');

        $this->get('/_signed_in_only')
            ->assertRedirect(route('login'))
            ->assertSessionMissing('error');

        // ... and after signing in the person is on that page.
        User::factory()->create(['email' => 'anna@example.test']);

        $this->post('/login', ['email' => 'anna@example.test', 'password' => 'password'])
            ->assertRedirect(url('/_signed_in_only'));
    }

    public function test_a_json_request_to_a_signed_in_only_address_keeps_its_401(): void
    {
        Route::middleware(['web', 'auth'])->post('/_signed_in_only', fn () => 'saved');

        $this->postJson('/_signed_in_only')->assertUnauthorized();
    }

    public function test_a_page_visit_of_the_app_is_reloaded_as_a_whole_page(): void
    {
        // Inertia would show the error page in a pop-up over the page. It is asked to load the address.
        $this->get('/no-such-page', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/no-such-page'));

        // A form sent from the app (not a page visit) is not turned around.
        Route::middleware('web')->post('/_gone', fn () => abort(404));

        $this->post('/_gone', [], ['X-Inertia' => 'true'])->assertNotFound();
    }

    public function test_every_page_has_a_text_in_each_language(): void
    {
        foreach (['en', 'hu'] as $language) {
            foreach (['not_found', 'forbidden', 'server_error', 'unavailable', 'too_many', 'other'] as $page) {
                $this->assertNotSame("errors.page.{$page}.title", __("errors.page.{$page}.title", [], $language));
                $this->assertNotSame("errors.page.{$page}.text", __("errors.page.{$page}.text", [], $language));
            }
        }
    }
}
