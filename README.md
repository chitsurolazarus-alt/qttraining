# QT Training website + admin dashboard

Static HTML/CSS/JS site for QT Training (Pty) Ltd with a small PHP + MySQL
backend (`api/`) running on the domains.co.za cPanel hosting. No build step —
upload the files as-is. (The site originally used Supabase; it was moved off
Supabase in Nov 2026.)

## Project structure

```
index.html, about.html, courses.html, workshops.html, gallery.html,
news.html, events.html, contact.html    — public pages
admin/                                   — admin dashboard (noindex)
css/theme.css                            — light/dark design tokens
css/main.css                             — public site styles
css/admin.css                            — admin dashboard styles
js/supabase-client.js                    — data client: talks to /api (kept the old name + API shape)
api/                                     — PHP API: query.php, auth.php, upload.php, install.php, schema.sql
uploads/                                 — images uploaded from the admin dashboard
js/*.js                                  — per-page public site scripts
js/admin/*.js                            — admin auth guard + CRUD scripts
assets/logo/                             — processed logo variants, favicons
assets/images/ + assets/images/thumbs/   — content photos (from qttraining.zip)
```

## Backend (PHP + MySQL on cPanel)

- Database: `qttraini_website` (user `qttraini_webuser`) on the domains.co.za
  hosting for qttraining.co.za. Schema in `api/schema.sql` — same tables as
  before (`courses`, `workshops`, `news_posts`, `events`, `event_images`,
  `testimonials`, `gallery_images`, `enquiries`, `subscribers`,
  `site_settings`) plus `admin_users` and `login_attempts`.
- `api/query.php` — one whitelisted endpoint for reads/writes. Access rules
  replace Supabase RLS: visitors can read courses, workshops, gallery and
  *published* news/events/testimonials, and can only insert into
  `enquiries` (name/email/phone/message) and `subscribers` (email). The
  logged-in admin can read/write everything.
- `api/auth.php` — admin login/logout with PHP sessions (HttpOnly cookie),
  bcrypt password hashes, 5-failed-attempts-per-15-minutes lockout.
- `api/upload.php` — admin image uploads (JPG/PNG/WebP/GIF, max 10 MB) into
  `uploads/<folder>/`. `uploads/.htaccess` blocks scripts from running there.
- `api/config.php` holds the DB password. It is created by
  `api/install.php`, blocked from the web by `api/.htaccess`, and must never
  be committed (it's in `.gitignore`).

### First-time setup on the hosting

1. Upload everything to `public_html` (the qttraining.co.za document root).
2. Visit `https://qttraining.co.za/api/install.php`, enter the database
   password from domains.co.za and choose the admin password. It creates the
   tables + admin login, writes `config.php`, then locks itself.
3. Delete `api/install.php` afterwards (optional — it's locked anyway).

### How the site is served (go-live, Nov 2026)

The files live in `public_html/new/`. A block at the very top of
`public_html/.htaccess` ("BEGIN QT Training new website") serves that folder
at https://qttraining.co.za/ and forces https + non-www. `new/.htaccess`
sends anyone who opens `/new/...` to the clean address, 301-redirects the old
WordPress demo URLs (contact-us, about-us-3, blog, shop, product/...), and
serves `404.html` for unknown pages. The old WordPress files still sit in
`public_html` untouched but are no longer reachable; removing that block
switches back. Uploaded images that no post/event/gallery item uses any more
are deleted automatically (on admin login and after edits/deletes).

### Vacancies + newsletter emails (added Nov 2026)

- **Vacancies** (`admin/vacancies.html` → public `vacancies.html`): QT Training
  posts its own job openings. Unticked "Published" = draft awaiting approval.
  Vacancies past their closing date disappear from the site automatically.
  Applicants apply by email (no CVs are stored on the website).
- **Newsletter emails** (`api/notify.php`): when a news post or vacancy is
  saved as Published with "Email … to subscribers" ticked, every subscriber
  gets one branded email (sent once per item, via the hosting's mail server
  as `noreply@qttraining.co.za`, replies go to the Settings email or
  machel@qttraining.co.za). Every email has an unsubscribe link
  (`api/unsubscribe.php`) and one-click List-Unsubscribe headers.
- Older databases are upgraded automatically on first use (`ensure_schema()`
  in `api/bootstrap.php`; marker file `api/.schema-v2`).

## Logging into the admin dashboard

Go to `/admin/` and sign in with `machel@qttraining.co.za` and the password
chosen during install. No passwords are stored in this repo.

## Known follow-ups / open items

These were flagged during the build and still need a decision or asset
from the client before final launch:

1. **"Teamwork at the Workplace" audience ("for G12")** — meaning unclear.
   Currently described generically as "for entry-level teams" in the
   `workshops` table. Confirm with the client and update via the admin
   Workshops page.
2. **Contact details to reconfirm with the client**: the site uses
   "48 King Edward Drive, Lombard Building, Tzaneen, Limpopo" and
   015 307 2006 / 082 355 1517 as primary. Older documents also showed
   "48A King Edward Drive, Arbor Park" and other phone numbers
   (015 307 7791 / 076 417 4670 / 076 813 7053) — confirm which are still
   current.
3. **News = read-only feed, not email.** The News admin page publishes to
   `news_posts` only; it does not send emails to `subscribers`. If the
   client wants actual newsletter emails later, that needs a separate
   email-sending service integration — it hasn't been built here.
4. **Settings page** (`admin/settings.html`) currently stores contact
   details in the `site_settings` table for reference/future use, but the
   public site's footer and contact page still show fixed text. Wiring
   those to read live from `site_settings` is a small follow-up if the
   client wants to edit contact info without a redeploy.
5. **`event_images`** table exists (per spec, for an optional extra photo
   gallery per event) but has no admin UI yet — not built since it was
   marked optional. Add it later if the client wants multi-photo events.

Resolved since the last round: the founder's photo was found in
`assets/images/founder-machel-lombard.jpg` and is now wired into the
About page leadership section (processed to a ~1000px full + ~520px
thumb version, per spec).

## Running locally

Any static file server works, e.g.:

```
npx serve .
```

The API needs PHP 8+ and MySQL/MariaDB, e.g. `php -S 127.0.0.1:8080 -t .`
with a local database, then run `/api/install.php` once.

## Design system

Light/dark theme via CSS custom properties in `css/theme.css` (deep
navy primary, teal accent, gold reserved for highlights), toggled with
the sun/moon button in the header and remembered in `localStorage`. Used
consistently across both the public site and the admin dashboard. The
logo always sits on its own white chip in the nav (`.brand-chip`) so it
reads correctly in both themes and never clashes with the palette.

**Dark is the default** for first-time visitors (not just "whatever the
OS prefers") — the inline flash-prevention script in every page's
`<head>` sets `data-theme="dark"` unless `localStorage` already has an
explicit `light`/`dark` choice saved from a previous visit. Toggling the
theme still persists per-browser as before.

Three-tier colour system, matching the brief's own wording:
- **`--primary`** (navy) — nav/header/footer backgrounds, section
  headers, large dark panels. It's a genuinely dark navy in *both*
  themes here, so (unlike the previous two palette rounds) it can be
  used directly as a big background fill without a separate "always
  dark" token — though `--brand-fill` still exists as an alias for the
  handful of call sites that predate this palette.
- **`--accent`** (teal) — links, icons, secondary buttons, active nav
  states, most headings/labels that need to read clearly on a light or
  dark surface.
- **`--highlight`** (gold) — primary CTA buttons and key highlights
  *only*, kept deliberately rare so it stays attention-grabbing where
  it appears (main CTA buttons, the founder quote's accent bar).

Typography: **Poppins** (headings, `--font-heading`) + **Inter** (body,
`--font-body`), both loaded from Google Fonts on every page.

## Animation & interaction

All motion respects `prefers-reduced-motion`: a single global override
in `css/theme.css` collapses every transition/animation to near-zero
duration for anyone who has that OS setting on, rather than each
component needing its own reduced-motion branch. The JS-driven counters
in `js/animations.js` additionally jump straight to their final value
instead of counting up.

- **Scroll-reveal**: cards and grid items (`js/animations.js`) fade +
  slide up via IntersectionObserver as they enter the viewport, with a
  slight stagger so grid items don't all pop in at once.
- **Hero**: a slow Ken Burns-style zoom on the background image
  (`.hero-bg`, CSS keyframes) plus a fade/slide-in on the headline and
  CTAs on load.
- **Stat counters** on the homepage count up from 0 when scrolled into
  view (`data-counter` attributes + `js/animations.js`).
- **Cards and buttons**: hover lift (`translateY`) + shadow increase on
  cards; the gold CTA button gets a subtle scale + glow on hover.
- **Nav links**: an underline grows in from the left on hover/active
  (a `::after` pseudo-element scaled via `transform`, not just an
  instant border).
- **Theme toggle**: colour changes transition smoothly (`.3s ease` on
  background/text/border) rather than flashing instantly.
- **Admin dashboard**: each page's content area fades in on load, and
  list/table loading states show a small spinner (`.spinner`) instead
  of a blank flash.

## Admin dashboard shell

Multi-page (not a JS-routed SPA — acceptable per spec, simpler to keep
reliable with no build step). Every admin page:

- Redirects to `admin/index.html` on load if there's no active PHP
  session (`requireAuth()` in `js/admin/auth-guard.js`).
- Shows "Logged in as `<email>`" + a Log Out button in the sidebar
  footer, and the same email in the topbar.
- Groups the sidebar nav into **Content Management** (Courses,
  Workshops, News, Events, Testimonials, Gallery) and **Management**
  (Enquiries, Subscribers, Settings), under Dashboard.
- Collapses the sidebar behind a hamburger toggle below 900px, matching
  the public site's mobile nav pattern.

The Dashboard page shows stat cards (courses, workshops, published
news, upcoming events, testimonials, unread enquiries, subscribers) plus
"Latest Enquiries" and "Latest Subscribers" (last 5 each, linking to
their full list).

## Finding the admin login

There's no visible "Admin" link in the public nav or footer by design.
Each public page has a small, low-opacity "THE END" link fixed to the
bottom-right corner (`.hidden-admin-link` in `css/main.css`) that goes to
`/admin/`. It's a discoverability choice, not a security control — actual
protection is the PHP session login + server-side access rules, which apply regardless of whether the
link is easy to find.

## Credit

Every public page footer links "Created by L.C Digital Solution" to
https://www.lcdigitalsolution.co.za/, per the client agreement.
