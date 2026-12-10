# Sprint 5 demo script

The Sprint 5 demo shows the same Sprint 4 demo data through the new screens: a student's next step on Home, an organiser's Today, area admins who invite people with a role, and one person who is both a student and an organiser. It takes about 15 minutes and needs two browser windows and a phone.

`tests/Feature/Sprint5/Sprint5DemoWalkthroughTest.php` follows this script on the real demo data, one test per step. Run it before presenting:

```bash
php artisan test tests/Feature/Sprint5/Sprint5DemoWalkthroughTest.php
```

## Before the demo

Seed shortly before: the Indexing Lab runs for two hours from the moment the data is seeded, and the fair booths for four.

```bash
docker compose up -d
docker compose exec app composer install
docker compose exec vite npm run build        # node_modules lives in the vite container's own volume
docker compose stop vite
docker compose exec app rm -f public/hot      # while it exists, Laravel loads pages from the Vite dev server
docker compose exec app php artisan migrate:fresh --seed     # empties the database first
docker compose exec app php artisan db:seed --class=Sprint5DemoSeeder   # runs the Sprint 2 to 4 data first
```

Seed again after every rehearsal: step 4 gives Anna a new role, and the Indexing Lab runs only for two hours after seeding.

- The `scheduler` container must run: reminders, course challenges and the System health card depend on it.
- The phone scan needs the https address of `docs/demo-over-https.md`. Passkeys work only on https or localhost, and only at the address in `APP_URL`.
- Sign in once as the system admin (`ADMIN_EMAIL` and `ADMIN_PASSWORD` in `.env`) and choose a new password.
- Leave every switch on the admin panel's Optional features page off: P2 to P6 wait for the professor.
- Open two browser windows (one normal, one private) and have the phone ready.

## The cast

Every demo account uses the password `password`. Nobody has an account type any more: what each person sees comes from their roles.

| Account | Name | Role |
| --- | --- | --- |
| `sprint4.olga@example.test` | Olga Fodor | Area admin of Demo University, the top area |
| `sprint4.rita@example.test` | Rita Major | Area admin of the Databases course |
| `sprint2.anna@example.test` | Anna Nagy (ANNA01) | Event student on Databases |
| `sprint2.ivan@example.test` | Ivan Kovács | Event organiser on the Faculty of Informatics |
| The system admin | from `.env` | Maintains the whole system in the admin panel |
| A guest | signed out | Watches the hall screen at `/hall` |

`Sprint5DemoSeeder` (#176) adds six more people for step 4, all with the password `password`: Péter, Dóra, Gábor, Kata, Judit and László, with addresses `sprint5.<first name>@example.test` (no accents).

## Before and after

The Sprint 5 UX Plan of 26 November holds a screenshot of every screen as it was in Sprint 4; show it next to the live screen.

| Screen | Sprint 4 | Sprint 5 | UX Plan |
| --- | --- | --- | --- |
| Log in | A plain card; signed out after 2 hours | Says what students get, shows the hall screen's top three, Keep me signed in, Log in with a passkey | U4, U23, U28 |
| Student Home | Totals and category tiles first; the running event below the first phone screen | A Now card with the one next step, the next badge, an optional semester goal | U1, U13, U26 |
| All events on a phone | Filters fill the first screen | Events first, quick chips, compact cards | U5 |
| Event page | The date twice, data-model words, the button at the bottom | The date once, a reward row, Add to calendar, Open in maps | U9, U17 |
| My events | Large cards of labelled fields | A timeline: Today, This week, Later, Past | U6 |
| Passport after a scan | Nothing changes on the student's phone | A success card with the points | U7 |
| Leaderboards | Shows the gap | Names the event that closes it; Where am I as cards | U14 |
| Organiser Home | The leaderboard list | Today: today's events with Start check-in, waiting applicants, drafts | U2 |
| Organized by me | Eight equal buttons per event | One main action, the rest under More, Duplicate | U3, U8 |
| Applicants | A cramped table | Checked-in column, CSV export, E-mail the accepted students, cards on phones | U19 |
| Hall screen | A plain table | Made for a TV: podium, medals, badge icons, next events with a QR code | U15 |
| Admin panel | Faculties, Subject areas and Areas side by side; Organizers and Students | Grouped menu, one People page, Semesters, System health | U29 |
| Language | English only | English and Hungarian, switched on Log in and in Profile | U10 |

## The script

### 1. The front door (guest, about 1 minute)

1. In the private window, open the login page signed out: it says what students get and shows the hall screen's top three.
2. Switch the language to Hungarian and back. Open `/hall`: the TV layout with the podium and medals, Neptun codes only.

### 2. A student's next step (Anna, about 3 minutes)

1. Sign in as **Anna** with Keep me signed in ticked. Home opens with the Now card: the Indexing Lab is happening now. Once Rita opens check-in in step 3, the card turns into a Scan button.
2. Open *Events* on the phone layout: events first, quick chips, compact cards. Open *Indexing Lab*: the date once, the reward row, Add to calendar, Open in maps.
3. Open *My events*: the timeline, today's event at the top.

### 3. Check-in and the reward on the student's own phone (Rita and Anna, about 3 minutes)

1. Sign in as **Rita**. Her Home is *Today*: the Indexing Lab with its check-in, and the applicants waiting on the Database Design Hackathon. Show the live attendance QR.
2. On the **phone**, over the https address, Anna opens *Scan* and scans it: a success screen with the points.
3. Anna's *Leaderboards*: her place, and the event that would close the gap to the next one.
4. Back as Rita, open the Indexing Lab's *Applicants*: Anna is ticked as checked in; download the CSV.

### 4. One person, a student and an organiser (Olga and Anna, about 3 minutes)

This is the heart of the accounts and roles work (P7): what a person sees comes from their roles, not from an account type.

1. Sign in as **Olga**. *Areas → Demo University → Faculty of Informatics → Web Development → Access → Invite a person*. Type Anna's e-mail, choose the role *Organiser*, *Send invitation*: Anna already has an account, so she gets the role and a notification instead of an invitation.
2. Sign in as **Anna** again: her menu now has *Today* and her organised events next to her student pages. She still earns points on Databases, where she is a student.
3. Show the "Takes part in its own events" box on *Areas → Roles*. Only the system admin edits a shared role, so as Olga open it through *Make a copy* (the copy keeps the box as it is) and close it without saving. Name the roles exactly: *Team captain* has it ticked; *Student tutor, no points from its course* has it unticked; the ready-made *Student tutor* keeps it ticked until the professor answers P8 (D04).

**The people of the design (#176).** Sign in as each one to show how one rule covers every case:

| Person | Account | Roles | What the demo shows |
| --- | --- | --- | --- |
| Péter Lakatos, lecturer | `sprint5.peter@example.test` | Organiser on Databases | Today and his organised events; no student pages |
| Dóra Szabó (DORA01), PhD student | `sprint5.dora@example.test` | Student on the Doctoral School, Organiser on Web Development | Both menus with one account |
| Gábor Tóth (GABO01), student tutor | `sprint5.gabor@example.test` | Student and "Student tutor, no points from its course" on Databases | His draft *SQL practice hour* waits for an organiser; he cannot apply to Databases events |
| Kata Molnár (KATA01), team captain | `sprint5.kata@example.test` | Student and Team captain on Athletics Club | Runs *Team training* and has applied to it herself |
| Judit Varga, office member | `sprint5.judit@example.test` | Faculty office on the Faculty of Informatics | Runs the faculty's events without being a teacher |
| László Horváth, faculty area admin | `sprint5.laszlo@example.test` | Area admin on the Faculty of Sport, given by Olga | Invites people into the faculty and its club |

### 5. Creating an event the easy way (Ivan, about 2 minutes)

1. Sign in as **Ivan**. *Organized by me*: each card has one main action and the rest under *More*.
2. *Duplicate* the SQL Joins Workshop: the form fills sensible defaults and shows a live preview of the student's card. Leave the page half-typed: it asks before leaving.

### 6. The system admin only maintains (system admin, about 2 minutes)

1. Sign in to the admin panel. The menu is grouped; the dashboard's figures open the pages they count; System health shows the queue and the scheduler.
2. Open *People*: every account and where it holds roles, in one page. Open *Semesters* and *Optional features*: P2 to P6 are switched off until the professor answers.
3. Open any event's page in the app from the panel: the system admin sees every event and can moderate it.

## Known limits

If asked, say plainly:

- **Hungarian** is a machine draft; a native speaker still has to read it.
- **Web push** is not built; the bell and e-mails carry the reminders.
- **The usability test** has a ready kit but has not been run with participants yet.
- **Leaderboards** count everyone who earns points anywhere and has points on the board; the stricter per-area rule is a question for the professor.
