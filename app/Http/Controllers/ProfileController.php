<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\BadgeAwards;
use App\Services\Powers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passkeys\Passkey;

/**
 * Profile Settings page of teachers and students, with three sections:
 * Profile Data, Change Password and Appearance. A student also sees the badges they hold
 * (Task #103).
 *
 * Name, email, Neptun code, faculty, major and year come from the Neptun
 * import and are managed by the administrator (UC-3.1, UC-3.2), so they are
 * shown read-only. The user can change their photo, password and theme.
 */
class ProfileController extends Controller
{
    public function edit(Request $request, BadgeAwards $badges): Response
    {
        $user = $request->user()->load('faculty:id,name');

        return Inertia::render('Profile/Edit', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                // What the person is where (Task #171): their roles on areas, and the system admin flag.
                'roles' => [
                    ...(app(Powers::class)->isSystemAdmin($user) ? [__('profile.data.system_admin')] : []),
                    ...RoleAssignment::query()->active()->where('user_id', $user->id)
                        ->with(['role:id,name', 'topic:id,title'])->orderBy('id')->get()
                        ->map(fn (RoleAssignment $assignment) => __('profile.data.role_in_area', [
                            'role' => $assignment->role?->name ?? '',
                            'area' => $assignment->topic?->title ?? '',
                        ]))
                        ->unique()->values()->all(),
                ],
                'faculty' => $user->faculty?->name,
                'neptunCode' => $user->neptun_code,
                'major' => $user->major,
                'yearOfStudy' => $user->year_of_study,
            ],
            // Passkeys (Sprint 5, U28), newest first, and whether the password was typed lately
            // (adding or removing one asks for it otherwise).
            'passkeys' => $user->passkeys()->latest()->get()->map(fn (Passkey $passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created' => $passkey->created_at?->translatedFormat('j M Y'),
                'last_used' => $passkey->last_used_at?->translatedFormat('j M Y'),
            ])->all(),
            'passwordConfirmed' => time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800),
            // Which kinds of message also come by e-mail (Sprint 5, U16).
            'mailChoices' => collect(User::MAIL_TYPES)->mapWithKeys(fn (string $type) => [$type => $user->wantsMail($type)])->all(),
            // The personal calendar feed (Sprint 5, U17): its link while it is on.
            'calendarFeed' => $user->calendar_token ? route('calendar.feed', ['token' => $user->calendar_token]) : null,
            // Only people who earn points earn badges (Task #103, #171): everyone else gets no section.
            'badges' => app(Powers::class)->earnsPoints($user) ? $badges->heldBy($user) : null,
        ]);
    }

    /**
     * Upload a new profile photo (replaces the old one).
     */
    public function updateAvatar(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'avatar.image' => __('profile.photo.not_an_image'),
            'avatar.mimes' => __('profile.photo.wrong_type'),
            'avatar.max' => __('profile.photo.too_large'),
        ]);

        $user = $request->user();
        $this->deleteAvatarFile($user->avatar);

        $user->update([
            'avatar' => $request->file('avatar')->store('avatars', 'public'),
        ]);

        return back()->with('success', __('profile.photo.updated'));
    }

    /**
     * Remove the profile photo; the initials are shown again.
     */
    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->deleteAvatarFile($user->avatar);
        $user->update(['avatar' => null]);

        return back()->with('success', __('profile.photo.removed'));
    }

    /**
     * Change password from the Profile Settings page.
     */
    public function updatePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ])->save();

        return back()->with('success', __('auth.change_password.changed'));
    }

    private function deleteAvatarFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * The e-mail switches (Sprint 5, U16): one per kind of message. Everything still reaches the
     * Notifications page; the switch only says whether it also comes by e-mail.
     */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $rules = collect(User::MAIL_TYPES)->mapWithKeys(fn (string $type) => [$type => ['required', 'boolean']])->all();
        $data = $request->validate($rules);
        $user = $request->user();

        $user->forceFill([
            'email_reminders' => (bool) $data['reminders'],
            'mail_choices' => collect($data)->except('reminders')->map(fn ($on) => (bool) $on)->all(),
        ])->save();

        return back()->with('success', __('profile.notifications.saved'));
    }
}
