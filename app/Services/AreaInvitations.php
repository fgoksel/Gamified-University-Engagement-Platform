<?php

namespace App\Services;

use App\Enums\Capability;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\AddedToAreaNotification;
use Illuminate\Support\Facades\DB;

/**
 * Who may invite whom from an area (Task #104), in one place for the Access tab and the server.
 * Inviting needs "Invite people" (access.import) on the area. A role that runs events also needs
 * "Give a role" (access.assign) there, for inviting with it or resending to someone who holds it.
 * Since Task #171 the role decides this, not an account type.
 */
class AreaInvitations
{
    public function __construct(private TopicAccess $access) {}

    public function mayInviteStudents(User $viewer, Topic $topic): bool
    {
        return $this->access->can($viewer, Capability::InvitePeople, $topic);
    }

    /**
     * May invite with roles that run events: "Invite people" and "Give a role" here.
     */
    public function mayInviteOrganisers(User $viewer, Topic $topic): bool
    {
        return $this->mayInviteStudents($viewer, $topic)
            && $this->access->can($viewer, Capability::AccessAssign, $topic);
    }

    /**
     * May invite someone with this role here: a role that runs events needs both powers.
     */
    public function mayInviteWith(User $viewer, Topic $topic, RoleDefinition $role): bool
    {
        return self::runsEvents($role)
            ? $this->mayInviteOrganisers($viewer, $topic)
            : $this->mayInviteStudents($viewer, $topic);
    }

    /**
     * The rights part of "Resend invitation": the same as inviting with the roles they hold here.
     */
    public function mayResendTo(User $viewer, Topic $topic, User $person): bool
    {
        $runsEvents = RoleAssignment::query()->active()
            ->where('user_id', $person->id)
            ->whereIn('topic_id', DB::table('topic_closure')->where('ancestor_id', $topic->id)->select('descendant_id'))
            ->with('role')
            ->get()
            ->contains(fn (RoleAssignment $assignment) => $assignment->role !== null && self::runsEvents($assignment->role));

        return $runsEvents
            ? $this->mayInviteOrganisers($viewer, $topic)
            : $this->mayInviteStudents($viewer, $topic);
    }

    /**
     * Someone given this role applies to events or earns points, so they are known by a Neptun code.
     */
    public static function needsNeptunCode(RoleDefinition $role): bool
    {
        return $role->has(Capability::EventsApply) || $role->has(Capability::EarnPoints);
    }

    private static function runsEvents(RoleDefinition $role): bool
    {
        return collect(RoleDefinition::organiserCapabilities())->contains(fn (Capability $capability) => $role->has($capability));
    }

    /**
     * The person holds a role on this area or an area below it: only they are "from" the area.
     */
    public function holdsRoleWithin(User $person, Topic $topic): bool
    {
        return RoleAssignment::query()->active()
            ->where('user_id', $person->id)
            ->whereIn('topic_id', DB::table('topic_closure')->where('ancestor_id', $topic->id)->select('descendant_id'))
            ->exists();
    }

    /**
     * "You've been added to Databases as Student" (Task #176) for someone who already has an active
     * account. An invited person is told by their setup e-mail, so they get nothing here: one e-mail
     * per new person, however many areas and roles they are given.
     */
    public function tellAdded(User $person, Topic $topic, RoleDefinition $role, ?User $actor, bool $withMail = true): void
    {
        if ($person->status !== 'active' || $actor?->is($person)) {
            return;
        }

        $person->notify(new AddedToAreaNotification($topic->id, $topic->title, $role->name, $actor?->name, $withMail));
    }

    /**
     * A new activation link, valid for 24 hours, with the same e-mail as the first invitation.
     */
    public function resend(User $person): void
    {
        app(PeopleAccounts::class)->resend($person);
    }
}
