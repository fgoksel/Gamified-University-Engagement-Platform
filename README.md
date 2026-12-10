# Gamified University Engagement Platform

Laravel 13 + Inertia 3 + Vue 3 + Tailwind CSS 4, running in Docker.

## Requirements

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (includes Docker Compose)
- Git

You don't need PHP, Composer or Node installed on your machine. Everything runs inside the containers.

## Quick start: from a clone to a running app with demo data

About 15 minutes the first time, most of it Docker downloading images. Written for a clean machine; if a
step does not match what you see, fix this page in your first pull request.

**1. Get the code.** `dev` is the branch the team works from, and the one a clone starts on.

```bash
git clone https://github.com/fgoksel/Gamified-University-Engagement-Platform.git
cd Gamified-University-Engagement-Platform
```

**2. Create your environment file.** Nothing to edit: the defaults match the containers
(`APP_URL=http://localhost:8081`).

```bash
cp .env.example .env
```

On Windows PowerShell use `copy .env.example .env`.

**3. Build and start everything.**

```bash
docker compose up -d --build
docker compose ps
```

You should see eight containers `Up`: `gup-app`, `gup-queue`, `gup-scheduler`, `gup-nginx`, `gup-vite`,
`gup-mysql` (`healthy`), `gup-redis` and `gup-mailpit`. The `vite` container installs the JavaScript
packages itself on every start; the first time it takes a minute or two.

**4. Install the PHP packages, make the key and the tables.**

```bash
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

`migrate` prints `INFO  Running migrations.` and one `DONE` line for each migration. Run it again and it says
`Nothing to migrate.`

**5. Fill the database: first what every installation needs, then the demo data.**

```bash
docker compose exec app php artisan db:seed
docker compose exec app php artisan db:seed --class=Sprint4DemoSeeder
```

The first command adds the system admin, the permissions, the ready-made roles (Area admin, Organiser,
Student, Student tutor) and the starting data (a semester, faculties, tags), one `DONE` line each. The second builds the demo
University and ends with `Sprint 4 demo data created. New accounts (password "password")`. It runs the Sprint 2
and Sprint 3 demo data first, so this one command gives all three. Running it again changes nothing, and it
refuses to run when `APP_ENV=production`. Two events run from the moment you seed (the *Indexing Lab* for two
hours, the two fair booths for four), so seed shortly before a demo.

**6. Open the site.** <http://localhost:8081> should show the **Log in** page. If it shows a Vite manifest
error, the `vite` container is still installing: wait, or follow `docker compose logs -f vite`.

**7. Sign in.** Every demo account has the password `password`.

| Sign in as | Is | Good for |
| --- | --- | --- |
| `admin@example.com` | System admin | The admin panel at <http://localhost:8081/admin>. The seeded password is temporary: you choose a new one the first time. |
| `sprint4.olga@example.test` | Olga Fodor, area admin of the top area, **Demo University** | Areas, the Access tab (invite and import people), categories and tags, leaderboards |
| `sprint4.rita@example.test` | Rita Major, area admin of **Databases** | A course's people and leaderboards |
| `sprint4.tamas@example.test` | Tamás Bíró, area admin of **Web Development**, who leaves | The handover: the system admin gives the area to `sprint4.zsofia@example.test`, who has no role yet (`docs/sprint4-demo.md`, step 8) |
| `sprint2.ivan@example.test` | Ivan Kovács, organiser in the **Faculty of Informatics** | Today, Organized by me, a new event, applicants, check-in with the live QR code |
| `sprint2.sara@example.test` | Sara Szabó, organiser in the **Faculty of Sport** | The same, in a second branch |
| `sprint3.greta@example.test` | Gréta Fehér, organiser of the **University Fair** | The two booths below the fair, points by import, a leaderboard for a booth |
| `sprint2.anna@example.test` | Anna Nagy (`ANNA01`), student on **Databases** | A student's Home, applying, the QR passport, scanning, leaderboards |
| `sprint3.hanna@example.test` | Hanna Lakatos (`HANN01`), student at the Robotics booth and the fair | A student of an area below the fair (`docs/sprint3-demo.md`) |
| `sprint4.otto@example.test` | Ottó Vass (`OTTO01`), student on **Web Development** | A student on the course whose area admin leaves |

The other students are `sprint2.bence`, `sprint2.csilla`, `sprint2.dani`, `sprint2.eszter`, `sprint2.erik`,
`sprint2.fanni`, `sprint3.imre`, `sprint3.julia`, `sprint3.karoly`, `sprint3.lili`, `sprint3.marton` and
`sprint3.nora`, each followed by `@example.test`. The click-by-click scripts are
[`docs/sprint2-demo.md`](docs/sprint2-demo.md), [`docs/sprint3-demo.md`](docs/sprint3-demo.md) and
[`docs/sprint4-demo.md`](docs/sprint4-demo.md). Sign in at <http://localhost:8081>, **not** `127.0.0.1`: passkeys
only work at the address in `APP_URL`.

**8. See the emails.** Invitations, reminders and password links are queued, and the `queue` container sends
them to Mailpit at <http://localhost:8025>. To try an invitation: sign in as Olga, open **Areas**, the **Access**
tab, **Invite a person**, then open the setup link in Mailpit.

## Every day: pull the new code

```bash
git switch dev
git pull origin dev
docker compose exec app composer install
docker compose exec app php artisan migrate
docker compose restart queue
```

- `composer install` is quick when nothing changed. `migrate` says `Nothing to migrate.` when your database is
  up to date.
- **Restart the queue worker every time you pull PHP.** It keeps the old code in memory, so a new job or
  notification does nothing, or fails, until it is restarted.
- If `package.json` changed, run `docker compose restart vite`: it installs the new packages on start.
- If the page shows old texts or routes: `docker compose exec app php artisan optimize:clear`.
- If you rebuilt an image (`docker compose up -d --build`), recreate the web server too:
  `docker compose up -d --force-recreate --no-deps webserver`.

## Everyday use

| What | Command |
| --- | --- |
| Start everything | `docker compose up -d` |
| Stop everything | `docker compose down` |
| Run migrations | `docker compose exec app php artisan migrate` |
| Run tests | `docker compose exec app php artisan test` |
| Any artisan command | `docker compose exec app php artisan <command>` |
| Follow Vite logs | `docker compose logs -f vite` |
| Send a test email | `docker compose exec app php artisan mail:test you@example.com` |
| Follow queue worker logs | `docker compose logs -f queue` |
| See the scheduled commands | `docker compose exec app php artisan schedule:list` |

## Services

| Service | URL / port | Notes |
| --- | --- | --- |
| App (nginx) | http://localhost:8081 | The site |
| Vite dev server | http://localhost:5173 | Hot reload for Vue / CSS |
| Mailpit | http://localhost:8025 | Catches all outgoing email |
| Queue worker | internal only | Sends queued jobs such as invitation emails |
| Scheduler | internal only | Runs scheduled commands every minute, such as marking ended events Completed. On a server without Docker, have cron run `php artisan schedule:run` every minute |
| MySQL | `localhost:3307` | Database `gup`, user `gup_user`, password `secret` |
| Redis | internal only | Host `redis` inside the Docker network |
| Tunnel (demos only) | started on request | `docker compose --profile demo up -d tunnel` gives a phone an https address, see [docs/demo-over-https.md](docs/demo-over-https.md) |

The passwords above are for local development only. Never reuse them on a server.

## Checks before a pull request

These are the checks CI runs. Run them yourself first:

```bash
docker compose exec app ./vendor/bin/pint --test       # PHP style; without --test it fixes the files
docker compose exec vite npm run lint                  # ESLint
docker compose exec vite npm run format:check          # Prettier; `npm run format` fixes the files
docker compose exec app php artisan test               # all tests
```

- The tests use an in-memory SQLite database (`phpunit.xml`), so they never touch your MySQL data. Run one file
  with `php artisan test tests/Feature/NavigationTest.php`, or one test with `--filter="a part of its name"`.
- CI also runs the migrations on MySQL: fresh, rolled back and run again.
- Every text a person reads goes into `lang/en.json` (and `lang/hu.json`) and is asked for with `__('area.key')` in
  PHP, `$t('area.key')` in a Vue template or `t('area.key')` in a script; `php artisan lang:sort` puts the keys in order. Tests fail on a typed text
  (`docs/translations.md`).
- Colours, buttons and the look of a screen follow [docs/design-system.md](docs/design-system.md).

## Branches and pull requests

- **`dev` is the shared branch.** Work happens on a branch and reaches `dev` through a pull request.
- **One task, one branch**, started from an up to date `dev`, named `feature/<what>-task-<number>`:

  ```bash
  git switch dev
  git pull origin dev
  git switch -c feature/error-pages-task-142
  ```

- **Commit** in small steps. The message is a plain sentence that starts with the task:
  `Task #142: error pages of the application, in plain words, with a way back`.
- **Push and open the pull request** into `dev`:

  ```bash
  git push -u origin feature/error-pages-task-142
  ```

  The title is the task and what it does. The description says what changed, how you checked it, and what to
  look at by hand.
- **CI must be green.** On this repository the CI workflow does not always start by itself (Task #124). Start it
  on your branch by hand: GitHub, **Actions**, **CI**, **Run workflow**, choose your branch.
- **A teammate reads the pull request.** Answer what they point out with new commits on the same branch.
- **After the merge**, delete the branch, then `git switch dev` and `git pull origin dev`.

## Areas (the abstract area tree)

**Areas** is a generic tree that people organise themselves, with reusable roles that are given in an area and
apply to everything below it. There is no required faculty, course or other level, and a fresh installation starts with
no areas and no organisational roles. Architecture, the migration mapping from the old faculty tree, the rules and what
is deferred are in [docs/topic-tree.md](docs/topic-tree.md).

- The explorer is at http://localhost:8081/topics (System Admins also find **Areas** and **Area roles** in the admin panel).
  System Admins appoint, remove and replace System Admins on **System admins** in the admin panel.
- The nesting limit is `TOPICS_MAX_DEPTH` (default 32).
- **Demo data (optional, never part of the normal seeders):** to try the explorer with example topics, roles and accounts

  ```bash
  docker compose exec app php artisan db:seed --class=TopicDemoSeeder
  ```

  It creates two unrelated roots with a few nested levels, four example roles and five example accounts
  (`demo.lead@example.test`, `demo.delegate@example.test`, `demo.contributor@example.test`, `demo.reader@example.test`,
  `demo.programmer@example.test`, password `password`). Running it again changes nothing, and it refuses to run when
  `APP_ENV=production`. The role and topic names are examples; none of them is special.
- **Sprint 2 demo data (optional, never part of the normal seeders):** two branches with their own organisers and
  students, and events in every state (one running right now), for the events, applications, attendance and points demo

  ```bash
  docker compose exec app php artisan db:seed --class=Sprint2DemoSeeder
  ```

  The accounts are `sprint2.<name>@example.test` with password `password`; the script for the demo is in
  [`docs/sprint2-demo.md`](docs/sprint2-demo.md). Event times are relative to when it runs, so seed shortly before the
  demo. Like the topic demo, running it again changes nothing and it refuses to run when `APP_ENV=production`.
- **Presentation data (optional, never part of the normal seeders):** the Sprint 2 and Sprint 3 demo data plus a University
  root with its own area admin, an area admin on each course, a leaderboard for every demo student and a handover to show

  ```bash
  docker compose exec app php artisan db:seed --class=Sprint4DemoSeeder
  ```

  The new accounts are `sprint4.<name>@example.test` with password `password`; the script for the final presentation is in
  [`docs/sprint4-demo.md`](docs/sprint4-demo.md). Seed shortly before the presentation: two events run from that moment.
- Upgrading an existing database: `php artisan migrate` copies the old faculty tree into topics (ids are kept, the old
  tables stay untouched). See "Migration and compatibility" in the document above before upgrading a database that matters,
  and take a backup first.

## Bringing people into an area

People are added on each area's **Access** tab in the app (Tasks #104, #173, #176), by anyone with
*Invite and import people* there:

- **Invite a person**: one person, with a role on the area (and ticked areas above).
- **Import a file**: a CSV with a `Neptun Code` column, and the role to give. With `Full Name` and `Email`
  too, a code without an account gets an invited account and one setup e-mail. With a `Course Code`
  column, each row goes to the area below that has this code, so the Neptun course export of a whole
  faculty fits in one file (it replaces the admin panel's old *Faculties → Courses → Import Enrolments*,
  retired in Task #173). People who already have an account get the role and a message in the app.

## Production: HTTPS and security headers

Locally the site runs on plain HTTP (http://localhost:8081). In production Nginx ends the TLS connection
(Technical Specification 5.2.1, 8.2):

- every request on port 80 is redirected to HTTPS (301)
- `Strict-Transport-Security` (HSTS), `X-Frame-Options` and `X-Content-Type-Options` are sent with every response
  (the last two also locally)
- only TLS 1.2 and 1.3 are allowed
- with `APP_ENV=production` the session cookie is `Secure`; set `APP_URL` to the `https://` address

```bash
# 1. Put the certificate chain and private key here (the folder is ignored by git)
#    docker/nginx/certs/fullchain.pem
#    docker/nginx/certs/privkey.pem

# 2. Start the web server with the production file on top of the normal one
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d webserver
```

## Testing on a phone (https)

Phones only give the camera to https pages, so a phone on the laptop's plain http address cannot scan.
`docs/demo-over-https.md` shows how to get a free https address for any demo in three commands.

## Data protection

`docs/data-protection.md` says what personal data the platform holds, what keeps it out of the logs
(Task #62, Technical Specification 8.6) and what to set on a server (`APP_DEBUG=false`, a log that rotates).

## Troubleshooting

- **Page shows a Vite manifest error:** the `vite` container isn't running. Check it with `docker compose logs vite`.
- **Migrations fail with "connection refused":** MySQL is still starting. Wait a few seconds and try again.
- **Changed the Dockerfile:** rebuild with `docker compose up -d --build`, then recreate the web server with `docker compose up -d --force-recreate --no-deps webserver`. nginx keeps the address of the old `app` container and answers `502 Bad Gateway` until it is recreated.
- **Emails don't arrive in Mailpit:** check the worker with `docker compose logs queue`. After pulling new PHP code, restart it with `docker compose restart queue`, because the worker keeps the old code in memory.
- **Emails end up in `storage/logs/laravel.log` instead of Mailpit:** if `.env` has `MAIL_MAILER=log` or `MAIL_PORT=2525`, copy the `MAIL_` block from `.env.example` and run `docker compose restart  queue`.
- **Passkey sign-in or adding a passkey fails:** open the site at `http://localhost:8081`, the address in `APP_URL`, not
  `127.0.0.1`. Passkeys work only on https or localhost, and only at that address.
- **A port is already in use (8081, 8025, 3307 or 5173):** stop what uses it, or change the left number of the
  port in `docker-compose.yml` and, for 8081, `APP_URL` in `.env`.
- **The site worked and now shows "Something went wrong on our side":** that is the application's own error page.
  The cause is in `storage/logs/laravel.log` (`docker compose exec app tail -n 50 storage/logs/laravel.log`).
