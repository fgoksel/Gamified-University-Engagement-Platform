# Error pages (Task #142)

When something goes wrong, a person sees a page of the application, in plain words, with a way back.
Laravel's grey default pages are gone.

## What people see

| Status | Page | Tone | Buttons |
|---|---|---|---|
| 404 | We can't find that page | blue | Log in, or Go to Home when signed in |
| 403 | You can't open this page | amber | the same |
| 429 | Too many attempts | amber | the same, and Try again |
| 500 | Something went wrong on our side | red | the same, and Try again |
| 503 | We'll be back soon (maintenance) | amber | the same, and Try again |
| any other | Something went wrong | amber | the same |

The pattern is the one of an empty state (Sprint 5, U22): a picture from lucide, one sentence, one
action. The tones are the status colours of U20: blue for "not here", amber for "wait or ask", red
for "our fault", each with an icon and an AA contrast, in light and dark.

No technical text ever shows: no exception name, no file, no query. With `APP_DEBUG=true` Laravel
still shows its debug page for a failure (500) so developers see the cause; the 404, 403 and 503
pages are the same everywhere.

## A session that ran out

A form sent after the session ended is not an error page. The person lands on **Log in** with the
message "Your session ended, so we closed it to keep your account safe", and after signing in they
are back on the page they came from. Two rules in `bootstrap/app.php` give that:

- **The sign-in check.** In a browser the form's token still passes (the form comes from this site),
  so what stops the form is `auth`. A form, that is any request but GET, that `auth` turns away gets
  the message. A page visit keeps the plain redirect to Log in: there the person just was not signed in.
- **The token check (419).** A form whose token does not fit (an old page, or a form on another site)
  gets the same message. Someone still signed in by "Keep me signed in" goes back to the page with
  "The page was open for too long. Please try again."

Only an address of this application is remembered as the place to come back to. The address a form
came from is the `Referer`, and a form on another site sets it too, so it is ignored unless it is
ours (the host must match exactly, `https://our-host.evil.example/` does not): the person then lands
on Home after signing in. The admin panel keeps its own redirect to its own Log in page.

Requests that expect JSON (the QR scanner) keep the 419 and the 401 and get JSON.

## Where it lives

- `resources/views/errors/layout.blade.php`: the frame. It stands on its own: no Vite, no Inertia,
  no database, because an error can come from a missing build or a broken database, and the page that
  explains it must not fail for the same reason. The colours are the tokens of `resources/css/app.css`;
  the person's choice of light, dark or the device's setting is read from `localStorage` like
  `stores/theme.js` does.
- `404`, `403`, `429`, `500`, `503`, `minimal` (and `4xx` and `5xx`, which Laravel looks for when a
  status has no page of its own): each gives a status, a tone, a title, a text and its lucide icon.
- `routes/web.php`: a route for any address that does not exist, for every method. It goes through the
  web middleware, so the 404 page speaks the person's language and knows whether they are signed in.
  A form sent to a missing address gets the 404, not "page expired".
- `bootstrap/app.php`: the 419 rule, and the answer to a visit made by Inertia. Inertia would show an
  error page in a pop-up over the page; instead it is asked to load the address itself.
- `lang/en.json` and `lang/hu.json`: the texts, under `errors.page.*`, `errors.session_expired` and
  `errors.page_expired_try_again`.

A 403 on a page other than the home page still goes **Home with a message** (UC-1.2, UC-2.2): that rule
was agreed before and is unchanged. The 403 page is what shows when the home page itself refuses.

## Adding a page

Copy `404.blade.php`, give it a status, a tone (`info`, `warning` or `danger`), two texts in both
language files and the shapes of a lucide icon (the `node` list of the icon in `@lucide/vue`, written
as SVG). Add its title and text to the list in `tests/Feature/ErrorPagesTest.php`.

## Looking at them

```powershell
docker compose exec app php artisan down      # the 503 page
docker compose exec app php artisan up
```

For a 404, open any address that is not there, for example `/nothing-here`. For a 500, make a route
throw on purpose in a scratch file and set `APP_DEBUG=false`.

## Tests

`tests/Feature/ErrorPagesTest.php`: each page and its words, no details of a failure, the language and
the way home of a signed-in person, light and dark, JSON left alone, the 419 rule both ways, the
sign-in check with its message (also for a form sent the way the browser sends it), that no address of
another site is ever remembered, and the answer to a visit made by Inertia.
