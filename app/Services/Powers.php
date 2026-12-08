<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;

/**
 * What kind of work a person does in the app, asked in one place (Sprint 5).
 *
 * "Accounts, roles and admins" (11 November) describes people by the powers they hold on areas
 * instead of a fixed account type: someone earns points where they hold a student role and
 * organises where they may create events, and can do both. Until Task #171 makes that change, the
 * answers here still come from the account type. Screens and services ask this class, never the
 * account type, so #171 changes the answers here and nothing else.
 */
class Powers
{
    public function __construct(private TopicAccess $access) {}

    public function isSystemAdmin(User $user): bool
    {
        return $this->access->isSystemAdmin($user);
    }

    /**
     * Earns points and appears on leaderboards somewhere. Today: a student account.
     */
    public function earnsPoints(User $user): bool
    {
        return $user->hasRole(UserRole::Student);
    }

    /**
     * Creates and runs events somewhere. Today: a teacher account.
     */
    public function organises(User $user): bool
    {
        return $user->hasRole(UserRole::Teacher);
    }

    /**
     * The same answers for the screens (shared as auth.user.powers, read by usePowers()).
     *
     * @return array{earnsPoints: bool, organises: bool, systemAdmin: bool}
     */
    public function shared(User $user): array
    {
        return [
            'earnsPoints' => $this->earnsPoints($user),
            'organises' => $this->organises($user),
            'systemAdmin' => $this->isSystemAdmin($user),
        ];
    }
}
