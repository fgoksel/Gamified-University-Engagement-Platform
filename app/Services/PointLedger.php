<?php

namespace App\Services;

use App\Enums\Capability;
use App\Enums\UserRole;
use App\Exceptions\EventActionRefused;
use App\Models\Event;
use App\Models\EventApplication;
use App\Models\PointReset;
use App\Models\PointTransaction;
use App\Models\RoleAssignment;
use App\Models\Semester;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only way points are written. A student's points are the sum of their
 * ledger rows; there is no balance column to drift out of step.
 *
 * Every route that credits points (a passport scan, a poster or slip QR code,
 * the live QR code, a finished milestone task) ends up in credit(), and an
 * imported list in creditImported() (Task #85), so they all share the same
 * checks and the same database guard: one base credit per student and event,
 * whichever route wins a race.
 */
class PointLedger
{
    /** Written by the organiser's tick list, which is gone (Task #83). Kept so the old rows stay readable. */
    public const MANUAL = 'manual';

    public const PASSPORT = 'passport';

    public const QR_POSTER = 'qr_poster';

    public const QR_SLIP = 'qr_slip';

    public const MILESTONE = 'milestone';

    /** The live QR code the organiser shows during the event, changing every few seconds (Task #80). */
    public const QR_LIVE = 'qr_live';

    /** A list of students imported by the organiser (Task #85). */
    public const IMPORT = 'import';

    public function __construct(private TopicAccess $access) {}

    /**
     * Why points cannot be credited for this event right now, or null when they can.
     * Shown to the organiser before they try, and re-checked inside credit().
     */
    public function refusalFor(Event $event): ?EventActionRefused
    {
        if ($event->isOnHold()) {
            return new EventActionRefused('on_hold', __('ledger.this_event_is_on_hold'), 409);
        }

        if (! in_array($event->status, [Event::STATUS_PUBLISHED, Event::STATUS_COMPLETED], true)) {
            return new EventActionRefused('inactive', __('ledger.this_event_is_no_longer'), 409);
        }

        if ($this->access->isHidden($event->owningTopic)) {
            return new EventActionRefused('topic_archived', __('ledger.the_area_of_this_event'), 409);
        }

        if (now()->lt($event->event_starts_at)) {
            return new EventActionRefused('not_started', __('ledger.the_event_has_not_started'), 409);
        }

        if (now()->gt($event->completion_deadline)) {
            return new EventActionRefused('deadline_passed', __('ledger.this_event_s_completion_deadline'), 409);
        }

        return null;
    }

    /**
     * Write the base credit of an accepted participant. Never for a surprise event: that
     * one is credited only by import (Task #86, 26 Oct, Q8), so no scan, code or list works.
     *
     * $creditedBy is the person who authorised it: the organiser, or the issuer
     * of the QR code. Nobody can credit themselves.
     *
     * @throws EventActionRefused
     */
    public function credit(Event $event, User $student, User $creditedBy, string $source): PointTransaction
    {
        if ($event->is_hidden) {
            throw new EventActionRefused('import_only', __('ledger.surprise_import_only'), 409);
        }

        return $this->write($event, $student, $creditedBy, $source, function (?EventApplication $application) use ($event, $student) {
            if ($application === null || ! $application->isAccepted()) {
                throw new EventActionRefused('not_registered', __('ledger.not_registered', ['name' => $student->name]), 403);
            }

            if ($this->leftTheArea($event, $student)) {
                $area = $this->importArea($event);

                throw new EventActionRefused('left_area', __('ledger.left_area', ['name' => $student->name, 'area' => $area->title]), 403);
            }
        });
    }

    /**
     * Write the base credit of a student on a list the organiser imported (Task #85).
     * The organiser vouches that the student met the event's condition, so no application
     * is needed: a surprise event, which nobody applies to, is credited this way. The
     * student must have a student account and belong to the event's area instead
     * (importArea()).
     *
     * @throws EventActionRefused
     */
    public function creditImported(Event $event, User $student, User $creditedBy): PointTransaction
    {
        return $this->write($event, $student, $creditedBy, self::IMPORT, function () use ($event, $student) {
            if (! $student->hasRole(UserRole::Student)) {
                throw new EventActionRefused('not_a_student', __('ledger.not_a_student', ['name' => $student->name]), 403);
            }

            $area = $this->importArea($event);
            $seesEvents = RoleAssignment::query()->active()
                ->where('topic_id', $area->id)
                ->where('user_id', $student->id)
                ->with('role')
                ->get()
                ->contains(fn (RoleAssignment $assignment) => $assignment->role->has(Capability::EventsView));

            if (! $seesEvents) {
                throw new EventActionRefused('not_in_area', __('ledger.not_in_area', ['name' => $student->name, 'area' => $area->title]), 403);
            }
        });
    }

    /**
     * Whose students an import may credit (Task #85, team decision of 27 Oct): the topic the
     * event is announced to, or the topic that runs it when it is announced to nobody. Only
     * people whose role at that topic itself includes "View events" count, the same rule as
     * for seeing an event announced there; nothing flows up or down the tree (Task #71).
     */
    public function importArea(Event $event): Topic
    {
        return $event->audienceTopic ?? $event->owningTopic;
    }

    /**
     * Points only go to students assigned to the area (26 Oct, fairs; Task #90). Applying needs
     * a role there, so an accepted application without one means the role has ended since: the
     * student was taken off the booth or the course. A role anywhere from the topic that runs the
     * event up to the one it is announced to counts, because an audience can widen after people
     * applied (Task #64). Someone who never held such a role on that path applied before the rule
     * of Task #71 and is left alone.
     */
    private function leftTheArea(Event $event, User $student): bool
    {
        $lineage = $this->access->lineage($event->owningTopic);
        $audience = array_search($event->audience_topic_id, $lineage, true);
        $path = $audience === false ? [$event->owning_topic_id, $event->audience_topic_id] : array_slice($lineage, 0, $audience + 1);

        $roles = RoleAssignment::query()
            ->where('user_id', $student->id)
            ->whereIn('topic_id', array_filter($path))
            ->with('role')
            ->get()
            ->filter(fn (RoleAssignment $assignment) => $assignment->role->has(Capability::EventsView));

        return $roles->isNotEmpty() && ! $roles->contains(fn (RoleAssignment $assignment) => $assignment->isActive());
    }

    /**
     * The checks every credit shares, then the ledger row. $eligible says no for this
     * route by throwing; it runs inside the transaction, with the student's application
     * (if any) locked. An accepted application is marked as credited together with the
     * row. Any other application is left as it is, so that a rejected or withdrawn one
     * never shows as credited; an imported credit needs no application.
     *
     * @param  callable(?EventApplication): void  $eligible
     *
     * @throws EventActionRefused
     */
    private function write(Event $event, User $student, User $creditedBy, string $source, callable $eligible): PointTransaction
    {
        if ($student->is($creditedBy)) {
            throw new EventActionRefused('self_credit', __('ledger.points_cannot_be_credited'), 403);
        }

        // Rule 2 of 11 November (Task #172): a role that helps run the area's events and does not take
        // part in them, such as a student tutor with the box unticked, earns its holder no points there.
        if (! app(Powers::class)->takesPartIn($student, $event)) {
            throw new EventActionRefused('helps_run', __('ledger.helps_run', ['name' => $student->name, 'area' => $event->owningTopic?->title ?? '']), 403);
        }

        if ($student->status !== 'active') {
            throw new EventActionRefused('student_inactive', __('ledger.this_student_account'), 409);
        }

        if ($refusal = $this->refusalFor($event)) {
            throw $refusal;
        }

        try {
            return DB::transaction(function () use ($event, $student, $creditedBy, $source, $eligible) {
                // Asked again, now that the event row is locked: a system admin may have held,
                // cancelled or removed the event since the check above (Task #58). A removal reverses
                // the credits it finds, so a credit must not be written after it.
                $current = Event::query()->whereKey($event->id)->lockForUpdate()->first();

                if ($current !== null && $refusal = $this->refusalFor($current)) {
                    throw $refusal;
                }

                $application = EventApplication::query()
                    ->where('event_id', $event->id)
                    ->where('student_id', $student->id)
                    ->lockForUpdate()
                    ->first();

                // Already credited by any route, also one that keeps no application (an import).
                $credited = PointTransaction::query()
                    ->where('event_id', $event->id)
                    ->where('student_id', $student->id)
                    ->where('type', PointTransaction::CREDIT)
                    ->exists();

                if ($credited || $application?->isCredited()) {
                    throw $this->alreadyCredited($student);
                }

                $eligible($application);

                $row = PointTransaction::create([
                    'student_id' => $student->id,
                    'event_id' => $event->id,
                    'semester_id' => $event->semester_id,
                    'credited_by_id' => $creditedBy->id,
                    'points' => $event->points_value,
                    'type' => PointTransaction::CREDIT,
                    'source' => $source,
                    'category' => $event->category,
                ]);

                if ($application?->isAccepted()) {
                    $application->forceFill(['completed_at' => now(), 'scored_at' => now()])->save();
                }

                // The credit is the condition of the event's badge (Task #103). It adds no ledger row:
                // a badge never changes points or rank.
                app(BadgeAwards::class)->awardForCredit($event, $student);

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            // Another route credited the same student and event first.
            throw $this->alreadyCredited($student);
        }
    }

    /**
     * Take a credit back with a new negative row. System Admins only, and never
     * for a semester that has been closed. The original row is kept as it was.
     * A credit from before the last points reset no longer counts, and neither
     * does its reversal (Task #102).
     *
     * @throws EventActionRefused
     */
    public function reverse(PointTransaction $credit, User $admin, string $reason): PointTransaction
    {
        if (! $this->access->isSystemAdmin($admin)) {
            throw new EventActionRefused('forbidden', __('ledger.only_a_system_admin_can'), 403);
        }

        if (trim($reason) === '') {
            throw new EventActionRefused('reason_required', __('ledger.a_reason_is_required'));
        }

        try {
            return DB::transaction(function () use ($credit, $admin, $reason) {
                $original = PointTransaction::query()->lockForUpdate()->findOrFail($credit->id);

                if ($original->type !== PointTransaction::CREDIT) {
                    throw new EventActionRefused('not_a_credit', __('ledger.only_a_credit_can'));
                }

                if (DB::table('semesters')->where('id', $original->semester_id)->value('status') === 'archived') {
                    throw new EventActionRefused('semester_closed', __('ledger.points_from_a_closed_semester'), 409);
                }

                $reversal = PointTransaction::create([
                    'student_id' => $original->student_id,
                    'event_id' => $original->event_id,
                    'semester_id' => $original->semester_id,
                    'credited_by_id' => $admin->id,
                    'points' => -$original->points,
                    'type' => PointTransaction::REVERSAL,
                    'source' => $original->source,
                    'category' => $original->category,
                    'reversal_of_id' => $original->id,
                    'reversal_reason' => $reason,
                ]);

                // The student no longer met the condition of the event's badge (Task #103).
                app(BadgeAwards::class)->revokeForReversedCredit($original);

                return $reversal;
            });
        } catch (UniqueConstraintViolationException) {
            throw new EventActionRefused('already_reversed', __('ledger.this_credit_has_already_been'), 409);
        }
    }

    /**
     * The credits of an event that can still be taken back one by one (Task #170): not reversed yet and
     * not from a closed semester, which reverse() refuses. Oldest first, with their students.
     *
     * @return Collection<int, PointTransaction>
     */
    public function reversibleCredits(Event $event): Collection
    {
        return PointTransaction::query()
            ->where('event_id', $event->id)
            ->where('type', PointTransaction::CREDIT)
            ->whereNotExists(fn ($reversal) => $reversal
                ->from('point_transactions as reversals')
                ->whereColumn('reversals.reversal_of_id', 'point_transactions.id'))
            ->whereNotIn('semester_id', Semester::query()->where('status', 'archived')->select('id'))
            ->with('student:id,name,neptun_code')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * "Reset all points" (Task #102, UC-6.4): every total and every leaderboard starts from zero.
     * Only a system admin does it, by hand; nothing runs it on its own (27 October, L3 and S4).
     *
     * No ledger row is changed. The reset records the last row that no longer counts, who reset
     * and when; earlier credits stay in each event's history, and a student still cannot be
     * credited twice for the same event. A reset with nothing written since the last one is
     * refused, so a second click adds no second reset.
     *
     * @throws EventActionRefused
     */
    public function resetAll(User $admin): PointReset
    {
        if (! $this->access->isSystemAdmin($admin)) {
            throw new EventActionRefused('forbidden', __('ledger.only_a_system_admin_can_reset'), 403);
        }

        return DB::transaction(function () use ($admin) {
            // A locking read of every row waits for a credit that is still being written, and
            // holds new credits back until the reset is saved (MySQL; SQLite has one writer at a
            // time anyway). Reading only the highest id would not wait: a credit written at the
            // same moment could then get a lower id than the one read, and be lost by the reset.
            DB::table('point_transactions')->lockForUpdate()->count();
            $last = (int) DB::table('point_transactions')->lockForUpdate()->max('id');
            $before = PointReset::lastUncountedId();

            if ($last === $before) {
                throw new EventActionRefused('nothing_to_reset', __('ledger.nothing_to_reset'), 409);
            }

            $reset = PointReset::create(['reset_by_id' => $admin->id, 'last_transaction_id' => $last]);

            TopicAudit::record($admin, 'points.reset', null, 'point_reset', $reset->id, ['last_uncounted_id' => $before], ['last_uncounted_id' => $last]);

            app(PointCalculationService::class)->forgetEverything();

            return $reset;
        });
    }

    /**
     * A student's points, in total and per category, optionally for one semester.
     *
     * @return array<string, int>
     */
    public function totals(User $student, ?int $semesterId = null): array
    {
        return app(PointCalculationService::class)->studentTotals($student->id, $semesterId);
    }

    private function alreadyCredited(User $student): EventActionRefused
    {
        return new EventActionRefused('already_credited', __('ledger.already_credited', ['name' => $student->name]), 409);
    }
}
