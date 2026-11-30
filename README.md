# Ecclesia: Church Management System

An offline-first church management system: a **Laravel 13 API** and a **Vue 3 SPA**
that runs in the browser (installable PWA), on **Android/iOS** (Capacitor) and on the
**desktop** (Electron). Every screen works without a connection. Changes are queued on
the device and synchronised when the connection returns.

| # | Requirement | Where |
|---|---|---|
| 1 | Multi-level hierarchy: Church → Parish → Deanery → Diocese (labels renameable) | *Church Structure*, `org_units`, `unit_levels` |
| 2 | Groups at every level with Moderator / Secretary / Treasurer | *Groups & SCCs*, `groups`, `leadership_positions` |
| 3 | Members registered into groups | Group page → Members, `group_members` |
| 4 | Membership as Individuals, Families, Small Christian Communities | *Membership* tabs, `members`, `families`, `sccs` |
| 5 | Independent books for units, groups and SCCs, with a bird's-eye roll-up | *Finance*, `accounts`, `transactions`, consolidated overview |
| 6 | Development projects: planning, funding, execution | *Projects*, budget lines, funding sources, weighted milestones, expenses |
| 7 | Donorship & contributions with funding records | *Giving & Donors*, `campaigns`, `donors`, `pledges`, `contributions` (auto-posted to the books) |
| 8 | Announcements, activities & events | *Announcements & Events* (feed, month calendar, recurring events) |
| 9 | Pastoral: liturgical calendar & readings | *Pastoral & Readings*: computed Roman calendar, readings, reflections |
| 10 | Booking services from the priest's office | *Bookings*: faithful self-service, time slots, office approval workflow |

See **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)** for the design: data model,
permissions, sync protocol and conflict handling.

## Repository layout

```
backend/    Laravel 13 API (Sanctum tokens, SQLite/MySQL/PostgreSQL)
frontend/   Vue 3 + Vite + Pinia + Dexie (IndexedDB) + Tailwind; PWA & Capacitor config
desktop/    Electron shell that loads the built SPA from disk
docs/       Architecture & design
```

## Quick start (development)

Requirements: PHP 8.3+, Composer, Node 20+.

```bash
cd backend
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed        # demo diocese with ~440 members, books, projects…
php artisan serve                 # http://127.0.0.1:8000
```

```bash
cd frontend
npm install
npm run dev                       # http://localhost:5173 (proxies /api to :8000)
```

### Demo accounts (password `password`)

| Login | Sees / can do |
|---|---|
| `admin@church.test` | System administrator: everything, rename hierarchy levels, generate calendars |
| `diocese@church.test` | Diocese admin: whole diocese, bird's-eye finance |
| `finance@church.test` | Diocesan finance officer |
| `dean@church.test` | Auditor (read-only) for the Central Deanery |
| `priest@church.test` | Parish priest: Holy Family Cathedral Parish |
| `secretary@church.test` / `treasurer@church.test` | Parish office / finance |
| `youth.treasurer@church.test` | Faithful who is the Youth group's treasurer: manages only that group's books |
| `faithful@church.test` | Faithful: announcements, readings, bookings |

## Builds

| Target | Command (in `frontend/`) | Output |
|---|---|---|
| Served by Laravel at `/app/` | `npm run build:laravel` | `backend/public/app` (then open `http://your-server/`) |
| Stand-alone web / PWA | `npm run build` | `frontend/dist` |
| Android / iOS | `npm run build:mobile`, then `npm run cap:android` or `npm run cap:ios` | Native projects (needs Android Studio / Xcode) |
| Desktop | `cd desktop && npm install && npm start` (or `npm run dist` for installers) | Electron app |

Mobile and desktop builds talk to a remote server: set `VITE_API_URL` in `frontend/.env`
at build time, or enter the server on the login screen (*Server settings*).

## Tests

```bash
cd backend && php artisan test
```

The feature tests cover hierarchy rules, scoped sync pull, idempotent push, field-level
merges, rejection of stale financial edits, group-official permissions, contribution →
ledger posting, consolidated reports, booking capacity and lead times, and the
liturgical calendar.

## Operations

- `php artisan liturgy:generate 2027` creates next year's calendar skeleton (also available in the UI).
- `php artisan sync:compact` prunes superseded change-log rows (scheduled weekly).
- Set `CHURCH_CURRENCY` in `.env` (default `KES`).
