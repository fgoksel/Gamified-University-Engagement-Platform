# Sprint 5: what changed

Sprint 5 built two things on top of `dev` at `77b91cc` (the end of Sprint 4):

- **Accounts, roles and admins** (`sprint5/Accounts_roles_and_admins.pdf`, 11 November): one system
  admin flag, everyone else described by their roles on areas, area admins who invite and import, and
  an admin panel only for the jobs of the whole system.
- **The UX plan** U1 to U30 (`sprint5/ux-ideas/index.html`), for the professor's brief "the best UI,
  not like Neptun".

Branch `feature/sprint5`: one commit per task or UX item and a few follow-ups, 56 on 9 December; 1,443 tests.

## Setting it up

- **New packages**: `laravel/passkeys` (composer) and `@laravel/passkeys` (npm). Run
  `composer install` and `npm install`.
- **Migrations**: `php artisan migrate`. On a database from before, the two migrations of Task #171
  turn the student and teacher account types into roles; the second one refuses, and changes nothing,
  while an active or invited student who already has points or a role holds no role with *Earn points*
  (`docs/topic-tree.md`, "No account types"). It keeps who had which type in `removed_account_types`,
  so rolling it back gives every account its type back.
- **Ready-made roles** on an existing database: `php artisan db:seed --class=ReadyMadeRolesSeeder`.
- **The scheduler must run** (the `scheduler` container): reminders every five minutes
  (`events:remind`), course challenges every hour (`challenges:check`), and the heartbeat the admin
  panel's System health card reads.
- **Passkeys** work only on https or localhost, and only at the address in `APP_URL` (for example
  `http://localhost:8081`, not `127.0.0.1`). Passkey requests are limited per browser session (30 a
  minute) with a wide cap per address (600 a minute), so a lecture hall behind one campus Wi-Fi address
  is not locked out (`config/passkeys.php`).
- **Demo data**: unchanged commands, `php artisan db:seed --class=Sprint4DemoSeeder`
  (`docs/sprint4-demo.md`). Nobody has an account type any more; the demo students earn points through
  the *Event student* role.

## Accounts, roles and admins

| Task | What | Read |
|---|---|---|
| #165 | The system admin opens every event's page in the app (N1) | `docs/topic-tree.md` |
| #166 | Ready-made roles: Area admin, Organiser, Student, Student tutor | `docs/topic-tree.md` |
| #167 | One top area: the tree starts at the University root | `docs/topic-tree.md` |
| #168 | No observer account; the hall screen needs no sign-in | `docs/topic-tree.md` |
| #169 | The admin panel and the app link to each other; one sign-in opens both | `docs/topic-tree.md` |
| #170 | Event moderation takes back one student's points | `docs/event-moderation.md` |
| #171 | *Earn points* replaces the student and teacher account types (P7), six commits | `docs/topic-tree.md` |
| #172 | A role's "takes part in its own events" box (P8) | `docs/topic-tree.md` |
| #173 | The importer chooses the role; the Neptun course import moves into the areas | `docs/topic-tree.md` |
| #174 | One People page in the admin panel; Organizers, Students and Subject areas retire | `docs/topic-tree.md` |
| #175 | Tags and tag requests next to the categories in the app | `docs/categories.md` |
| #176 | The *Invite people* power; people with an account are told when they get a role | `docs/topic-tree.md` |
| #177 | The Semesters page in the admin panel | `docs/topic-tree.md` |
| #178 | Event moderation finds events by date and points, and shows each event's points history | `docs/event-moderation.md` |
| #179 | Optional features: one switch per question to the professor | below |

## The UX plan

| Item | What | State |
|---|---|---|
| U1 | The Now card at the top of the student Home: the one next step | done |
| U2 | Today: an organiser's Home is the day's work | done |
| U3 | One main action per event card | done |
| U4 | Keep me signed in for 30 days; the app can be installed | done |
| U5 | Phone-first event list with quick filters | done |
| U6 | My events as a timeline | done |
| U7 | A clear success screen on the passport and after scanning | done |
| U8 | Event templates, a live preview of the student's card, plain labels; a half-typed new event asks before the page is left | done |
| U9 | Plain words, sentence case, verbs that name their object | done (`docs/translations.md`) |
| U10 | Hungarian | done, machine draft for a native speaker to read |
| U11 | Optimistic apply, pin and mark as read; an endless list of events | done; deferred props were left out (seven tests read Home's props from the first response) |
| U12 | Usability test before and after | the kit is ready (`docs/usability-test.md`); the team runs it |
| U13 | Badge gallery, the next badge on Home | done (`docs/badges.md`) |
| U14 | Leaderboards say how to close the gap; movement (P2); Where am I as cards | done |
| U15 | The hall screen made for a TV | done |
| U16 | Reminders a day and an hour before, a check-in alert, an e-mail switch per kind of message | done, except web push (below) |
| U17 | Add to calendar, a personal calendar feed, open in maps | done |
| U18 | Points import by pasting Neptun codes | done |
| U19 | Applicants as cards on phones, a checked-in column, CSV export, one e-mail to everyone with a place | done |
| U20 | Status colours with meaning (P1) | done (`docs/design-system.md`) |
| U21 | "Match my device" appearance | done |
| U22 | Empty states that teach the next step | done |
| U23 | The login page as a front door; first steps | done |
| U24 | Semester recap to save as an image (P4) | done, off until P4 |
| U25 | Activity summary to print (P4) | done, off until P4 |
| U26 | An optional semester goal with a progress ring | done |
| U27 | Course challenges (P5) | done, off until P5 |
| U28 | Passkeys | done |
| U29 | A tidy admin panel with a System health card; the dashboard's figures open the pages they count | done |
| U30 | Soft page changes; the clicked event title grows into the event page's heading | done |

## Waiting for the professor

| Question | Built as | Until the answer |
|---|---|---|
| P1 Status colours green, amber, red | U20 | On. If the answer is no, revert `14fd448`. |
| P2 Movement on boards | U14, U15 | Off: switch in the admin panel, *Optional features* |
| P3 New badges strip on the hall screen | U15 | Off: switch |
| P4 Semester recap and activity summary | U24, U25 | Off: switch |
| P5 Course challenges | U27 | Off: switch |
| P6 Reminders on by default | U16 | Off: switch. Reminders still reach the Notifications page; e-mail only for people who turn it on in Profile. |
| P7 *Earn points* instead of account types | Task #171 | On. If the answer is no, roll back its two migrations on each database (`docs/topic-tree.md`), then revert the six commits `941daed` to `a7802fd` together. |
| P8 May a student tutor take part in the events they help run | Task #172 | The box exists; the ready-made Student tutor keeps it ticked (D04). |

## Checked in a browser

On 9 December the throwaway copy with the demo data was checked in Chrome (Playwright with a virtual
passkey authenticator): adding a passkey in Profile and signing in with it, both from the e-mail
field's suggestion and with the "Log in with a passkey" button; the event title growing into the
event page's heading; Home, Events, My events, Leaderboards and Profile in Hungarian; an area admin's
Today and New event; and the system admin's dashboard and Profile in the app. No console errors,
apart from the 409 with which Inertia hands the system admin over to the admin panel after signing in.

## Known limits

- **Web push** (U16) is not built: it needs VAPID keys, a push package and https on the server. The
  bell with the unread count is on the phone's top bar, and e-mails go out.
- **Hungarian** is a machine draft (`docs/translations.md`).
- **The usability test** needs real participants (`docs/usability-test.md`).
- **Leaderboards** list everyone who earns points anywhere and has points on the board, as the
  student account type did. The PDF's stricter rule, *Earn points* on the board's area or below, would
  drop people who earned points in an area where they no longer hold the power; that is a decision for
  the team and the professor.
- **`laravel/passkeys` is still 0.x.** Its registration let a WebAuthn error through as a server
  error; `App\Support\StorePasskey` turns it into a refusal. Check this when the package is updated.
- **Teammates' open pull requests** #129 to #131 (basimj23) are not included. They touch the same
  files: #129 adds filters to the Organizers and Students pages that #174 retired, #130 changes
  `Applied.vue`, `Applicants.vue` and `EventTimeline.vue` that the UX work rewrote, and #131 changes
  texts in `lang/en.json` and Event moderation. The sentence-case sweep (U9) left #131's texts alone.
- `npm audit` reports nine advisories, all in development tools and all there before Sprint 5.
