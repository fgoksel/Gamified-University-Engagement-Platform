# Event moderation (Task #58, UC-3.5)

The system admin can find any event in the system and put it on hold, cancel it, remove it or take back the points one student got from it (Task #170). The page is **Event moderation** in the admin panel (`/admin/event-moderation`). Only a system admin opens it, and the same rule is checked again where the change is made (`App\Services\EventModerator`).

## Find an event

The table lists every event, whoever runs it and in whatever status, the latest start first. Search by **title**, **area** or **organizer**, or filter by status, by **when it starts** (from, until) and by whether it **gave points** (Task #178). A removed event stays in the list, with its reason and who removed it and when.

## What the admin can do

The actions are in the menu at the end of each row (the three dots). Every action that changes something asks for a **reason** (at most 500 characters). For hold, cancel and remove the reason is kept in the audit log and told to the organizer; the students are not told why, only what happened.

| Action | Offered for | What happens |
| --- | --- | --- |
| Open in the app | every event that is not removed | The event's own page in the app, where the system admin sees every event (Tasks #165, #169). |
| Points history | events with any points | Every award and every take-back, oldest first: who (with the Neptun code), how many points, how they were given (passport scanned, live check-in code, printed slip, imported list, ...), by whom, and the reason of a take-back (Task #178, `App\Services\EventPointsHistory`). Nothing changes. |
| Take back points | events that still give points | One student loses the points of one award; see below. |
| Put on hold | published events | The event is frozen and students no longer see it. Applications are kept. |
| Cancel event | drafts, published events, events on hold | The event will not take place. The points it already gave stay. |
| Remove | every event that is not removed yet | The event is gone for everybody and every point it gave is taken back. |

## Removing an event

- The event gets the status `removed`. Who removed it, when and why is kept on the event itself (`removed_by_id`, `removed_at`, `removal_reason`), as for a cancelled one.
- Every credit the event gave is reversed by a **new** ledger row that points back at the credit (`reversal_of_id`): the same student, event, semester, category and source, negative points, and the reason. No ledger row is changed or deleted. A credit that was already reversed by hand is left alone.
- It is all or nothing, in one transaction. A credit that belongs to a closed semester cannot be reversed (`PointLedger::reverse`), so the whole removal is refused and nothing changes. The page then says "Nothing was changed".
- Totals and leaderboards drop at once: the new ledger rows clear the cached totals of the student and of the areas above the event.
- The event row, its applications, its QR codes and its ledger rows stay. The database refuses to delete an event that has them, which is why removing marks the event instead of deleting it.
- Once the removal has locked the event, no credit can be written for it: `PointLedger::write` looks at the status again after taking the same lock, so a scan that started a moment earlier is refused.
- Removing is final. No screen brings the event back, and the migration that adds the status cannot be rolled back while an event is removed.

## Taking back one student's points (Task #170)

For a wrong credit, without removing the whole event. The dialog lists the awards that can still be taken back (`PointLedger::reversibleCredits`): not taken back yet and not from a closed semester, oldest first, each as "name (Neptun code), points on date". The admin picks one and gives a reason.

- `PointLedger::reverse` writes the reversal: a **new** ledger row pointing back at the award (`reversal_of_id`), negative points, the admin as `credited_by_id` and the reason in `reversal_reason`. The award itself is not changed.
- The badge the award brought goes too (`BadgeAwards::revokeForReversedCredit`). The event, its status and every other student's points stay.
- An award is never taken back twice: the database refuses a second reversal of the same award, and an award taken back while the dialog was open is no longer offered.
- The student is not told by a message; their points history shows the award and its reversal.

## Gone for everybody

A removed event is hidden everywhere: the event catalog, the topic explorer, "Organized by me" with its tabs and counts, the student's applications, the student home, and the event page itself, which is "not found" for the organizer too. `EventPolicy::before()` refuses every ability on it, so it cannot be edited, held, restored, cancelled, applied to, scanned or credited. The moderation page is the only place that lists it.

A student's points history still shows the credit and its reversal, as a correction, because the ledger is never edited.

An area that ever had an event cannot be deleted, a removed event included, because the event keeps its row. A removed event no longer blocks moving an area or counts as a live event when an area is archived.

## Who is told

| Action | Students | Organizer who made the event |
| --- | --- | --- |
| Hold, cancel | those with an open application (pending, accepted or on the waiting list) | with the reason |
| Remove | the same, and every student whose points were taken back, with the number of points | with the reason |

Withdrawn and rejected applications are not told. A person gets one message, even if they applied and also got points. The message is an email and an entry on the Notifications page, and both say the same (`App\Notifications\EventModeratedNotification`).

## Audit log

Each action writes one row to `topic_audit_events`:

| Action | Subject | Before | After |
| --- | --- | --- | --- |
| `event.held` | the event, in the area that runs it | status | event title, new status, reason |
| `event.cancelled` | the same | status | the same |
| `event.removed` | the same | status | the same, and `credits_reversed` and `points_reversed` |

## Known limits

- Putting an event on hold is the same hold an organizer can put on: the organizer can restore it. To keep an event off, cancel or remove it.
- Points from before the last "Reset all points" are reversed too, so the ledger stays whole, but the student is not told about them: they no longer counted.
- The count of active events on the dashboard is Task #123.

Tests: `tests/Feature/Admin/EventModerationTest.php` and `tests/Feature/Events/EventRemovedMigrationTest.php`.
