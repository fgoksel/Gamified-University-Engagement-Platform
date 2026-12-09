<?php

namespace App\Providers;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Responses\PasskeyDeletedResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Models\Category;
use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Observers\UserObserver;
use App\Policies\AdminPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\EventPolicy;
use App\Policies\RoleAssignmentPolicy;
use App\Policies\RoleDefinitionPolicy;
use App\Policies\TopicPolicy;
use App\Services\CategoryList;
use App\Services\PointCalculationService;
use App\Services\TopicAccess;
use App\Support\PseudoLoader;
use App\Support\StorePasskey;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Actions\StorePasskey as PackageStorePasskey;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse as PasskeyDeletedResponseContract;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One resolver per request, so every check in a request sees the same data.
        $this->app->scoped(TopicAccess::class);

        // One per request too: it remembers for a moment that the leaderboard cache could not be reached.
        $this->app->scoped(PointCalculationService::class);

        // The category list (Task #116), read once per request and again after a change.
        $this->app->scoped(CategoryList::class);

        // The made-up test language (APP_LOCALE=qps) is built from the English texts of Laravel's
        // translator, so every text on a screen changes, not only the ones of this project (Task #95).
        $this->app->extend('translation.loader', fn (Loader $loader) => new PseudoLoader($loader));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every new password must be at least 8 characters (Technical Specification 8.2).
        // Use it in validation as: 'password' => ['required', Password::defaults()]
        Password::defaults(fn () => Password::min(8));

        // Passkeys (Sprint 5, U28): the same people may sign in with a passkey as with the password,
        // that is active accounts, and "Keep me signed in" lasts as long. A refusal is a 403, which
        // the Log in page turns into its own message.
        Passkeys::authorizeLoginUsing(function (Request $request, User $user): bool {
            abort_unless($user->status === 'active', 403);
            Auth::guard('web')->setRememberDuration(LoginController::REMEMBER_MINUTES);

            return true;
        });
        // Where a passkey sign-in lands, and the message after removing one. Bound here, after the
        // package's own register(), so ours win.
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(PasskeyDeletedResponseContract::class, PasskeyDeletedResponse::class);
        // An answer that does not check out when adding a passkey is a refusal, not a 500.
        $this->app->bind(PackageStorePasskey::class, StorePasskey::class);

        // Dates in the person's language (Sprint 5, U10): the English pattern in the order of the
        // language (config/dates.php), with that language's month and day names.
        $localFormat = function (string $pattern): string {
            $locale = app()->getLocale();

            /** @var CarbonInterface $this */
            return $this->copy()->locale($locale)->translatedFormat(config('dates.patterns.'.$locale, [])[$pattern] ?? $pattern);
        };
        Carbon::macro('localFormat', $localFormat);
        CarbonImmutable::macro('localFormat', $localFormat);

        // General areas (Task #133): a student whose account becomes active joins them.
        User::observe(UserObserver::class);

        // Admin self-lock prevention policy (Technical Specification Table 25, Task #32).
        Gate::policy(User::class, AdminPolicy::class);

        // Topics, reusable roles and role assignments.
        Gate::policy(Topic::class, TopicPolicy::class);
        Gate::policy(RoleDefinition::class, RoleDefinitionPolicy::class);
        Gate::policy(RoleAssignment::class, RoleAssignmentPolicy::class);

        // Events: who sees, applies to and runs them follows topic capabilities.
        Gate::policy(Event::class, EventPolicy::class);

        // The category list: the system admin and the area admin of the University root (Task #116).
        Gate::policy(Category::class, CategoryPolicy::class);

        $this->configureRateLimiting();
    }

    /**
     * Brute-force protection (Technical Specification 8.2).
     *
     * Use on routes as ->middleware('throttle:login') or ->middleware('throttle:qr-redeem').
     * The Filament admin login has its own limit of 5 attempts per minute.
     */
    protected function configureRateLimiting(): void
    {
        // Keyed by email + IP, so students sharing campus Wi-Fi don't lock each other out.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));

        // Per student, not per address: a whole lecture hall scans the same live code over one Wi-Fi.
        RateLimiter::for('qr-redeem', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?? $request->ip()));

        // Passkeys (Sprint 5, U28, config/passkeys.php): per browser session, not per address, for the
        // same reason; a wide cap per address stops floods.
        RateLimiter::for('passkeys', fn (Request $request) => [
            Limit::perMinute(30)->by('session:'.$request->session()->getId()),
            Limit::perMinute(600)->by('address:'.$request->ip()),
        ]);
    }
}
