# Ecclesia: architecture & design

## 1. Goals and constraints

* **Parishes and outstations often have poor connectivity.** Clerks, treasurers and
  priests must be able to register members, record collections and approve bookings
  offline, for days at a time, then synchronise.
* **One hierarchy, many independent books.** Each church, parish, deanery, diocese,
  group and SCC keeps its own accounts, while higher levels get a consolidated view.
* **Least privilege.** A parish treasurer must not see another parish's books, and a
  group treasurer must see only their group's.
* **One codebase for web, mobile and desktop.**

## 2. High-level architecture

```
 ┌──────────── Device (browser / Capacitor / Electron) ─────────────┐
 │ Vue 3 views ──► repo.save() ──► IndexedDB (Dexie)  ◄── liveQuery │
 │                     │            entity tables, outbox, meta     │
 │                     ▼                                            │
 │                sync engine  ── push outbox / pull changes ──┐    │
 └─────────────────────────────────────────────────────────────┼────┘
                                                               │ HTTPS + Bearer token
 ┌──────────────────────────── Laravel API ────────────────────▼────┐
 │ SyncController ─► SyncService ─► EntityService (validate,        │
 │ EntityController ───────────────┘  authorize, merge, save)       │
 │ ReportController (bird's-eye), LiturgyController, Booking flow   │
 │ Models use the Syncable trait ─► sync_changes (append-only feed) │
 └───────────────────────────────── MySQL / PostgreSQL / SQLite ────┘
```

* **Reads are always local.** Every screen queries IndexedDB through `liveQuery`, so it
  updates by itself when local edits or synced changes land. Dashboards and
  consolidated finance are computed on the device, which is why they work offline.
* **Writes are always local first.** `repo.save()` writes the record and appends a
  mutation to the `outbox` in one IndexedDB transaction, then nudges the sync engine.
* The REST API (`/api/entities/{entity}`) exposes the same write path for integrations
  and online-only clients.

## 3. Data model

All syncable tables share these columns: `id` (UUID, which devices can generate offline),
`unit_id` (owning org unit, used for scoping), `version` (bumped on every write),
`created_at`/`updated_at`, and `deleted_at` (soft deletes, so deletions propagate as tombstones).

| Domain | Tables |
|---|---|
| Hierarchy | `unit_levels` (renameable labels), `org_units` (`parent_id`, `level`, materialised `path` such as `/diocese/deanery/parish/church/`) |
| Membership | `sccs`, `families`, `members` (sacraments, status), `groups` (any level), `group_members`, `leadership_positions` (polymorphic owner: group/SCC/unit; moderator, secretary, treasurer…) |
| Finance | `finance_categories`, `accounts` (polymorphic owner: unit / group / SCC / project), `transactions` (income, expense, transfer_in/out pairs linked by `transfer_id`, void status) |
| Projects | `projects` (owner: unit/group/SCC; lifecycle status), `project_budget_items`, `project_milestones` (weighted; progress auto-computed), `project_funding_sources` |
| Giving | `campaigns` (causes; optional project link and receiving account), `donors` (optionally linked to a member/family), `pledges`, `contributions` |
| Communications | `announcements`, `events` (optionally group-scoped; weekly/monthly recurrence) |
| Pastoral | `liturgical_days` (universal or a local override per unit) |
| Bookings | `service_types`, `service_slots` (capacity), `bookings` (workflow status) |
| Access & sync | `users`, `role_assignments`, `sync_changes`, `sync_mutations`, `sync_conflicts` |

**The server derives `unit_id`** from the parent record (an account's owner, a
transaction's account, a pledge's campaign…). A client therefore cannot file a record
under a unit it has no rights to, and the device mirrors the same rule locally.

### Finance integrity

* Balances are never stored. They are `opening_balance + Σ inflows − Σ outflows`, computed
  on the server (`FinanceService`) and on the device (`lib/finance.js`).
* A contribution to a campaign with a receiving account automatically **posts an income
  transaction** (`Contribution::postToLedger`). Editing or deleting the contribution
  updates or reverses that entry, and pledges flip between `open` and `fulfilled`.
* Transfers are two linked transactions and are excluded from income/expense totals.
* Transactions are voided rather than deleted in the UI, and `recorded_by` is stamped
  by the server.

## 4. Permissions

* **Unit roles** (`config/church.php`): `admin`, `priest`, `secretary`, `treasurer`,
  `auditor`, `member`. A role assigned on a unit applies to the **whole subtree** (a
  path-prefix match), so a parish treasurer covers every outstation in the parish.
  Abilities are `{module}.read|write` with wildcards.
* **Office holders**: a member holding a current `leadership_position` gets the
  abilities in `official_abilities` over records carrying that group's or SCC's
  **owner reference** (`group:{id}`). The treasurer of the Youth group can run the
  group's books with no parish role at all.
* **Broadcast entities** (announcements, events, readings, service types, slots,
  categories, units) are visible to every unit **below** their owner: a diocesan
  pastoral letter reaches every church.
* **Public entities** (groups, SCCs, projects, campaigns, officials) are visible up
  and down the user's lineage. Faithful see project progress but not the financial
  details behind it.
* **Self-service**: faithful can create and cancel their own bookings (tagged
  `user:{id}`), and nothing else.

`App\Support\AccessControl` enforces all of this on every write and turns it into a
single SQL filter for the sync feed. The client mirrors the rules (`stores/auth.js`)
only to show or hide buttons. The server is the authority.

## 5. Sync protocol

### Pull: `GET /api/sync/pull?cursor=N&limit=500`

Every create, update or delete appends a row to `sync_changes` (`id`, `entity`,
`record_id`, `unit_id`, `owner_ref`, `deleted`). The auto-increment `id` **is the
cursor**, which avoids depending on device or server clocks. The server:

1. filters rows after the cursor with the user's access filter,
2. collapses repeated changes to the same record,
3. returns the current state of each record, or a tombstone,
4. returns the new cursor, `has_more`, and an **access hash**.

If the access hash changes (roles or offices changed), the device wipes its local
mirror and downloads again, so data outside the new scope never lingers.
`sync:compact` deletes superseded feed rows so first-time downloads stay small.

### Push: `POST /api/sync/push`

```json
{ "device_id": "…", "mutations": [
  { "id": "<mutation uuid>", "entity": "members", "op": "upsert",
    "record_id": "<uuid>", "data": { … }, "base_version": 3, "changed": ["phone"] } ] }
```

* **Idempotent:** each mutation id is recorded in `sync_mutations`. A retry after a
  dropped connection returns the stored result instead of applying it twice.
* **Ordered, one transaction each:** parents created offline are applied before
  their children.
* **Per-mutation results:** `applied`, `merged`, `conflict`, `invalid` (with
  validation errors), `forbidden`, or `error` (transient, so the device retries).

### Conflict resolution

| Situation | Policy |
|---|---|
| `base_version` equals the server version | Applied as sent |
| Stale base, ordinary record (member, event…) | **Field-level merge**: only the fields this device changed are applied, so another device's edits to other fields survive. Logged in `sync_conflicts` as `merged`. |
| Stale base, financial record (`transactions`, `pledges`, `contributions`) | **Rejected**: the server copy is kept and returned. The device shows the conflict side by side under *Sync & Settings*. Money is never silently overwritten. |
| Record deleted on the server | Rejected with the tombstone |
| Validation or permission failure | Marked *failed* on the device with the reason; the user can retry or discard (which restores the server copy) |

Server-side side effects (member numbers, receipt and booking numbers, ledger posting,
project progress) happen during push and reach the device on the next pull.

### Device behaviour

The engine runs on start-up, on the `online` event, when the app becomes visible,
2.5 s after a local edit, and every 2 minutes. Unsent local edits are never
overwritten by a pull. The status chip in the header shows *Synced*, *n to upload*,
*Offline* or *needs attention*.

## 6. Offline application shell

* **PWA:** Workbox precaches every JS/CSS chunk and the shell, and navigation requests
  fall back to the shell, so the app reloads and opens every page with no network.
  API calls are never cached by the service worker. Data lives in IndexedDB.
* **Auth:** Sanctum personal access tokens (180 days) are stored on the device, so the
  app opens offline. Signing in as a different user on the same device wipes the
  previous user's local data.
* **Mobile:** Capacitor wraps `frontend/dist` (`capacitor.config.json`).
* **Desktop:** Electron loads the build from disk, with a hash router and no service
  worker under `file://`.

## 7. Pastoral calendar

`App\Services\LiturgicalCalendar` computes the General Roman Calendar for any year:
Easter (Meeus/Jones/Butcher), Ash Wednesday, Holy Week, Ascension and Corpus Christi
(Sunday transfer configurable), Pentecost, Advent, Christmas season, Epiphany (Sunday
between 2 and 8 January) and the Baptism of the Lord. It also computes Ordinary Time
week numbers counted back from Christ the King, liturgical colours (rose on Gaudete and
Laetare), Sunday cycle A/B/C, weekday cycle I/II, the principal solemnities and feasts,
and lectionary references for the principal celebrations.

Other days carry season and celebration data. The parish office adds readings and a
reflection, and a parish or diocese edit is stored as a **local override** while the
universal calendar stays intact. A full lectionary can be bulk-loaded through the API.

## 8. Bookings workflow

`pending → approved | declined → completed`, with `rescheduled` and `cancelled`.
Service types define lead time (e.g. 90 days for marriage), requirements, suggested
offering, and whether the faithful choose a **time slot**. Slot capacity and lead
times are enforced on the server, including for requests created offline, and a
rejection appears on the device with its reason.

## 9. Extending

* **New entity:** write a migration with the standard sync columns, a model using
  `Syncable` with `rules()`, a line in `config/church.entities`, a Dexie index line in
  `frontend/src/lib/db.js` and form fields in `lib/schema.js`. The generic API, sync
  and forms then work without further code.
* **New role:** add it to `config/church.roles`.
* **Hierarchy names:** rename levels in *Sync & Settings* (super admin).

## 10. Known limitations / next steps

* Records that move **out** of a user's scope (e.g. a member transferred to another
  parish) are not tombstoned on devices that saw them before. A role change triggers a
  full re-download, but a transfer does not yet.
* Attachments (receipts, photos, project documents) are not yet supported. They would
  need a separate blob upload queue.
* SMS/e-mail notifications for booking decisions and announcements are not
  implemented. Hook them onto the Booking/Announcement `saved` events.
* M-Pesa (Daraja) STK push for online giving is not integrated. Contributions record
  M-Pesa references manually.
* The full daily lectionary text is not bundled because of copyright. Import it
  under licence.
