<?php

namespace App\Services;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Models\RoleAssignment;
use App\Models\RoleDefinition;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\AddedToAreaNotification;
use Illuminate\Support\Facades\DB;

/**
 * Who may invite whom from an area (Task #104), in one place for the Access tab and the server.
 *
 * Students need "Import students" (access.import) on the area. Organisers create and run
 * events, so inviting one, or resending their invitation, also needs "Give a role"
 * (access.assign) there.
 */
class AreaInvitations
{
    public function __construct(private TopicAccess $access) {}

    public function mayInviteStudents(User $viewer, Topic $topic): bool
    {
        return $this->access->can($viewer, Capability::InvitePeople, $topic);
    }

    public function mayInviteOrganisers(User $viewer, Topic $topic): bool
    {
        return $this->mayInviteStudents($viewer, $topic)
            && $this->access->can($viewer, Capability::AccessAssign, $topic);
    }

    /**
     * The rights part of "Resend invitation": the same as inviting this kind of account.
     */
    public function mayResendTo(User $viewer, Topic $topic, User $person): bool
    {
        return $this->isStudent($person)
            ? $this->mayInviteStudents($viewer, $topic)
            : $this->mayInviteOrganisers($viewer, $topic);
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
        $this->isStudent($person)
            ? app(StudentAccounts::class)->resend($person)
            : app(OrganizerAccounts::class)->resend($person);
    }

    private function isStudent(User $person): bool
    {
        return $person->hasRole(UserRole::Student);
    }
}
