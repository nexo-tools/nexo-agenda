# Nexo Agenda — Decision log

Decisions made during planning (2026-07-17), with rationale. New decisions get
appended with date + reason via `docs:` commits.

| # | Decision | Choice | Why |
|---|---|---|---|
| 1 | Tenancy | Multi-business, open registration | Platform value + portfolio value; a self-hoster can still run it for one business. Closable registration via env → backlog. |
| 2 | Payments in MVP | No — post-v1 (Mercado Pago first) | Avoids PCI/webhooks while the scheduling core is built; booking confirms without payment. |
| 3 | Notifications MVP | Email + `.ics` + prefilled `wa.me` links | Zero cost, zero external deps; attacks AgendaPro's paid/slow WhatsApp pain point. Reminder 24h before via cron. |
| 4 | Client accounts | None — magic link with hashed token | Less friction on mobile = more conversion; real differentiator vs. account-first competitors. Optional accounts → backlog. |
| 5 | Name | **Nexo Agenda** (`nexoagenda`) | Nexo family brand (sibling of Nexo Links); works in es/en/pt; no collisions found (2026-07-17, re-check before deploy). |
| 6 | Palette | Teal/green on neutrals, dark mode | Calm/availability/health; differentiates from the sector's corporate blue. |
| 7 | Isotype | Nexo node docking into a calendar cell | Family DNA (the "nexo" motif) applied to a booked slot. |
| 8 | UI base language | Neutral Spanish, "tú" | Widest LatAm+Spain reach for the base locale; en/pt in i18n phase. |
| 9 | Repo visibility | Private until v1, public in Stage 4 | Owner's call (recommendation was public day 1); Stage 4 includes the go-public checklist. |
| 10 | Scope focus | Bookings for service businesses only | Empty open source niche. Calendly-style meetings → Cal.com's turf; events → Hi.Events/Alf.io's turf. "Nexo Eventos" noted as possible sibling project. |
| 11 | Absorbed features | Virtual service mode (Stage 1), QR check-in (Stage 2) | The useful cores of the meetings/events ideas, without scope drift. Recurring bookings + session packages → backlog. |
| 12 | Directory | Opt-in `/explorar`, Stage 2 (phase 2.10) | Free, zero-commission counter to Fresha's 20% marketplace fee; opt-in respects privacy; needs category+city modeled from Stage 1. |
| 13 | Workflow | One commit per phase; stages run without check-ins; review checkpoint at each stage end | Owner preference; proven with Nexo Links. Stage 4 (server deploy) is guided step-by-step by nature. |
| 14 | Calendar sync | `.ics` attachments + subscription feeds, no Google OAuth | Zero external dependencies; works with every calendar app. |
| 15 | Magic-link storage (2026-07-17, phase 1.8) | Token hashed in DB; only the confirmation email carries the link | Hash can't be reversed to re-send links, so reminders point to the confirmation email. Stateless signed URLs noted in backlog. |
| 16 | CSP strictness (2026-07-17, phase 3.1) | Self-contained CSP with `script-src 'self' 'unsafe-eval'` and `style-src 'self' 'unsafe-inline'`, not Alpine's CSP build | Alpine evaluates directive expressions at runtime (needs `unsafe-eval`) and the schedule editor uses inline `x-for`/template expressions the CSP build forbids; migrating would be a risky rewrite. No inline `<script>` exists, so scripts stay locked to same-origin and all external hosts are still blocked. |
| 17 | Public page caching (2026-07-17, phase 3.2/3.4) | Cache plain arrays of primitives, never Eloquent models | Cached Eloquent collections can unserialize into incomplete objects and 500 the page on a cache hit; primitives are store-agnostic and smaller. Availability stays live (time-sensitive). |
| 18 | Page publication (2026-11-26, usability audit H-nexoagenda-04) | A new business starts as a **draft** (`businesses.published_at` null); the owner publishes, unpublishes or deletes it from Settings. Every business that existed before was backfilled as published at its creation date | Creating the business used to publish a page at an address nobody had been shown, with no way back. A draft answers 404 to everybody but its owner (preview), stays out of the directory and the sitemap and takes no bookings. Unpublishing keeps the appointments already booked. Delete is blocked while confirmed appointments are ahead (clients would lose them silently) and asks for the business name. The page address (slug) is editable only while it is a draft: a published link may already be in clients' hands. |
| 19 | Phone numbers (2026-11-26) | Every phone field (client phone on a booking, owner's manual booking, business WhatsApp) has a country selector and is read with `libphonenumber-for-php-lite`; stored as E.164, shown in the country's international format | Copied from Nexo Events (`AttendeePhone`, PLAN 10.16) into `App\Support\Phone`. `wa.me` links built from the digits as typed opened nobody ("11 2233-4455" → `wa.me/1122334455`). Selector starts on `NEXO_PHONE_COUNTRY` (default AR); an Argentine mobile without its 9 is shown and linked as a mobile (same rule as Events). Rows saved before are read on display, never migrated. |
