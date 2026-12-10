# Translations (Task #95)

Every text a person reads comes from one dictionary, `lang/en.json`. It is never typed into a
screen. Laravel and Vue read the same file. Sprint 3 stays in English; Hungarian is added in a
later sprint by translating that file, with no screen rewritten.

## How a text is written

`lang/en.json` is a flat list: a key and its English text. A key says where the text is used,
in lowercase with dots (`auth.login.title`, `events.apply.again`, `admin.faculties.navigation`).
Keep the file sorted: `php artisan lang:sort` does it.

| Where | How |
|---|---|
| Laravel | `__('auth.login.failed')`, `__('mail.greeting', ['name' => $user->name])`, `trans_choice('notifications.feed.points.title', $points)` |
| Blade | `{{ __('admin.hall_screen.title') }}` |
| Admin panel (Filament) | `->label(__('admin.faculties.name'))`, `->title(__('admin.faculties.saved'))`. A property such as `$navigationLabel` is a method instead: `public static function getNavigationLabel(): string { return __('...'); }` |
| Vue template | `{{ $t('common.save') }}`, `:label="$t('auth.email_address')"`, `$tc('qr_print.count.slips', n)` |
| Vue script | `import { t, tc } from "../i18n.js"`, then `t('common.save')` (also for `defineOptions({ layout: { title: t('leaderboard.title') } })`) |
| A sentence with markup inside | `<Trans k="subject_areas.filtering_by"><template #title><strong>{{ title }}</strong></template></Trans>`, where the text is `Filtering by :title` |

- **Placeholders** are written `:name` (also `:Name` for a capital first letter and `:NAME`), and
  are filled the same way in PHP and in Vue.
- **Plural texts** give each form the numbers it is for:
  `{1} You received :count point|[0,*] You received :count points`. Every form starts with
  `{1}`, `[0,*]`, `[2,*]` and so on, so a language with other rules (Hungarian has none after a
  number) needs no code.
- **Write the key out in full.** `t('events.status.' + status)` is refused, because a search for
  `events.status.draft` would not find where it is used. Use a map or a condition with two full
  keys instead.
- **Do not glue a sentence together.** `$count.' students'` or `$name.' failed'` cannot be
  translated, because another language puts the words in another order. Put the whole sentence in
  the dictionary with placeholders: `:title failed`.
- **Do not type a text next to a key.** If the same English word appears twice, give each use its
  own key. Another language may need two words.

## Texts that Laravel asks for itself

Laravel's own pages ask for a few texts by their English words: the pages for an error (`Not Found`,
`Server Error`, ...) and the layout of an email (`Regards,`, `All rights reserved.`, the help under a
button). They sit in `lang/en.json` under that English text as the key, because Laravel looks them up
that way, and are listed in `TranslationsTest::FROM_LARAVEL`. The test fails when a new version of
Laravel asks for one that is missing.

## Names of the admins

Three names only, in the dictionary, the docs and the code comments (design "Accounts, roles and
admins", Names). Each kind of admin has one name, and no other word is used for it.

| Name | Who |
|---|---|
| system admin | Runs the whole system from the admin panel |
| area admin | Runs one area and everything below it |
| top area admin | The area admin of a top area, such as the University root |

Write them in lowercase inside a sentence ("Only a system admin can reset points."), and with a
capital at the start of a text.

## What is not in the dictionary

- User data: area names, event titles, names of people, the names of roles a system admin
  typed.
- The messages of a `LogicException`, `RuntimeException` and the like. They are for developers, and
  a person never reads them. Every other exception (`InvalidArgumentException`,
  `AuthorizationException`, ...) can reach a screen and uses the dictionary.
- Command-line tools (`app/Console`, `routes/console.php`): they are for developers.
- The headings and sample rows of the CSV files (`Full Name`, `Neptun Code`, ...). That is the file
  format the importers read, not text on a screen.
- Seeders, factories, migrations and config: they hold data. The upgrade of the old faculty tree
  (`LegacyTreeUpgrade`) writes ordinary role rows that a system admin can rename.
- SQL, validation rules, route names, HTTP headers, date patterns.

`HardCodedTextTest::NOT_INTERFACE_TEXT` lists every string that looks like text and is not, with
the reason. The test fails when a line on that list matches nothing any more.

## What checks it

- `npm run lint`: no text between tags or in `title`, `aria-label`, `label`, `placeholder`,
  `hint`, `alt` and similar attributes, no typed sentence in a script or expression, no text
  built around a value (`` `${n} of ${total}` ``), no one-word label (`cond ? "Open" : "Closed"`)
  and no raw value printed as text (`{{ event.status }}` shows the English word the server stores:
  map it to a text of the dictionary), in every file under `resources/js` (`eslint.config.js`).
- `tests/Feature/HardCodedTextTest.php`, three searches over every PHP file of `app/`,
  `bootstrap/` and `routes/` and every Blade view:
  1. a typed text where PHP hands a message to a person (`->with('error', ...)`, `abort(...)`, an
     email line, a refusal, a label of the admin panel, `ucfirst($status)`),
  2. any string that reads like text, wherever it is, unless it is on the list above,
  3. text or a text attribute (`title`, `alt`, `placeholder`, ...) in a Blade view.
- `tests/Feature/TranslationsTest.php`: every key a screen asks for exists, no text is left over
  in the file, a script that calls `t()` imports it, keys are written out in full, plural forms say
  which numbers they are for, `lang/en.json` is sorted, the texts Laravel asks for itself are in it,
  and the other language files have the same keys, `:placeholders` and plural forms as the English
  one.
- `tests/Feature/LocaleSwitchTest.php` and `tests/Feature/PseudoLocaleTest.php`: the test language
  below changes the messages, the emails with their layout, the pages for an error and the admin
  panel, and PHP and Vue make the same text of it.

## Looking at the screens in the test language

`qps` is a made-up language that Laravel and Vue build from the English texts while the app runs.
Every text comes out accented and in brackets: `Save` becomes `⟦Šáṽé⟧`. It covers the texts of
this project and also the messages of Laravel and of the admin panel, because they go through the
same translator. Set `APP_LOCALE=qps` in `.env` (and run `npm run build`, or keep `npm run dev`
running) and open the screens. **A text without brackets and accents is typed into the code**,
which is a bug to fix. Set `APP_LOCALE=en` to come back. No file belongs to this language, so there
is nothing to keep up to date.

## Hungarian (Sprint 5, U10)

`lang/hu.json` has every text of `lang/en.json`. It is a **machine draft**: a native speaker reads
it before it goes in front of students, and corrects it in place (the keys stay). How it is written:

- **Informal "te"** throughout, as the app talks to students ("Jelentkeztél", "A pontjaid"); the
  reviewer decides whether the admin panel should say "Ön" instead.
- **The same words every time**: terület (area), esemény (event), ranglista (leaderboard), pont,
  jelvény (badge), szerepkör (role), szervező (organiser), hallgató (student), rendszergazda (system
  admin), beléptetés (check-in), QR-útlevél (QR passport), szelvény (printed slip), aulakijelző
  (hall screen), azonosítókulcs (passkey), Pontgyűjtés (the Earn points power).
- **Column names of import files stay English** where the importer reads them: the area import
  wants `Neptun Code`, `Full Name`, `Email` and `Course Code`; the points import also takes
  `Neptun kód`, the heading of a Hungarian Neptun export, so its Hungarian texts name that one.
- **Placeholders and plural forms** are kept exactly; Hungarian keeps the noun singular after a
  number ("3 esemény"), so both forms of a plural text often read the same.

How a person gets it: they choose Magyar on Log in or in Profile (`users.locale`); a guest's choice
is kept in a cookie. The page carries `<html lang="hu">`, which is what Vue reads, and e-mails go in
the language of the person they are for.

Around the dictionary:

- **Dates.** PHP writes its dates with English patterns through `$date->localFormat('D j M Y, H:i')`
  (a Carbon macro, `AppServiceProvider`). `config/dates.php` gives each pattern its Hungarian order,
  so "Wed 9 Dec 2026, 14:05" becomes "2026. dec. 9. (sze) 14:05"; Carbon gives the names. A new
  pattern needs its line there. The browser formats its own dates with `hu-HU` (`i18n.js`).
- **Laravel's own messages** (validation, password reset, paging) are in `lang/hu/*.php`, for the
  rules the app checks without a message of its own; a missing line falls back to English.
- **The admin panel** brings its own Hungarian for its buttons and tables; its page texts are ours.
- **The Vue bundle** holds both dictionaries (about 35 kB more, gzipped). Loading only the page's
  language would need top-level `await` and a newer build target; not worth it for two languages.

To add a third language: copy `lang/en.json` to `lang/<code>.json` and translate the values, add the
code to `config('app.locales')`, add its date order to `config/dates.php` and its date locale to
`DATE_LOCALES` in `i18n.js`. `TranslationsTest` fails if the file lacks a text, has an extra one, or
loses a placeholder or a plural form.

## Words we use (Sprint 5, U9)

One word for each thing, the student's and the teacher's word, never the data model's. The same
word in every screen, e-mail and help text:

| Say | Not | Meaning |
|---|---|---|
| area | topic, node, subject area | A place in the tree: a faculty, a course, a club |
| role, power | capability, permission | What someone may do in an area; a role is a set of powers |
| system admin, area admin, top area admin | admin, super admin, topic admin | The three admins ("Accounts, roles and admins", Names; #131) |
| organiser | event manager | Someone who runs events |
| tag | topic tag | What an event is about; it brings its category |
| run by, who can join | managed from, audience | The area that runs an event, and whose students may apply |
| part of | path in the tree | The areas above an event or area |
| place | acceptance | "You have a place" when an application is accepted |
| check in | redeem, verify attendance | Confirming you came, with a QR code |
| pin | star, highlight | Keeping a leaderboard at the top of your list |
| invite, import a file | create account, bulk upload | Bringing people into an area |

Style:

- **Sentence case** for every label, button and heading: "Browse events", not "Browse Events".
  Names keep their capitals: Campus Engage, Neptun, Where am I?, All events, My events, the
  Notifications page. A CSV heading stays as the file has it ("Neptun Code"). The texts Laravel asks
  for itself keep their English words as they are (`TranslationsTest::FROM_LARAVEL`).
- **A button names its object**: "Undo my application", "Save template", "Send the request", never
  a bare "Undo" or "Submit" when the object is not obvious from the place.
- **Dates** are written by one helper that follows the app's language (PR #130); a range on one day
  says the day once ("Thursday 26 November 2026, 13:22–15:22").
