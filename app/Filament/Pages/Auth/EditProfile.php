<?php

namespace App\Filament\Pages\Auth;

use Closure;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * The administrator's own profile: name, email and password (Task #17, UC-3.0
 * "Admin Profile": change own password).
 *
 * While the admin still has the temporary password from the seeder, every
 * admin page sends them here first (see EnsureAdminPasswordIsChanged).
 */
class EditProfile extends BaseEditProfile
{
    /** Was the password temporary when the page opened? */
    public bool $mustChangePassword = false;

    public function mount(): void
    {
        parent::mount();

        $this->mustChangePassword = (bool) $this->getUser()->must_change_password;
    }

    public function getSubheading(): ?string
    {
        return $this->mustChangePassword
            ? __('admin.profile.you_are_using_a_temporary')
            : null;
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->required(fn (): bool => $this->mustChangePassword)
            ->rule(fn () => function (string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void {
                if (Hash::check($value, $this->getUser()->getAuthPassword())) {
                    $fail(__('admin.profile.the_new_password_cannot'));
                }
            });
    }

    /**
     * With a temporary password all three fields show at once (Sprint 5, U29): Filament shows the
     * confirmation and the current password only after the first one is typed, so the form seemed to
     * grow while the admin filled it in.
     */
    protected function getPasswordConfirmationFormComponent(): Component
    {
        // Closures: the form is built before mount() knows whether the password is temporary.
        return parent::getPasswordConfirmationFormComponent()
            ->visible(fn (Get $get): bool => $this->mustChangePassword || filled($get('password')));
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return parent::getCurrentPasswordFormComponent()
            ->visible(fn (Get $get): bool => $this->mustChangePassword
                || filled($get('password'))
                || $get('email') !== $this->getUser()->getAttributeValue('email'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        // A new password was chosen, so it is no longer temporary.
        if (array_key_exists('password', $data)) {
            $data['must_change_password'] = false;
        }

        return $data;
    }

    protected function getRedirectUrl(): ?string
    {
        // After replacing the temporary password, continue to the Dashboard.
        return $this->mustChangePassword ? Filament::getUrl() : null;
    }
}
