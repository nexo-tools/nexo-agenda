# Nexo Agenda

> Entry point for any AI/agent working on this project. Follows Alvaro's standards
> system (repo `alvaro`, alvarocdev.com). Keep this file up to date: persist here
> the important context that surfaces during work sessions. This is a **public,
> open source** repository — all documentation is in English and must never
> contain secrets, internal hostnames/paths, or personal/customer data.

## What this project is

Open source, self-hosted booking platform for service businesses (salons, clinics,
studios, consultants) — the "open source AgendaPro". Multi-business: any business
registers and gets a public booking page at `/{slug}` where clients book in seconds
with no account (guest flow + hashed magic link). Second product of the **Nexo**
family (sibling of Nexo Links). **State: in production** (live at
nexoagenda.alvarocdev.com) and public on GitHub.

Full product context lives in `docs/`: [SCOPE](docs/SCOPE.md) (value prop, domain
model, roadmap), [DECISIONS](docs/DECISIONS.md) (17+ decisions with rationale),
[BRAND](docs/BRAND.md), [WIREFRAMES](docs/WIREFRAMES.md).

## Stack

- **PHP 8.3+** (production runs 8.5), **Laravel 13**
- **Blade + Alpine.js 3 + Tailwind CSS 4** (Vite 8)
- **MySQL** in dev/prod (portable to any Laravel-supported DB)
- **Pest**, **Pint**, **Larastan** level 6
- `bacon/bacon-qr-code` for QR check-in. Zero external runtime requests (no CDNs,
  no Google Fonts; fonts self-hosted, system stack fallback)
- Hosting: **Hostinger shared hosting** (LiteSpeed). See [DEPLOYMENT.md](DEPLOYMENT.md).

## How to run

There is **no local PHP/Composer/artisan** on the dev machine — Composer runs via
Docker, and the app runs via Laravel Sail. Node is local (v20).

Since 2026-07-26 the stateful services (MySQL, Mailpit, phpMyAdmin) come from
the shared dev environment (`~/dev-environment`, compose project `nexo`):
MySQL on host port **3307** (db `nexoagenda`, user/pass `dev`/`dev`), Mailpit
SMTP 1025 / UI 8025, phpMyAdmin 8306. This repo's `compose.yaml` ships only
the app runtime (`APP_PORT=8101` / `VITE_PORT=5176` / `WWWUSER`/`WWWGROUP`
pinned in `.env`).

```bash
# Shared stateful services first
cd ~/dev-environment && docker compose up -d mysql mailpit

# Install PHP deps (no local PHP)
docker run --rm -v "$PWD":/app -w /app composer:latest install

# Boot the app runtime (app :8101)
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate

# Front-end (Node 20+ local)
npm install && npm run build

# Optional full demo business (demo@nexoagenda.test / password → /estudio-nexo)
./vendor/bin/sail artisan db:seed --class=DemoSeeder
```

App at http://localhost:8101. Local login for the older demo: `e2e@test.com` /
`password123` (Barberia Demo at `/barberia-demo`).

### Checks (must be green before every commit)

```bash
docker run --rm -v "$PWD":/app -w /app composer:latest sh -c \
  "vendor/bin/pint --test && vendor/bin/phpstan analyse --no-progress && vendor/bin/pest"
node scripts/generate-translations.mjs --check
npm run build
```

### Asset / i18n scripts (Node, local)

- `npm run build` — Vite build (outputs `public/build`, gitignored)
- `npm run brand` — regenerate favicons/OG/manifest from `resources/brand/isotype.svg`
- `npm run translations` — rebuild `lang/{en,pt}.json` from source `__()` strings

## Production

Live at **https://nexoagenda.alvarocdev.com** on Hostinger shared hosting.
The full, reproducible deploy guide is [DEPLOYMENT.md](DEPLOYMENT.md). Key facts:

- The subdomain document root is a **symlink to the app's `public/`** folder (the
  Laravel app lives outside the web root), mirroring the sibling Nexo Links deploy.
- Node is not available on the server: **assets are built locally/in CI and the
  compiled `public/build/` is uploaded** (scp).
- The 24h reminder runs via the Laravel scheduler; on shared hosting a cron runs
  `php artisan schedule:run` every minute.
- CI (GitHub Actions) runs Pint + Larastan + translations `--check` + build + Pest
  on every push/PR.
- Deploy (`deploy.yml`, `concurrency: production`): a push to `main` runs CI, and
  only if CI comes out green does the deploy run, for exactly the commit CI tested
  (and only while it is still the tip of `main`; if `main` moved on and the tip's
  CI is already green, it deploys the tip instead, otherwise the tip deploys itself).
  `scripts/deploy.sh` fast-forwards the server to that SHA (`git merge --ff-only`),
  checks it before `artisan down` (an unknown SHA or a diverged tree fails with the
  app still up) and brings the app back up if anything fails after (`trap`).
  A manual `gh workflow run deploy.yml` deploys the tip of `main` without waiting
  for CI — an explicit decision.

### Hostinger / LiteSpeed gotchas (learned in production, 2026-07-17→19)

- **`php artisan storage:link` fails** — the host disables PHP `exec()`. Create the
  symlink manually: `ln -s "$PWD/storage/app/public" "$PWD/public/storage"`.
- **Mail uses `MAIL_SCHEME=smtps`** for Hostinger SMTP on port 465 (Laravel 13's
  smtp mailer reads `MAIL_SCHEME`, **not** `MAIL_ENCRYPTION`).
- **LiteSpeed / Force-HTTPS injects a weak `Content-Security-Policy:
  upgrade-insecure-requests`** that replaces the app's strict CSP. It's re-asserted
  at the web-server level in `public/.htaccess` (`Header always unset` + `set`) so
  the strict policy wins — keep it in sync with `app/Http/Middleware/SecurityHeaders.php`.
- Production caches must be rebuilt on deploy: `config:cache` + `route:cache` +
  `view:cache`; run `package:discover` after a `--no-scripts` composer install.

## Project conventions

General standards (branding, docs, quality, language) live in the `alvaro` repo's
`principles/how-i-work.md`. What's specific to **this** project:

- **One commit per phase**, Conventional Commits in English, **push immediately
  after each commit**. Run the checks above + real end-to-end HTTP verification
  before committing.
- **i18n**: every user string goes through `__('literal spanish')` (base locale
  `es`). Variables inside `__($x)` are **not** detected by the generator. After
  adding strings, update `scripts/translations/{en,pt}.json` and run
  `npm run translations`; a guardian test + CI `--check` enforce sync.
- **Views consume the semantic utilities only** — `bg-surface` / `bg-surface-raised`,
  `text-ink` / `text-muted`, `border-line` / `border-control`, and the role pairs
  (`bg-danger-subtle text-danger-subtle-fg`, …). Never a raw palette class or a
  hand-written `dark:` twin: `NoRawPaletteInViewsTest` fails the build, and the
  drift it prevents is what broke dark mode across the app. `text-subtle` is a
  LARGE-text token (3:1) — small copy takes `text-muted`. New mappings go in the
  `@theme` block of `resources/css/app.css`, never in a view.
- **No inline `on*=` handlers** — the CSP has no `'unsafe-inline'`/`'unsafe-hashes'`
  for scripts, so `onchange`/`onsubmit` are dead code in production (they fail
  silently in dev, where there is no CSP header). Use Alpine, or `data-confirm="…"`
  for a confirmation (handled by `nexo-ui.js`); `NoInlineHandlersTest` enforces it.
- **Buttons go through `<x-button>`** (`:href` renders an anchor); row actions use
  `.nexo-btn .nexo-btn--sm`. Focus rings and the 44px touch target live there.
- **Never cache Eloquent models** — cache plain arrays of primitives (decision #17);
  cached models can unserialize incomplete and 500 the page. See
  `app/Services/PublicPageCache.php`.
- **CSP** intentionally uses `'unsafe-eval'` (Alpine) and `'unsafe-inline'` styles
  (decision #16); no inline `<script>` exists. Don't migrate to Alpine's CSP build.
- Branded/translated **error pages only render with `APP_DEBUG=false`** (local shows
  Ignition; covered by tests).
- Tests force `Accept-Language: es` in `tests/TestCase.php` (requests default to
  `en-us`) — don't change it.
- Larastan can't infer casts/columns → use `@property` docblocks.
- Factories set explicit defaults (in-memory has no DB defaults); tests hitting
  ICS/CSV use fixed names (Faker injects commas).
- `$request->string()` returns a `Stringable` (an object — always truthy): for
  values that get persisted, compared, or passed to `Mail::to()`, use
  `$request->validated()` / `->input()` instead (a `?: null` on a Stringable
  never fires — this caused a real bug in phase 1.8).
- An **attribute a Blade component does not declare in `@props` never becomes a
  variable** inside it (it only lands in `$attributes`, and a layout that never
  echoes `$attributes` drops it silently). Every value a layout has to forward to
  `partials/head` — `title`, `description`, `noindex`, `themeColor` — is a declared
  prop for that reason; passing `:title` to a layout that forgot to declare it
  looks fine and renders the generic site title.
- Don't compare date-cast attributes with `where('col', $value)`: the cast
  serializes to `Y-m-d 00:00:00`, which breaks equality against DATE columns on
  SQLite (tests). Use `whereDate()` (see `WaitlistController`).
- The `composer:latest` container (our test runner) has **no GD and no Node**:
  `UploadedFile::fake()->image()` throws — use `createWithContent()` with real
  tiny PNG bytes; Node-dependent tests must `skip()` when `node` is absent.
- `sail:install` **rewrites `phpunit.xml`** (points tests at MySQL). If it ever
  re-runs, restore `DB_CONNECTION=sqlite` + `DB_DATABASE=:memory:`.
- The brand generator inlines `resources/brand/isotype.svg` stripping the root
  `<svg>` tag, so `fill`/`stroke` must live **on each path**, never on the root
  (a root-level `fill="none"` gets lost and paths render filled black).
- The web server serves static files in `public/` before routes — avoid adding
  files whose names collide with routes (`robots.txt`/`sitemap.xml` are dynamic
  routes; the static `public/robots.txt` was removed).
- **Branding/attribution** is env-configurable (`NEXO_ATTRIBUTION_URL` /
  `NEXO_ATTRIBUTION_LABEL` — the label is the whole phrase, the footer prepends
  nothing — in `config/nexo.php`) so third-party instances stay neutral; Alvaro's
  instance sets the "powered by alvarocdev.com" values. This is the
  open-source-multi-instance form of the standard branding footer — the shared
  component is intentionally **not** hardcoded. Same reasoning, same shape for
  `NEXO_LEGAL_OPERATOR` / `NEXO_LEGAL_CONTACT`: who answers for the data on
  `/privacidad` and `/terminos` is per-instance, never the upstream author.

## Architecture (orientation, not a substitute for the code)

- `app/Services/` — domain logic kept out of controllers: `Availability`
  (timezone-aware slot engine), `PublicPageCache`, `BusinessStats`,
  `ClientDirectory` (light CRM aggregated from bookings — there is no `Client`
  model), `IcsFile`, `QrSvg`, `WaitlistNotifier`.
- `app/Http/Requests/` Form Requests + `app/Policies/` ship with each feature (not
  retrofitted). `app/Http/Middleware/`: `SecurityHeaders`, `SetLocale`.
- Public endpoints are rate-limited as they're added; magic-link tokens stored
  hashed (sha256).

## Decisions

Decision log with rationale is in [docs/DECISIONS.md](docs/DECISIONS.md) — don't
duplicate it here; append new decisions there via `docs:` commits.

- **2026-07-19** — Created `AGENTS.md` (standards-system validation, first pass).

## Accumulated context

<!-- Newest first, dated. Persist non-obvious context for the next session. -->
- **2026-11-26** — **nexo-sso-client v2.3** (after the F3 deploy; copied whole, byte-identical to the
  template outside the adaptation points). `GET /auth/nexo/enter` answers a guest with a page of this origin that
  jumps to Nexo ID (`resources/views/nexo-sso/handoff.blade.php`: meta refresh + a «Continuar» link that
  shows after 3 s and goes back through `enter` with `direct=1`, a plain 302 with a state of its own; no
  script, no stylesheet; `no-store`) instead of a 302. WebKit mishandled that
  cross-origin redirect inside «atrás» after «Cerrar sesión»: between different sites it stalled; within
  one site and with COOP it showed Nexo ID's login under this address and CSP, unstyled — the only red
  of the F3 production e2e. Only an absolute http(s) authorize URL goes into the page (else the friendly
  «temporarily unavailable»). New string «Iniciando sesión con Nexo ID…» (es, pt); «Continuar» was already translated.
  AC-ENTER-7 in the template suite; the template README («v2.3») has the why and
  `alvaro/inbox/experiencia-unificada/f3/safari-atras/` the reproduction and the verification.
- **2026-11-26** — **Templates v2.2 (experiencia unificada Nexo, F3 tanda 3).** nexo-ui,
  nexo-ops and nexo-sso-client v2.2 copied in; every file the templates mark identical is
  byte for byte the same again (no local exceptions left). What changed for Agenda:
  - **«Crear cuenta» comes back to the tool.** Every visitor sign-up CTA asks
    `NexoChrome::signUpUrl()` — the landing's «Crear tu página de reservas» too: in sso and
    transition `/auth/nexo/enter?to=/app&signup=1` (Nexo ID's sign-up with `prompt=create`,
    then back to `/app` → the onboarding), in local the local `/register`. Never write the
    issuer's `/register` by hand (`LandingTest`). In transition an old `GET /register` also
    goes through `enter?signup=1` (`EnsureLocalAuth`).
  - The login passes `:password-open="NexoSsoNewAccount::awaitsPasswordSignIn(request())"`
    to `<x-nexo-sign-in-options>`: after «Ya tengo una cuenta con otro email» the password
    fold starts open (`AuthModeTest`).
  - The `NexoIdLinked` mail is the sso-client README's reference text: «Tu cuenta quedó unida
    a Nexo ID», no «proveedor de identidad», «unir» in Spanish (`NexoSsoWiringTest`).
  - `partials/head` passes the registry brand as `og:site_name` (it was `APP_NAME`): the
    template's brand tests (`NexoSsoApp`) check that no screen shows `APP_NAME`.
  - `config/nexo-ecosystem.php` defaults `current` to `nexoagenda` again (the v2.1 copy had
    brought the template's `nexotools`; only `NEXO_ECOSYSTEM_CURRENT` hid it):
    `EcosystemRegistryTest`.
  - The booking cards' actions wrap as whole buttons (`flex-wrap` + `whitespace-nowrap`):
    at 1100–1280 px «No vino» used to break onto two lines.
- **2026-11-26** — **Session v2.1 and chrome v2.1 (experiencia unificada Nexo, F3 tanda 2).**
  Copied from the standards templates (`~/alvaro/templates/nexo-sso-client`, `nexo-ui`,
  `nexo-ops`); the files marked identical there are byte for byte the same here — never
  edit them locally, propose the change to the template. (The two local exceptions of
  this pass — the Pint-normalized `OperatorAlertTest` and the WebKit sheet focus in
  `nexo-ui.js` — went into the templates in v2.2, see the entry above.) What a future
  session needs:
  - **Nexo ID controls the session** (nexo-sso-client v2.1): `NexoSsoSessionGuard` +
    `NexoSsoSilentLogin` + `NexoNoStore` in the `web` group, `redirectGuestsTo` →
    `NexoAuthMode::guestRedirectUrl()`, the 419-on-logout render callback and
    `OperatorAlerts` in `bootstrap/app.php`; `nexo-sso:prune` inline in the scheduler;
    migration `nexo_sso_revocations`. Adaptation points: `config/nexo-sso.php` (`home` =
    `/app`; the silent exclusions are the storefront `public.*`, `t/*`, `feeds/*` and the
    `fallback` route — `/explorar` is no longer excluded, it is a product page now),
    `NexoSsoUserResolver::linked()` (the `NexoIdLinked` mail) and the layout of the three
    `resources/views/nexo-sso/*` screens (`<x-guest-layout :card="false">`).
  - **Auth modes** (`NEXO_AUTH_MODE`): production runs `sso` (D2: 4 local accounts, none
    verified) — the local login POST, registration and reset are 404 (`EnsureLocalAuth`),
    a guest deep link goes through `/auth/nexo/enter?to=…`, and a new owner from Nexo ID
    gets the user only and lands on the onboarding (`/app` → `EnsureBusiness`). `local` is
    the self-host default. `LoginRequest` honours «Recordarme» only where
    `NexoAuthMode::allowsRemember()` and refuses linked accounts in transition.
  - **One header everywhere** (`<x-nexo-header>` in every layout): the owner's seven-item
    nav (`<x-owner-nav>`) goes in its `nav` slot on every page for an owner with a
    business, so help and legal show it too. It does not fit next to the actions below
    ~1366 px, so `app.css` drops it to a second row there (the shared `nexo-ui.css` is
    identical in six apps and is not edited). No loose «Cerrar sesión» anywhere: it lives in
    the account menu and the phone sheet. Titles «<Página> — Nexo Agenda» via
    `NexoChrome::pageTitle()` in `partials/head` (the landing passes `home`).
  - **Layouts:** `app-layout` (panel), `guest-layout` (auth, `card` prop), `landing-layout`,
    `error-layout`, and the new `site-layout` for Nexo's own pages (help, legal, the
    directory and the contact form — the last two used to borrow the storefront shell).
    `public-layout` is D8: a business's booking page, its funnel and `/t/{token}` carry no
    tool header, only `<x-nexo-public-footer>` (plus the privacy/terms links) and the
    «Editar» chip to `settings.edit` for the owner with a session. It still never includes
    the beacon.
  - **CSP:** `form-action 'self' <issuer origin>` with SSO on, `connect-src` from
    `NEXO_BEACON_ENDPOINT` (never a fixed host), `upgrade-insecure-requests` only over
    https; `public/.htaccess` carries the production value and the sync test compares a
    secure request with SSO on.
  - Verified in Chromium and WebKit against the mock Nexo ID and the nexotools hub (isolated
    instances, sqlite in the container): deep link, 0-click entry, logout → «Cerraste sesión
    en todo Nexo», back-channel, back button, onboarding from Nexo ID, the storefront and a
    booking with a phone, and 320/390/1280 in both themes with the sheet and menus open.
- **2026-11-26** — **Usability fixes from the 2026-11-24 audit (own findings, no chrome/SSO).**
  What a future session should not have to rediscover:
  - **Draft / published** (`businesses.published_at`, decision #18). New businesses are drafts;
    `EnsureBusinessIsPublished` 404s the storefront and the whole booking funnel for anybody but
    the owner. Drafts are excluded with `Business::published()` in the directory, its city list
    (`Business::directoryCities()`) and the sitemap; the waitlist is not notified for an unpublished
    page and the cancellation email drops the storefront link. `published_at` is **not fillable**
    on purpose — only `publish()`/`unpublish()` move it. Factories default to published
    (`->draft()` for the other case); `DemoSeeder` publishes its business.
  - **Phones** (`App\Support\Phone`, decision #19): `Phone::rules($field, $request)` +
    `Phone::fromRequest()` for any phone field; the selector posts as `<field>_country`.
    `<x-phone-field>` to ask, `<x-phone>` / `Phone::present()` to show. Country names are the
    generated `lang/{en,es,pt}/countries.php` (`scripts/generate-countries.php`, needs ext-intl,
    run in the Sail container) — byte-identical to Nexo Events'.
  - `<x-field>` merges a passed `aria-describedby` with its error id; `<x-select>` takes a
    `placeholder` (empty, disabled first option) so a required choice is never preselected.
  - Onboarding exit goes to the hub (`nexo-ecosystem.hub_url`) or, standalone, to the home page.
- **2026-08-02** — **Ola de estandarización transversal.** Los siete mails pasaron a la plantilla de familia, **todos encolados** (antes eran síncronos dentro del request: un SMTP caído rompía una reserva) y con el locale pineado al despachar — `bookings.locale` guarda el idioma del cliente porque quien cancela suele ser otra persona y el recordatorio corre sin request. Tres mails nuevos: aviso al dueño cuando el cliente cancela o reprograma, y confirmación al anotarse en la lista de espera. El reset dejó de ser el default en inglés del framework y hay verificación de email (no bloquea el panel). `/ayuda` → `/help` con 301. El dedup de la lista de espera es ahora un unique con plan de datos. Guardianes nuevos: `MailStandardTest`, `DatabaseStandardTest`, `OperatorAlertTest`, `RateLimitTest`, `AuthChromeTest`. 239 → 273 tests.
- **2026-07-29** — **Ecosystem UX/UI audit applied (ux 2.1–2.11).** Two findings are
  worth remembering because neither is visible while developing. (1) **The CSP kills
  inline handlers**: every `onchange`/`onsubmit` in the views was dead in production —
  date pickers that never submitted, and `confirm()` guards in front of five
  destructive actions that never ran, so the delete just happened. Now Alpine, with a
  test. (2) **The storefront accent** was three `!important` overrides, so the rest of
  the brand scale stayed teal and the light accent was forced into dark mode;
  `public-layout` now re-derives the whole `--color-brand-*` scale from one `--accent`
  (plus a dark block), and filled surfaces read `--color-brand-fg` from
  `accentTextColor()`. Also: the views moved off raw palette classes onto the semantic
  utilities (see conventions), the front desk stopped using `<meta http-equiv=refresh>`
  in favour of a pausable fetch swap (`resources/js/frontdesk.js`), Spanish copy is
  **tuteo neutro** everywhere, and the shared chrome came from the corrected canonical
  (menu keyboard contract, `--nexo-border-control`, dark `text-muted`/`text-subtle`,
  footer legal links via `nexo.footer.privacy`/`.terms`, no `footer.powered_by`).
  Still open: the taglines in `config/nexo-ecosystem.php` are voseo, but that block is
  byte-identical across the six tools and `nexo-doctor` enforces it — it needs one
  coordinated pass over the canonical and all six repos, not a local edit.

- **2026-07-28** — **Legal pages + SEO on the public pages + three nexo-ui guardians.**
  New `/privacidad` and `/terminos` (`LegalController`, `legal/show`, content in
  `lang/{es,en,pt}/legal.php`, linked from `nexo-footer`, from the storefront footer and
  in the sitemap). The content describes what the code really does, and its spine is the
  **double relationship**: the instance processes the data, but the business that receives
  a booking is the controller towards its own client (name + email/phone + note live in
  `bookings`, plus `waitlist_entries`, `reviews`, the CSV exports and the professional's
  ICS feed). Operator and contact come from `NEXO_LEGAL_OPERATOR`/`NEXO_LEGAL_CONTACT`
  (`config/nexo.php`) so a self-hoster never ships Alvaro as the data controller.
  **The SEO gap was bigger than "no OG tags":** `public-layout` never declared `title` as a
  prop, so `<x-public-layout :title="…">` was silently dropped and every storefront rendered
  the generic site title — **an attribute a Blade component does not declare never becomes a
  variable**, which is why `partials/head` now takes `$title/$description/$noindex/$themeColor`
  and the layouts forward them as declared props. `partials/head` renders `x-nexo-seo` (it was
  only on the home), so canonical/OG/twitter/hreflang now reach the storefront, `/explorar`,
  help and legal; `/app`, `/t/{token}`, auth and the error pages pass `noindex` (which also
  drops the JSON-LD). `x-nexo-seo` grew one local prop, `themeColor`, so the storefront keeps
  painting the browser UI with the business accent instead of the chrome violet.
  `guest-layout` moved onto `nexo-header`/`nexo-footer` (it used to hand-roll a wordmark and
  the legacy `x-locale-switcher`, so the app-switcher and the theme toggle were missing on
  login/register). Guardians added: `BrandAssetsPresentTest`, `DarkModeCoverageTest`,
  `StaticPagesTest` — none weakened; the two theme-blind skip links became `focus:bg-surface`
  and the check-in QR now says `bg-white dark:bg-white` out loud (inverting it breaks
  scanners). `StaticPagesTest`'s branded-404 case sets `app.debug=false` because branded
  error views only render with debug off here. 223 tests green.

- **2026-07-23** — **Nexo ID SSO client integrated** (ecosystem FASE 2; copied from the
  standards template `~/alvaro/templates/nexo-sso-client`). Optional, **off by default**
  (`NEXO_SSO_ENABLED=false`) — standalone local auth untouched (AC-CFG-1 asserts SSO routes
  404 when disabled). Files: `config/nexo-sso.php`, `routes/nexo-sso.php` (required in
  `web.php` **before** the `{business:slug}` catch-all), `app/Services/NexoSso/*`,
  `app/Http/Controllers/Auth/NexoSsoController.php` (its user-facing strings translated to
  the Spanish base locale), migration `..._add_nexo_id_sub_to_users_table`. **Key design (the
  blocker):** an owner's `User` and `Business` are created together at registration, but an
  OIDC sign-up carries no category/city, so the SSO resolver creates only the `User`; a new
  **`EnsureBusiness` middleware** on the `/app` group redirects business-less owners to an
  **onboarding form** (`OnboardingController`, `app/onboarding/create.blade.php`, routes
  `onboarding.create`/`store` — kept OUTSIDE EnsureBusiness to avoid a loop) instead of
  500ing on `$user->business->...`. Guest booking stays accountless; SSO targets owners only.
  Also this pass (ecosystem-audit bucket C): **fixed a live CSV formula-injection** in the
  client/booking exports (`ClientController::neutralizeCsvCell` prefixes cells starting with
  `= + - @ \t \r`); ported the **`.htaccess`↔middleware CSP sync test**; added `auth`/`nexo`
  to `reserved_slugs`; bumped `guzzlehttp/guzzle` ≥7.15.1 (audit clean) + added
  `firebase/php-jwt`; untracked the empty `database/database.sqlite` (+ gitignore). 175 tests
  (1 node-skip), Pint + Larastan + audit + i18n `--check` green. **Deferred to FASE 5**
  (bucket C low): SVG-upload hardening, malformed `?date/?start` 500 guard, DST timezone test
  cases, footer env test, stronger i18n guardian. Source: `~/alvaro/inbox/ecosystem-audit`.

- **2026-07-19** — Context extraction from the Stage 0–2 build session: added the
  Stringable/`whereDate`/GD/`sail:install`/SVG-inlining gotchas to the
  conventions above. Also for the record: `laravel-lang` was tried and **doesn't
  support Laravel 13 yet** (that's why translations are generated by our own
  script), and the one red CI run in history (i18n commit) was the translation
  guardian test doing its job — fixed in the next commit.
- **2026-07-19** — Standards-system validation pass. Open-source audit: `.env`
  never committed, no real secrets/APP_KEY in git history. One hygiene finding: a
  tracked, non-gitignored `database/database.sqlite` (empty — base Laravel tables,
  0 rows; no personal data). Pending decision to untrack + gitignore it.
- **2026-07-17→19** — Stage 4 (open source + deploy). Community files (README,
  LICENSE MIT, CONTRIBUTING, CODE_OF_CONDUCT, SECURITY, issue/PR templates), CI
  extended with translations `--check`, `DEPLOYMENT.md` written, repo made public.
  Deployed live to Hostinger; discovered the LiteSpeed CSP override, the disabled
  `exec()` (storage:link), and `MAIL_SCHEME=smtps` (all documented above). Also
  restored the missing `storage/**` and `bootstrap/cache` `.gitignore` files and
  untracked 96 compiled Blade views that had been committed.
- **Pending on the deploy**: the reminder **cron** (`schedule:run`) and a real
  end-to-end test (register business → book → SMTP mail arrives).
