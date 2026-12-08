<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Feature;
use App\Enums\UserRole;
use App\Http\Middleware\SetLocale;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'password',
    'avatar',
    'status',
    'must_change_password',
    'neptun_code',
    'major',
    'year_of_study',
    'appearance',
    'locale',
    'email_reminders',
    'mail_choices',
    'onboarding_dismissed_at',
    'faculty_id',
    'email_verified_at',
    'activation_token',
    'activation_token_expires_at',
])]
#[Hidden(['password', 'remember_token', 'activation_token', 'calendar_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable;

    /**
     * The language of this person's e-mails and notifications (Sprint 5, U10): the one they chose
     * in the app, or the app's default.
     */
    public function preferredLocale(): ?string
    {
        return SetLocale::isAvailable($this->locale) ? $this->locale : null;
    }

    /**
     * Decide who may open the Filament admin panel (/admin).
     *
     * Only active administrators may enter. Invited (not yet activated) and
     * inactive (banned) admin accounts are refused too.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->status === 'active' && $this->hasRole(UserRole::Admin);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'year_of_study' => 'integer',
            'activation_token_expires_at' => 'datetime',
            'email_reminders' => 'boolean',
            'mail_choices' => 'array',
            'onboarding_dismissed_at' => 'datetime',
        ];
    }

    /**
     * Get the faculty the user belongs to.
     */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /**
     * The user's topic roles, active and ended.
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * The leaderboards this person highlighted, so that they are listed first (D6, 7 November).
     */
    public function highlightedLeaderboards(): BelongsToMany
    {
        return $this->belongsToMany(Leaderboard::class, 'leaderboard_user')->withTimestamps();
    }

    /**
     * The people who earn points and appear on leaderboards (see App\Services\Powers): they hold
     * Earn points on some area through a role that has not ended (Task #171). Like the account type
     * before it, this says nothing about the account's status; the lists add that themselves.
     *
     * @param  Builder<User>  $query
     */
    public function scopeEarningPoints(Builder $query): void
    {
        $query->whereIn('users.id', RoleAssignment::query()->active()
            ->whereIn('role_definition_id', RoleDefinition::query()->earningPoints()->select('id'))
            ->select('user_id'));
    }

    /**
     * The people who run events (see App\Services\Powers): they hold a power that runs events on
     * some area through a role that has not ended (Task #171).
     *
     * @param  Builder<User>  $query
     */
    public function scopeOrganising(Builder $query): void
    {
        $query->whereIn('users.id', RoleAssignment::query()->active()
            ->whereIn('role_definition_id', RoleDefinition::query()->organising()->select('id'))
            ->select('user_id'));
    }

    /** The kinds of message a person may also get by e-mail, each with its own switch (Sprint 5, U16). */
    public const MAIL_TYPES = ['reminders', 'checkin', 'decisions', 'messages', 'added'];

    /**
     * Whether a kind of message also goes out by e-mail (Sprint 5, U16). Reminders follow the
     * person's own choice, or while they made none the default the system admin set (P6, Task #179);
     * every other kind is on until the person turns it off in Profile.
     */
    public function wantsMail(string $type): bool
    {
        if ($type === 'reminders') {
            return $this->email_reminders ?? Setting::isOn(Feature::RemindersOn);
        }

        return (bool) (($this->mail_choices ?? [])[$type] ?? true);
    }

    /**
     * Check if user account is in invited status.
     */
    public function isInvited(): bool
    {
        return $this->status === 'invited';
    }

    /**
     * Check if the activation token is present and not expired.
     */
    public function hasValidActivationToken(): bool
    {
        return ! empty($this->activation_token)
            && $this->activation_token_expires_at !== null
            && $this->activation_token_expires_at->isFuture();
    }
}
