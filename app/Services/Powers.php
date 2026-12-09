<?php

namespace App\Services;

use App\Models\Event;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\User;

/**
 * What kind of work a person does in the app, asked in one place (Sprint 5).
 *
 * "Accounts, roles and admins" (11 November) describes people by the powers they hold on areas
 * instead of a fixed account type: someone earns points where they hold Earn points and organises
 * where they may run events, and can do both. Task #171 made that change: both answers come from
 * the roles now. Screens and services ask this class, never the account type.
 */
class Powers
{
    public function __construct(private TopicAccess $access) {}

    public function isSystemAdmin(User $user): bool
    {
        return $this->access->isSystemAdmin($user);
    }

    /**
     * Earns points and appears on leaderboards: holds Earn points on some area (Task #171), through
     * a role that has not ended. Like the account type before it, whatever the account's status.
     *
     * Read here, not from TopicAccess: that keeps a person's roles for the whole request, and an
     * early question (the user observer asks when an account is made or activated) would keep
     * answering with the roles from before the ones added later in the same request.
     */
    public function earnsPoints(User $user): bool
    {
        return RoleAssignment::query()->active()
            ->where('user_id', $user->id)
            ->whereIn('role_definition_id', RoleDefinition::query()->earningPoints()->select('id'))
            ->exists();
    }

    /**
     * Runs events somewhere (Task #171): holds one of the powers that run events (create, manage,
     * applicants, points, QR codes) on some area, through a role that has not ended. Read like
     * earnsPoints().
     */
    public function organises(User $user): bool
    {
        return RoleAssignment::query()->active()
            ->where('user_id', $user->id)
            ->whereIn('role_definition_id', RoleDefinition::query()->organising()->select('id'))
            ->exists();
    }

    /**
     * Whether the person takes part in an event: false when they hold, on the area that runs it or an
     * area above, a role that helps run events there with "takes part in its own events" unticked
     * (Task #172, rule 2 of 11 November). Such a person gets no points from it and does not apply.
     * Powers add up from above, so leaving a power out of the tutor role alone could not do this.
     */
    public function takesPartIn(User $user, Event $event): bool
    {
        $topic = $event->owningTopic;

        if ($topic === null) {
            return true;
        }

        return ! $this->access->coveringAssignments($user, $topic)
            ->contains(fn (RoleAssignment $assignment) => $assignment->role?->keepsHoldersOutOfItsEvents() === true);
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
