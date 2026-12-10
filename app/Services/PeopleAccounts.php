<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AccountInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * New people (Task #171, accounts and roles of 11 November): one kind of account for everyone.
 * Inviting a person, from an area's Access tab or a file, creates an invited account with no
 * account type and sends one setup link by e-mail, valid for 24 hours; what they may do comes from
 * the roles they are given. They cannot sign in before setting a password. It replaces the student
 * and the organiser accounts of before.
 */
class PeopleAccounts
{
    /** How long the setup link works. */
    public const LINK_HOURS = 24;

    /**
     * Why these details from an import file cannot become a new account, or null when they can.
     * Checked in the order an import reports them: name, e-mail, Neptun code, year, then accounts
     * that exist. A file always has the Neptun code, which matches people on later imports.
     */
    public function problem(string $name, string $email, string $neptun, mixed $year = null): ?string
    {
        if (trim($name) === '') {
            return __('jobs.students.the_full_name_is_missing');
        }

        $email = Str::lower(trim($email));
        $neptun = Str::upper(trim($neptun));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            return __('jobs.students.invalid_email_address_format');
        }

        if (! preg_match('/^[A-Z0-9]{6}$/', $neptun)) {
            return __('jobs.students.the_neptun_code_must');
        }

        if ($year !== null && $year !== '' && ! (is_numeric($year) && (int) $year == $year && $year >= 1 && $year <= 6)) {
            return __('jobs.students.the_year_of_study_must');
        }

        if (User::where('neptun_code', $neptun)->exists()) {
            return __('jobs.students.neptun_registered', ['code' => $neptun]);
        }

        if (User::where('email', $email)->exists()) {
            return __('jobs.students.this_email_address_is_already');
        }

        return null;
    }

    /**
     * Create the invited account and send the setup e-mail. The e-mail goes out once the
     * surrounding transaction (if any) is committed, so a rolled-back account gets no e-mail.
     */
    public function invite(string $name, string $email, ?string $neptun = null, ?string $major = null, int|string|null $year = null, ?int $facultyId = null): User
    {
        $token = Str::random(64);

        $user = User::create([
            'name' => trim($name),
            'email' => Str::lower(trim($email)),
            'neptun_code' => filled($neptun) ? Str::upper(trim((string) $neptun)) : null,
            'major' => ($major !== null && trim($major) !== '') ? trim($major) : null,
            'year_of_study' => ($year !== null && $year !== '') ? (int) $year : null,
            'faculty_id' => $facultyId,
            'password' => Hash::make(Str::random(32)),
            'status' => 'invited',
            'must_change_password' => true,
            'activation_token' => $token,
            'activation_token_expires_at' => now()->addHours(self::LINK_HOURS),
        ]);

        DB::afterCommit(fn () => $user->notify(new AccountInvitationNotification($token, self::LINK_HOURS)));

        return $user;
    }

    /**
     * A new setup link for an account that is still "invited" (Task #104): the old link stops
     * working, and the same e-mail is sent again.
     */
    public function resend(User $user): void
    {
        $token = Str::random(64);

        $user->forceFill([
            'activation_token' => $token,
            'activation_token_expires_at' => now()->addHours(self::LINK_HOURS),
        ])->save();

        DB::afterCommit(fn () => $user->notify(new AccountInvitationNotification($token, self::LINK_HOURS)));
    }
}
